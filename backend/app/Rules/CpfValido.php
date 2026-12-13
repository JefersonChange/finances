<?php

declare(strict_types=1);

namespace App\Rules;

use App\Support\Cpf;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * O QUE É: regra de validação "é um CPF válido" para FormRequests.
 * POR QUE EXISTE: [Spec 02 RN-01, RN-02] aceita com ou sem pontuação e confere o DV.
 * QUEM USA: FuncionarioRequest.
 * CONCEITOS:
 *   - [Laravel] ValidationRule: classe com validate(); chamar $fail() marca o campo como inválido.
 */
final class CpfValido implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! Cpf::valido($value)) {
            $fail('Informe um CPF válido.');
        }
    }
}
