<?php

declare(strict_types=1);

namespace App\Http\Requests\Funcionarios;

use App\Support\Cpf;
use Illuminate\Foundation\Http\FormRequest;

/**
 * O QUE É: validação dos filtros da lista de funcionários (query string).
 * POR QUE EXISTE: Spec 02 RN-07. O filtro de CPF vira hash aqui: o CPF digitado nunca é comparado
 *   em claro com o banco (nem chega a uma consulta SQL).
 * QUEM USA: FuncionarioController::index.
 */
final class ListarFuncionariosRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'nome' => ['nullable', 'string', 'max:150'],
            'cpf' => ['nullable', 'string', 'max:20'],
            'cargo' => ['nullable', 'string', 'max:100'],
            'centro_custo' => ['nullable', 'string', 'max:50'],
            'ativo' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * @return array{nome: string|null, cpf_hash: string|null, cargo: string|null, centro_custo: string|null, ativo: bool|null}
     */
    public function filtros(): array
    {
        return [
            'nome' => $this->filled('nome') ? $this->string('nome')->toString() : null,
            // Busca por CPF é EXATA, via hash (Spec 02 RN-07): aceita com ou sem pontuação.
            'cpf_hash' => $this->filled('cpf') ? Cpf::hash($this->string('cpf')->toString()) : null,
            'cargo' => $this->filled('cargo') ? $this->string('cargo')->toString() : null,
            'centro_custo' => $this->filled('centro_custo') ? $this->string('centro_custo')->toString() : null,
            'ativo' => $this->filled('ativo') ? $this->boolean('ativo') : null,
        ];
    }

    public function porPagina(): int
    {
        return $this->filled('per_page') ? $this->integer('per_page') : 25;
    }
}
