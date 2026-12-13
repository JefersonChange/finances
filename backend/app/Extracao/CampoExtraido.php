<?php

declare(strict_types=1);

namespace App\Extracao;

use App\Enums\FonteCampo;

/**
 * O QUE É: um campo lido de um documento: valor, confiança, fonte e onde está na página.
 * POR QUE EXISTE: [Spec 06 RN-03] a revisão mostra a fonte e a confiança de cada campo e destaca
 *   o `bbox` no visualizador.
 * CONCEITOS:
 *   - `confianca` em CENTÉSIMOS inteiros (0 a 100): 0,80 = 80. No JSON sai como texto "0.80".
 *     É calculada por regras (CalculadoraConfianca), nunca pela opinião do modelo (Spec 07 RN-12).
 *   - `bbox`: retângulo normalizado de 0 a 1 em relação à página (x, y do canto superior esquerdo).
 */
final class CampoExtraido
{
    /**
     * @param  array{pagina: int, x: string, y: string, w: string, h: string}|null  $bbox
     */
    public function __construct(
        public readonly ?string $valor,
        public readonly FonteCampo $fonte,
        public int $confianca = 0,
        public readonly ?array $bbox = null,
    ) {}

    /** @return array{valor: string|null, confianca: string, fonte: string, bbox: array{pagina: int, x: string, y: string, w: string, h: string}|null} */
    public function paraArray(): array
    {
        return [
            'valor' => $this->valor,
            'confianca' => sprintf('%d.%02d', intdiv($this->confianca, 100), $this->confianca % 100),
            'fonte' => $this->fonte->value,
            'bbox' => $this->bbox,
        ];
    }
}
