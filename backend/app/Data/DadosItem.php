<?php

declare(strict_types=1);

namespace App\Data;

/**
 * O QUE É: os dados de um item que entram nas Actions de criar/editar.
 * POR QUE EXISTE: entrada tipada para as Actions (ver DadosLancamento).
 * QUEM USA: SalvarItemRequest::paraDados(), CriarItem, AtualizarItem.
 */
final readonly class DadosItem
{
    public function __construct(
        public string $nome,
        public ?string $descricao,
        public bool $ativo,
        public ?int $grupoId = null,
    ) {}
}
