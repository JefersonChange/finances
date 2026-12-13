<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Http\Requests\Documentos\AprovarDocumentoRequest;
use App\Http\Requests\Funcionarios\SalvarFuncionarioRequest;
use App\Http\Requests\Lancamentos\AjustarLancamentoRequest;
use App\Http\Requests\Lancamentos\MotivoRequest;
use App\Http\Requests\Lancamentos\SalvarLancamentoRequest;
use App\Http\Requests\Recorrencias\SalvarRecorrenciaRequest;
use App\Http\Requests\TiposLancamento\SalvarTipoLancamentoRequest;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Foundation\Http\FormRequest;
use Stringable;

/**
 * O QUE É: `php artisan schemas:exportar`. Grava as regras dos FormRequests dos formulários num
 *   JSON que o front usa para conferir os schemas Zod.
 * POR QUE EXISTE: [Spec 13 RN-08] "Schemas Zod espelham os FormRequests. Mudou um, muda o outro."
 *   Sem conferência automática, alguém muda o `max:150` aqui e esquece o `.max(150)` no Zod.
 *   Agora: o teste do front compara o JSON com o Zod, e o teste do backend
 *   (tests/Feature/Schemas/ExportarRegrasValidacaoTest.php) confere que o JSON está atualizado.
 * QUEM USA: desenvolvedor (depois de mudar um FormRequest), testes.
 * CONCEITOS:
 *   - Regras-objeto (ex.: `new CpfValido`) viram o nome curto da classe; `Rule::in` vira `in:...`.
 *   - O arquivo é versionado: a diferença aparece no code review.
 * VEJA TAMBÉM: frontend/src/schemas/__tests__/espelhoBackend.spec.ts.
 */
#[Signature('schemas:exportar {--saida= : Caminho do JSON (padrão: frontend/src/schemas/regras-backend.json)}')]
#[Description('Exporta as regras dos FormRequests para o front conferir os schemas Zod (Spec 13 RN-08).')]
final class ExportarRegrasValidacao extends Command
{
    /** Nome do schema no front => FormRequest que ele espelha. */
    public const FORMULARIOS = [
        'funcionario' => SalvarFuncionarioRequest::class,
        'tipoLancamento' => SalvarTipoLancamentoRequest::class,
        'lancamento' => SalvarLancamentoRequest::class,
        'motivo' => MotivoRequest::class,
        'aprovarDocumento' => AprovarDocumentoRequest::class,
        'ajuste' => AjustarLancamentoRequest::class,
        'recorrencia' => SalvarRecorrenciaRequest::class,
    ];

    public function handle(): int
    {
        $saidaOpcao = $this->option('saida');
        $saida = is_string($saidaOpcao) && $saidaOpcao !== ''
            ? $saidaOpcao
            : base_path('../frontend/src/schemas/regras-backend.json');

        file_put_contents($saida, self::gerarJson());
        $this->info("Regras exportadas para {$saida}");

        return self::SUCCESS;
    }

    /** JSON estável (chaves em ordem, indentado) para a comparação no teste não depender de ordem. */
    public static function gerarJson(): string
    {
        $resultado = [];
        foreach (self::FORMULARIOS as $nome => $classe) {
            $resultado[$nome] = self::regrasNormalizadas(new $classe);
        }

        return json_encode($resultado, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n";
    }

    /** @return array<string, list<string>> */
    private static function regrasNormalizadas(FormRequest $request): array
    {
        /** @var array<string, mixed> $regras */
        $regras = method_exists($request, 'rules') ? $request->rules() : [];
        ksort($regras);

        $normalizadas = [];
        foreach ($regras as $campo => $lista) {
            $itens = is_array($lista) ? $lista : explode('|', is_string($lista) ? $lista : '');
            $normalizadas[$campo] = array_values(array_map(self::regraComoTexto(...), $itens));
        }

        return $normalizadas;
    }

    private static function regraComoTexto(mixed $regra): string
    {
        return match (true) {
            is_string($regra) => $regra,
            $regra instanceof Stringable => (string) $regra,
            is_object($regra) => class_basename($regra),
            default => '?',
        };
    }
}
