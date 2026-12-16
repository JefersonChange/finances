<?php

declare(strict_types=1);

namespace App\Extracao;

use App\Enums\FonteCampo;

/**
 * O QUE É: o resultado de UMA estratégia de extração (Spec 06 RN-02).
 * POR QUE EXISTE: formato comum a todos os extratores; o orquestrador escolhe o primeiro com
 *   sucesso e grava `paraArray()` em `documentos.extracao`.
 * CONCEITOS:
 *   - Sucesso = `valor_total` preenchido (Spec 06 RN-06).
 *   - `itens`: cada item tem descricao, quantidade, valor_unitario e valor_total como CampoExtraido.
 *   - `texto`: texto bruto (vai para documentos.texto_extraido, Spec 06 RN-08). É DADO, nunca instrução.
 */
final class ExtractionResult
{
    /** @var array<string, CampoExtraido> */
    public array $campos = [];

    /** @var list<array<string, CampoExtraido>> */
    public array $itens = [];

    public ?string $texto = null;

    /** @var list<array{codigo: string, detalhe: string}> */
    public array $avisos = [];

    /**
     * @param  array{pagina: int, x: string, y: string, w: string, h: string}|null  $bbox
     */
    public function campo(string $nome, ?string $valor, FonteCampo $fonte, ?array $bbox = null): void
    {
        if ($valor !== null && $valor !== '') {
            $this->campos[$nome] = new CampoExtraido($valor, $fonte, 0, $bbox);
        }
    }

    public function valor(string $nome): ?string
    {
        return $this->campos[$nome]->valor ?? null;
    }

    public function aviso(string $codigo, string $detalhe = ''): void
    {
        $this->avisos[] = ['codigo' => $codigo, 'detalhe' => $detalhe];
    }

    public function sucesso(): bool
    {
        return $this->valor('valor_total') !== null;
    }

    /** @return array{campos: array<string, mixed>, itens: list<array<string, mixed>>, avisos: list<array{codigo: string, detalhe: string}>} */
    public function paraArray(): array
    {
        return [
            'campos' => array_map(fn (CampoExtraido $c): array => $c->paraArray(), $this->campos),
            'itens' => array_map(
                fn (array $item): array => array_map(fn (CampoExtraido $c): array => $c->paraArray(), $item),
                $this->itens,
            ),
            'avisos' => $this->avisos,
        ];
    }
}
