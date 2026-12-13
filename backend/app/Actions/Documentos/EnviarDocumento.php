<?php

declare(strict_types=1);

namespace App\Actions\Documentos;

use App\Actions\Auditoria\RegistrarAuditoria;
use App\Enums\FormatoDocumento;
use App\Exceptions\DocumentoDuplicadoException;
use App\Jobs\NormalizarDocumento;
use App\Models\Documento;
use App\Models\Lancamento;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * O QUE É: recebe UM arquivo enviado, confere formato e duplicidade, guarda no disco privado e
 *   enfileira a normalização.
 * POR QUE EXISTE: Spec 05 RN-01 a RN-05.
 * QUEM USA: DocumentoController::store (POST /documentos no cadastro; POST aninhado se o rascunho já existe).
 * CONCEITOS:
 *   - [Invariante I6] O SHA-256 do ORIGINAL é calculado ANTES de gravar o arquivo definitivo e de
 *     enfileirar qualquer Job. Duplicado → 409 com o id do original e nada novo no disco.
 *   - O formato vem do CONTEÚDO (finfo lê os "magic bytes"), não da extensão: um .exe renomeado
 *     para .pdf é recusado.
 *   - Corrida (duas abas enviando o mesmo arquivo juntas): o UNIQUE(sha256) barra a segunda e
 *     respondemos o mesmo 409.
 *   - O Job só é enfileirado depois do commit (afterCommit), para nunca processar um documento que
 *     não chegou a ser gravado.
 */
final class EnviarDocumento
{
    /** MIME detectado pelo conteúdo → formato do documento. */
    private const MIMES = [
        'application/pdf' => FormatoDocumento::Pdf,
        'image/jpeg' => FormatoDocumento::Imagem,
        'image/png' => FormatoDocumento::Imagem,
        'image/heic' => FormatoDocumento::Imagem,
        'image/heif' => FormatoDocumento::Imagem,
        'image/webp' => FormatoDocumento::Imagem,
        'application/xml' => FormatoDocumento::NfeXml,
        'text/xml' => FormatoDocumento::NfeXml,
    ];

    public function __construct(private readonly RegistrarAuditoria $auditoria) {}

    public function executar(UploadedFile $arquivo, User $remetente, ?Lancamento $lancamento = null): Documento
    {
        $caminhoTemporario = $arquivo->getRealPath();
        if ($caminhoTemporario === false) {
            throw ValidationException::withMessages(['arquivo' => 'Não foi possível ler o arquivo enviado.']);
        }

        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($caminhoTemporario);
        $formato = self::MIMES[$mime] ?? null;
        if ($formato === null) {
            throw ValidationException::withMessages([
                'arquivo' => 'Formato não aceito. Envie PDF, JPEG, PNG, HEIC, WEBP ou XML de NF-e.',
            ]);
        }

        if ($formato === FormatoDocumento::Pdf) {
            $this->conferirPaginas($caminhoTemporario);
        }

        $sha256 = (string) hash_file('sha256', $caminhoTemporario);
        $existente = Documento::query()->where('sha256', $sha256)->value('id');
        if (is_int($existente)) {
            throw new DocumentoDuplicadoException($existente);
        }

        $uuid = (string) Str::uuid();
        $extensao = $this->extensao($mime);
        $pasta = 'documentos/'.now()->format('Y/m');
        $caminho = "{$pasta}/{$uuid}.{$extensao}";

        try {
            $documento = DB::transaction(function () use ($arquivo, $remetente, $lancamento, $formato, $sha256, $uuid, $mime, $caminho, $pasta, $extensao): Documento {
                $documento = Documento::query()->create([
                    'uuid' => $uuid,
                    'formato' => $formato,
                    'nome_original' => mb_substr($arquivo->getClientOriginalName(), 0, 255),
                    'sha256' => $sha256,
                    'storage_path' => $caminho,
                    'mime' => $mime,
                    'tamanho_bytes' => (int) $arquivo->getSize(),
                    'enviado_por' => $remetente->id,
                    'lancamento_id' => $lancamento?->id,
                ]);

                // [Spec 05 RN-05] Disco `local` = storage/app/private: nunca acessível pela web.
                Storage::disk('local')->putFileAs($pasta, $arquivo, "{$uuid}.{$extensao}");

                $this->auditoria->executar('documento.enviado', $documento, $remetente, [
                    'formato' => $formato->value,
                    'tamanho_bytes' => $documento->tamanho_bytes,
                ]);

                NormalizarDocumento::dispatch($documento->id)->afterCommit();

                return $documento;
            });
        } catch (UniqueConstraintViolationException) {
            Storage::disk('local')->delete($caminho);
            $id = Documento::query()->where('sha256', $sha256)->value('id');
            throw new DocumentoDuplicadoException(is_int($id) ? $id : 0);
        }

        return $documento->refresh();
    }

    /** [Spec 05 RN-02] PDF com mais de 30 páginas é recusado já no envio. */
    private function conferirPaginas(string $caminho): void
    {
        $resultado = Process::timeout(30)->run(['pdfinfo', $caminho]);
        if (! $resultado->successful()) {
            // PDF ilegível ou protegido: aceitamos; a normalização marca FALHA ARQUIVO_ILEGIVEL e o
            // revisor ainda consegue preencher à mão (Spec 05 seção 9).
            return;
        }
        if (preg_match('/^Pages:\s+(\d+)/m', $resultado->output(), $m) === 1
            && (int) $m[1] > config()->integer('finances.documentos.paginas_maximo')) {
            throw ValidationException::withMessages([
                'arquivo' => 'O PDF pode ter no máximo '.config()->integer('finances.documentos.paginas_maximo').' páginas.',
            ]);
        }
    }

    private function extensao(string $mime): string
    {
        return match ($mime) {
            'application/pdf' => 'pdf',
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/heic', 'image/heif' => 'heic',
            'image/webp' => 'webp',
            default => 'xml',
        };
    }
}
