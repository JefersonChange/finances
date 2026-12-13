<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Funcionario;
use App\Support\Cpf;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * O QUE É: formato JSON de um funcionário na API da SPA.
 * POR QUE EXISTE: Spec 02 seção 7. Decide, campo a campo, o que sai.
 * QUEM USA: FuncionarioController.
 * CONCEITOS:
 *   - [Spec 01 Q01.2] CPF completo (formatado) só para quem tem `verCpfCompleto` (admin); os outros
 *     papéis recebem `***.456.789-**`. A decisão é no servidor: o CPF completo nem chega ao navegador
 *     de quem não pode vê-lo.
 *   - O MCP NÃO usa esta classe: terá o McpFuncionarioResource, sem CPF algum (I9, F6).
 *
 * @mixin Funcionario
 */
final class FuncionarioResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $podeVerCpf = (bool) $request->user()?->can('verCpfCompleto', Funcionario::class);

        return [
            'id' => $this->id,
            'nome' => $this->nome,
            'cpf' => $podeVerCpf ? Cpf::formatar($this->cpf) : Cpf::mascarar($this->cpf),
            'cargo' => $this->cargo,
            'centro_custo' => $this->centro_custo,
            'ativo' => $this->ativo,
            'admitido_em' => $this->admitido_em->toDateString(),
            'desligado_em' => $this->desligado_em?->toDateString(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
