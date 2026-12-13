<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\FormatoDocumento;
use App\Enums\StatusDocumento;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * O QUE É: um arquivo enviado (nota fiscal em XML, PDF ou foto) e o estado do processamento dele.
 * POR QUE EXISTE: Spec 05 / [ADR 11]. É o comprovante do cadastro (enviado antes de salvar)
 *   ou um anexo extra de um rascunho. Conferir o anexo não cria nem aprova o lançamento.
 * QUEM USA: Actions em app/Actions/Documentos e app/Actions/Revisao, Jobs, DocumentoResource.
 * CONCEITOS:
 *   - `status` e `version` NÃO estão no #[Fillable] e NUNCA são atribuídos direto: só a
 *     DocumentoStateMachine muda (Spec 05 RN-07). Um teste de arquitetura confere isso.
 *   - `extracao` (JSONB): resultado da cascata + rascunho da revisão + valores finais (Spec 08).
 *
 * @property int $id
 * @property string $uuid
 * @property FormatoDocumento $formato
 * @property string $nome_original
 * @property string $sha256
 * @property string|null $chave_acesso
 * @property string $storage_path
 * @property string $mime
 * @property int $tamanho_bytes
 * @property int|null $paginas
 * @property StatusDocumento $status
 * @property string|null $texto_extraido
 * @property array<string, mixed>|null $extracao
 * @property array{codigo: string, mensagem: string, documento_id?: int}|null $erro
 * @property int $version
 * @property int|null $revisando_por
 * @property CarbonImmutable|null $revisando_desde
 * @property int|null $lancamento_id
 * @property int $enviado_por
 * @property string|null $motivo_rejeicao
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User|null $revisor
 * @property-read User $remetente
 */
#[Fillable(['uuid', 'formato', 'nome_original', 'sha256', 'storage_path', 'mime', 'tamanho_bytes', 'enviado_por', 'lancamento_id'])]
class Documento extends Model
{
    protected function casts(): array
    {
        return [
            'formato' => FormatoDocumento::class,
            'status' => StatusDocumento::class,
            'extracao' => 'array',
            'erro' => 'array',
            'revisando_desde' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** @return HasMany<DocumentoPagina, $this> */
    public function paginasGeradas(): HasMany
    {
        return $this->hasMany(DocumentoPagina::class)->orderBy('numero');
    }

    /** @return BelongsTo<Lancamento, $this> */
    public function lancamento(): BelongsTo
    {
        return $this->belongsTo(Lancamento::class);
    }

    /** @return BelongsTo<User, $this> */
    public function revisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revisando_por');
    }

    /** @return BelongsTo<User, $this> */
    public function remetente(): BelongsTo
    {
        return $this->belongsTo(User::class, 'enviado_por');
    }

    /** [Spec 08 RN-01] A marca "fulano está revisando" vale 15 minutos. */
    public function revisaoAtivaDeOutro(User $usuario): bool
    {
        return $this->revisando_por !== null
            && $this->revisando_por !== $usuario->id
            && $this->revisando_desde !== null
            && $this->revisando_desde->greaterThan(now()->subMinutes(15));
    }
}
