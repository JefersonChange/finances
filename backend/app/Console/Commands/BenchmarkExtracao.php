<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Documentos\NormalizarArquivoDocumento;
use App\Enums\FormatoDocumento;
use App\Extracao\ErroExtracao;
use App\Extracao\Extratores\LocalVisionExtractor;
use App\Extracao\OrquestradorExtracao;
use App\Models\Documento;
use App\Models\Lancamento;
use App\Models\User;
use App\Support\Decimal;
use App\Support\ValidacoesFiscais;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * O QUE É: mede a qualidade e o tempo da cascata de extração sobre uma pasta com gabarito.
 * POR QUE EXISTE: [Spec 07 RN-14, RN-15] [CLAUDE.md] trocar o modelo padrão exige comparar
 *   "antes e depois" com números, não com impressão.
 * QUEM USA: quem desenvolve, no terminal:
 *   php artisan extracao:benchmark tests/fixtures/benchmark [--model=outro] [--json]
 * CONCEITOS:
 *   - NÃO grava no banco: cada documento roda dentro de uma transação desfeita no fim, e os
 *     arquivos vão para uma pasta temporária (o disco `local` é redirecionado só durante o comando).
 *   - Acerto = igualdade exata depois de normalizar (valor "95,00" = "95.00"; CNPJ só com dígitos;
 *     data em AAAA-MM-DD).
 *   - Tempo por documento inclui a normalização (imagens) e a cascata inteira.
 *   - É medição, não teste: exit 0 mesmo com acerto baixo; exit 1 só se pasta/gabarito inválidos.
 *   - Pasta de documentos reais deve ficar FORA do repositório (ex.: ~/benchmark-real/).
 * VEJA TAMBÉM: tests/fixtures/benchmark/README.md, docs/adr/0002-modelo-local-cpu.md.
 */
#[Signature('extracao:benchmark {pasta : Pasta com os arquivos e o gabarito.json} {--model= : Modelo do Ollama (sobrescreve OLLAMA_MODEL)} {--json : Saída em JSON, para comparar execuções}')]
#[Description('Mede acerto e tempo da cascata de extração numa pasta com gabarito (Spec 07 RN-14).')]
final class BenchmarkExtracao extends Command
{
    private const CAMPOS = ['valor_total', 'emitente_cnpj', 'data_emissao'];

