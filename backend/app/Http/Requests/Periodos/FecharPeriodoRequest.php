<?php

declare(strict_types=1);

namespace App\Http\Requests\Periodos;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use LogicException;

/**
 * O QUE É: validação de `POST /periodos-fechados {competencia: "AAAA-MM"}`.
 * POR QUE EXISTE: [Spec 10 seção 7]. O papel (admin) e as regras de negócio (mês passado, já
 *   fechado, pendências) ficam em FecharPeriodo.
 * QUEM USA: PeriodoFechadoController::store.
 */
final class FecharPeriodoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'competencia' => ['required', 'string', 'date_format:Y-m'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['competencia.date_format' => 'Informe o mês no formato AAAA-MM, por exemplo 2026-03.'];
    }

    public function competencia(): CarbonImmutable
    {
        $data = CarbonImmutable::createFromFormat('!Y-m', $this->string('competencia')->toString());

        return $data ?: throw new LogicException('competencia já foi validada.');
    }
}
