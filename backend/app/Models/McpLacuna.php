<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * O QUE É: uma pergunta que o cliente MCP não conseguiu responder com as tools.
 * POR QUE EXISTE: [Spec 12 RN-09] serve de sinal para evoluir o MCP (novas tools, busca textual ou
 *   RAG, Spec 15). Quem decide olha a lista na tela de Configurações MCP.
 * QUEM USA: RegistrarLacunaMcp (cria), McpController::lacunas (lista), LacunaMcpResource.
 * CONCEITOS:
 *   - [Invariante I9] `pergunta` e `contexto` já estão mascarados quando chegam aqui.
 *   - Não tem `updated_at`: a lacuna nunca muda depois de gravada. `criado_em` vem do banco.
 * VEJA TAMBÉM: database/migrations/2026_12_18_100000_create_mcp_lacunas_table.php.
 *
 * @property int $id
 * @property string $pergunta
 * @property string|null $contexto
 * @property int $user_id
 * @property CarbonImmutable $criado_em
 * @property-read User $usuario
 */
#[Fillable(['pergunta', 'contexto', 'user_id'])]
class McpLacuna extends Model
{
    protected $table = 'mcp_lacunas';

    public const CREATED_AT = 'criado_em';

    public const UPDATED_AT = null;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['criado_em' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
