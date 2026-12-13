<?php

declare(strict_types=1);

namespace App\Http\Requests\Lancamentos;

use App\Actions\Lancamentos\ValidarMotivo;
use App\Models\Lancamento;
use Illuminate\Foundation\Http\FormRequest;

/**
 * O QUE É: validação do `motivo` para rejeitar ou desaprovar um lançamento.
 * POR QUE EXISTE: Spec 04 RN-05 e RN-17 (3 a 500 caracteres).
 * QUEM USA: LancamentoController::rejeitar e ::desaprovar.
 * CONCEITOS:
 *   - A permissão depende da rota: rejeitar (admin ou revisor) ou desaprovar (só admin).
 *     O nome da habilidade da Policy vem do nome da rota (`lancamentos.rejeitar` → `rejeitar`).
 */
final class MotivoRequest extends FormRequest
{
    public function authorize(): bool
    {
        $lancamento = $this->route('lancamento');
        $habilidade = str((string) $this->route()?->getName())->afterLast('.')->toString();

        return $lancamento instanceof Lancamento
            && in_array($habilidade, ['rejeitar', 'desaprovar'], true)
            && (bool) $this->user()?->can($habilidade, $lancamento);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'motivo' => ['required', 'string', 'min:'.ValidarMotivo::MINIMO, 'max:'.ValidarMotivo::MAXIMO],
        ];
    }
}
