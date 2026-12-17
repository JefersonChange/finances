<?php

declare(strict_types=1);

namespace App\Data;

/**
 * O QUE É: os dados de um grupo que entram na Action de criar.
 * POR QUE EXISTE: entrada tipada, no mesmo formato de DadosItem.
 * QUEM USA: CriarGrupo, DatabaseSeeder.
 */
final readonly class DadosGrupo
{
    public function __construct(
        public string $nome,
        public string $cor,
    ) {}
}
