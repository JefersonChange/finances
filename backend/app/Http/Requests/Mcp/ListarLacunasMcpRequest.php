<?php

declare(strict_types=1);

namespace App\Http\Requests\Mcp;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * O QUE É: filtros da lista de lacunas do MCP (`?de=&ate=&page=&per_page=`).
 * POR QUE EXISTE: [Spec 12, seção 7] GET /api/v1/mcp/lacunas é só do admin (seção 8).
 * QUEM USA: McpController::lacunas.
 * VEJA TAMBÉM: docs/specs/12-servidor-mcp.md.
 */
final class ListarLacunasMcpRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('ver-lacunas-mcp');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'de' => ['nullable', 'date_format:Y-m-d'],
            'ate' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:de'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function porPagina(): int
    {
        return $this->filled('per_page') ? $this->integer('per_page') : 50;
    }
}
