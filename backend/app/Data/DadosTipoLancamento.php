<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\DirecaoLancamento;

/**
 * O QUE É: os dados de um tipo de lançamento que entram nas Actions de criar/editar.
 * QUEM USA: TipoLancamentoRequest::paraDados(), CriarTipoLancamento, AtualizarTipoLancamento.
 */
final readonly class DadosTipoLancamento
{
    public function __construct(
        public string $nome,
        public DirecaoLancamento $direcao,
        public ?string $descricao,
        public bool $ativo,
    ) {}
}