    public function handle(OrquestradorExtracao $orquestrador, NormalizarArquivoDocumento $normalizar): int
    {
        $pasta = rtrim((string) $this->argument('pasta'), '/');
        $gabarito = $this->lerGabarito($pasta);
        if ($gabarito === null) {
            return self::FAILURE;
        }

        if (is_string($this->option('model')) && $this->option('model') !== '') {
            config(['extracao.ollama.modelo' => $this->option('model')]);
        }

        $temporaria = storage_path('framework/benchmark-'.Str::random(8));
        $raizOriginal = config()->string('filesystems.disks.local.root');
        config(['filesystems.disks.local.root' => $temporaria]);
        Storage::forgetDisk('local');

        try {
            $linhas = array_map(fn (array $item): array => $this->medir($pasta, $item, $orquestrador, $normalizar), $gabarito);
        } finally {
            config(['filesystems.disks.local.root' => $raizOriginal]);
            Storage::forgetDisk('local');
            File::deleteDirectory($temporaria);
        }

        $resumo = $this->resumir($linhas);
        $modelo = config()->string('extracao.ollama.modelo', '');

        if ($this->option('json')) {
            $this->line((string) json_encode([
                'modelo' => $modelo,
                'prompt' => LocalVisionExtractor::VERSAO_PROMPT,
                'por_formato' => $resumo,
                'documentos' => $linhas,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }

        $this->info("Modelo: {$modelo} · prompt ".LocalVisionExtractor::VERSAO_PROMPT);
        $this->table(
            ['Formato', 'Docs', 'valor_total', 'emitente_cnpj', 'data_emissao', 's/doc (média)', 's/doc (p95)'],
            array_map(fn (string $formato, array $r): array => [
                $formato, $r['documentos'], "{$r['acerto']['valor_total']}%", "{$r['acerto']['emitente_cnpj']}%",
                "{$r['acerto']['data_emissao']}%", $r['segundos_media'], $r['segundos_p95'],
            ], array_keys($resumo), $resumo),
        );

        return self::SUCCESS;
    }

    /** @return list<array{arquivo: string, formato: string, valor_total: string|null, emitente_cnpj: string|null, data_emissao: string|null}>|null */
    private function lerGabarito(string $pasta): ?array
    {
        $arquivo = "{$pasta}/gabarito.json";
        if (! is_dir($pasta) || ! is_file($arquivo)) {
            $this->error("Pasta ou {$arquivo} não encontrado.");

            return null;
        }
        $dados = json_decode((string) file_get_contents($arquivo), true);
        if (! is_array($dados) || $dados === []) {
            $this->error('gabarito.json precisa ser uma lista: [{arquivo, formato, valor_total, emitente_cnpj, data_emissao}].');

            return null;
        }
        $lista = [];
        foreach ($dados as $i => $item) {
            if (! is_array($item) || ! is_string($item['arquivo'] ?? null) || ! is_string($item['formato'] ?? null) || FormatoDocumento::tryFrom($item['formato']) === null
                || ! is_file("{$pasta}/{$item['arquivo']}")) {
                $this->error("Item {$i} do gabarito inválido (arquivo inexistente ou formato fora de NFE_XML, PDF, IMAGEM).");

                return null;
            }
            $texto = fn (string $campo): ?string => isset($item[$campo]) && is_scalar($item[$campo]) ? (string) $item[$campo] : null;
            $lista[] = [
                'arquivo' => $item['arquivo'],
                'formato' => (string) $texto('formato'),
                'valor_total' => $texto('valor_total'),
                'emitente_cnpj' => $texto('emitente_cnpj'),
                'data_emissao' => $texto('data_emissao'),
            ];
        }

        return $lista;
    }

    /**
     * Roda um documento dentro de uma transação desfeita no fim (nada fica no banco).
     *
     * @param  array{arquivo: string, formato: string, valor_total: string|null, emitente_cnpj: string|null, data_emissao: string|null}  $item
     * @return array{arquivo: string, formato: string, segundos: float, erro: string|null, acertos: array<string, bool>}
     */
    private function medir(string $pasta, array $item, OrquestradorExtracao $orquestrador, NormalizarArquivoDocumento $normalizar): array
    {
        $inicio = hrtime(true);
        $erro = null;
        $lido = [];

        DB::beginTransaction();
        try {
            $caminho = 'benchmark/'.Str::uuid().'.'.pathinfo($item['arquivo'], PATHINFO_EXTENSION);
            Storage::disk('local')->put($caminho, (string) file_get_contents("{$pasta}/{$item['arquivo']}"));
            $usuario = $this->usuarioTemporario();
            $lancamento = Lancamento::factory()->create(['criado_por' => $usuario->id]);
            $documento = Documento::query()->create([
                'uuid' => (string) Str::uuid(),
                'formato' => FormatoDocumento::from($item['formato']),
                'nome_original' => $item['arquivo'],
                'sha256' => hash('sha256', Str::uuid().$item['arquivo']),
                'storage_path' => $caminho,
                'mime' => 'application/octet-stream',
                'tamanho_bytes' => Storage::disk('local')->size($caminho),
                'enviado_por' => $usuario->id,
                'lancamento_id' => $lancamento->id,
            ]);
            $normalizar->gerarPaginas($documento);
            $resultado = $orquestrador->executar($documento)['resultado'];
            foreach (self::CAMPOS as $campo) {
                $lido[$campo] = $resultado->valor($campo);
            }
        } catch (ErroExtracao $e) {
            $erro = $e->codigo;
        } catch (Throwable) {
            $erro = 'ERRO_INTERNO';
        } finally {
            DB::rollBack();
        }

        $esperado = [
            'valor_total' => Decimal::dinheiro($item['valor_total']),
            'emitente_cnpj' => $item['emitente_cnpj'] === null ? null : ValidacoesFiscais::normalizarCnpj($item['emitente_cnpj']),
            'data_emissao' => LocalVisionExtractor::data($item['data_emissao']),
        ];
        $acertos = [];
        foreach (self::CAMPOS as $campo) {
            $acertos[$campo] = $esperado[$campo] !== null && ($lido[$campo] ?? null) === $esperado[$campo];
        }

        return [
            'arquivo' => $item['arquivo'],
            'formato' => $item['formato'],
            'segundos' => round((hrtime(true) - $inicio) / 1e9, 2),
            'erro' => $erro,
            'acertos' => $acertos,
        ];
    }

    private function usuarioTemporario(): User
    {
        // Criado dentro da transação de cada documento e desfeito junto com ele.
        return User::query()->forceCreate([
            'name' => 'Benchmark',
            'email' => 'benchmark-'.Str::random(10).'@finances.local',
            'password' => Str::random(40),
        ]);
    }

    /**
     * @param  list<array{arquivo: string, formato: string, segundos: float, erro: string|null, acertos: array<string, bool>}>  $linhas
     * @return array<string, array{documentos: int, acerto: array<string, int>, segundos_media: float, segundos_p95: float}>
     */
    private function resumir(array $linhas): array
    {
        $porFormato = [];
        foreach ($linhas as $linha) {
            $porFormato[$linha['formato']][] = $linha;
        }
        ksort($porFormato);

        $resumo = [];
        foreach ($porFormato as $formato => $grupo) {
            $n = count($grupo);
            $tempos = array_column($grupo, 'segundos');
            sort($tempos);
            $acerto = [];
            foreach (self::CAMPOS as $campo) {
                $certos = count(array_filter($grupo, fn (array $l): bool => $l['acertos'][$campo]));
                $acerto[$campo] = intdiv($certos * 100, $n);
            }
            $resumo[$formato] = [
                'documentos' => $n,
                'acerto' => $acerto,
                'segundos_media' => round(array_sum($tempos) / $n, 2),
                'segundos_p95' => $tempos[(int) ceil(0.95 * $n) - 1],
            ];
        }

        return $resumo;
    }
}
