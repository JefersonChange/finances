<?php

declare(strict_types=1);

namespace App\Actions\Documentos;

use App\Enums\FormatoDocumento;
use App\Enums\StatusDocumento;
use App\Extracao\ErroExtracao;
use App\Jobs\ExtrairDocumento;
use App\Models\Documento;
use App\Models\DocumentoPagina;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Imagick\Driver;
use Intervention\Image\ImageManager;
use Throwable;

/**
 * O QUE É: gera as imagens das páginas do documento (o original nunca é alterado).
 * POR QUE EXISTE: [Spec 05 RN-06] o visualizador da revisão e o modelo local (F4) precisam de
 *   imagens de tamanho controlado e na orientação certa.
 *   - Imagem (JPEG, PNG, HEIC, WEBP): corrige a rotação EXIF, reduz o lado maior para 2000 px (sem
 *     ampliar) e grava JPEG.
 *   - PDF: conta páginas e gera um PNG por página (150 dpi, lado maior ≤ 2000 px) com pdftoppm.
 *   - XML: nada a fazer.
 * QUEM USA: Job NormalizarDocumento.
 * CONCEITOS:
 *   - [Laravel] Process: roda programas do sistema (pdftoppm) com tempo limite.
 *   - Intervention Image v3 com driver Imagick: `orient()` aplica a rotação EXIF; `scaleDown()`
 *     reduz mantendo a proporção e nunca amplia.
 *   - Idempotente: rodar de novo regrava as mesmas páginas (updateOrInsert pela PK).
 */
final class NormalizarArquivoDocumento
{
    public function __construct(private readonly DocumentoStateMachine $maquina) {}

    public function executar(Documento $documento): void
    {
        if ($documento->status === StatusDocumento::Recebido) {
            $documento = $this->maquina->peloSistema($documento, StatusDocumento::Normalizando);
        }
        if ($documento->status !== StatusDocumento::Normalizando) {
            return; // Reexecução de um Job já concluído: nada a fazer.
        }

        try {
            $paginas = $this->gerarPaginas($documento);
        } catch (ErroExtracao $e) {
            $this->maquina->peloSistema($documento, StatusDocumento::Falha, [
                'erro' => ['codigo' => $e->codigo, 'mensagem' => $e->getMessage()],
            ]);

            return;
        } catch (Throwable) {
            // A mensagem da exceção pode conter trechos do arquivo: gravamos só um texto fixo.
            $this->maquina->peloSistema($documento, StatusDocumento::Falha, [
                'erro' => ['codigo' => 'ARQUIVO_ILEGIVEL', 'mensagem' => 'Não foi possível abrir o arquivo.'],
            ]);

            return;
        }

        $this->maquina->peloSistema($documento, StatusDocumento::Extraindo, ['paginas' => $paginas ?: null]);
        ExtrairDocumento::dispatch($documento->id);
    }

    /**
     * Gera as imagens das páginas sem mexer no status (também usado pelo extracao:benchmark).
     *
     * @return int quantidade de páginas geradas (0 para XML)
     *
     * @throws ErroExtracao
     */
    public function gerarPaginas(Documento $documento): int
    {
        return match ($documento->formato) {
            FormatoDocumento::Imagem => $this->normalizarImagem($documento),
            FormatoDocumento::Pdf => $this->normalizarPdf($documento),
            FormatoDocumento::NfeXml => 0,
        };
    }

    private function normalizarImagem(Documento $documento): int
    {
        $disco = Storage::disk('local');
        $lado = config()->integer('finances.documentos.lado_maximo_px');
        $imagem = (new ImageManager(new Driver))
            ->read($disco->path($documento->storage_path))
            ->orient()
            ->scaleDown($lado, $lado);

        $destino = $this->caminhoPagina($documento, 1, 'jpg');
        $disco->put($destino, (string) $imagem->toJpeg(85));
        $this->registrarPagina($documento, 1, $destino, $imagem->width(), $imagem->height());

        return 1;
    }

    private function normalizarPdf(Documento $documento): int
    {
        $disco = Storage::disk('local');
        $origem = $disco->path($documento->storage_path);
        // Prefixo temporário dos arquivos que o pdftoppm gera: "<uuid>-tmp-1.png", "-tmp-01.png"...
        $prefixo = $disco->path(dirname($documento->storage_path)."/{$documento->uuid}-tmp");

        $lado = (string) config()->integer('finances.documentos.lado_maximo_px');
        $resultado = Process::timeout(120)->run(['pdftoppm', '-r', '150', '-scale-to', $lado, '-png', $origem, $prefixo]);
        if ($resultado->exitCode() === 127) {
            throw new ErroExtracao('DEPENDENCIA_AUSENTE', 'pdftoppm não está instalado no container.');
        }
        if (! $resultado->successful()) {
            throw new ErroExtracao('ARQUIVO_ILEGIVEL', 'PDF corrompido ou protegido por senha.');
        }

        // pdftoppm numera com zeros à esquerda conforme o total (p-1, p-01...): procuramos os gerados.
        $gerados = glob($prefixo.'-*.png') ?: [];
        sort($gerados, SORT_NATURAL);
        $numero = 0;
        foreach ($gerados as $arquivo) {
            $numero++;
            $destino = $this->caminhoPagina($documento, $numero, 'png');
            rename($arquivo, $disco->path($destino));
            [$largura, $altura] = getimagesize($disco->path($destino)) ?: [0, 0];
            $this->registrarPagina($documento, $numero, $destino, (int) $largura, (int) $altura);
        }

        if ($numero === 0) {
            throw new ErroExtracao('ARQUIVO_ILEGIVEL', 'O PDF não tem páginas legíveis.');
        }

        return $numero;
    }

    private function caminhoPagina(Documento $documento, int $numero, string $extensao): string
    {
        return dirname($documento->storage_path)."/{$documento->uuid}-p{$numero}.{$extensao}";
    }

    private function registrarPagina(Documento $documento, int $numero, string $caminho, int $largura, int $altura): void
    {
        DocumentoPagina::query()->updateOrInsert(
            ['documento_id' => $documento->id, 'numero' => $numero],
            ['storage_path' => $caminho, 'largura' => $largura, 'altura' => $altura],
        );
    }
}
