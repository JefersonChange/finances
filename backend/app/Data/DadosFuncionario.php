<?php

declare(strict_types=1);

namespace App\Data;

use Carbon\CarbonImmutable;

/**
 * O QUE É: os dados de um funcionário que entram nas Actions de criar/editar.
 * POR QUE EXISTE: entrada tipada para as Actions (ver DadosLancamento).
 * QUEM USA: FuncionarioRequest::paraDados(), CriarFuncionario, AtualizarFuncionario.
 * CONCEITOS:
 *   - `cpf` chega como foi digitado; a Action normaliza (Spec 02 RN-02).
 */
final readonly class DadosFuncionario
{
    public function __construct(
        public string $nome,
        public string $cpf,
        public string $cargo,
        public ?string $centroCusto,
        public CarbonImmutable $admitidoEm,
        public ?CarbonImmutable $desligadoEm,
        public bool $ativo,
    ) {}
}
