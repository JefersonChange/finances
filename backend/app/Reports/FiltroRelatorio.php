<?php

declare(strict_types=1);

namespace App\Reports;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * O QUE É: o filtro comum a todos os relatórios: período (mês inicial e final), base de data
 *   (competência ou pagamento) e, opcionalmente, um funcionário.
 * POR QUE EXISTE: Spec 10 RN-02 e seção 7. Os 4 relatórios e o snapshot recebem o MESMO objeto,
 *   então "o mesmo período" significa a mesma coisa em toda a tela, no CSV e no MCP (I8).
 * QUEM USA: classes de app/Reports, RelatorioController, FecharPeriodo, (F6) tools MCP.
 * CONCEITOS:
 *   - O período é sempre de meses inteiros: `de` = dia 1 do mês inicial, `ate` = último dia do
 *     mês final. "2026-03" a "2026-03" é março inteiro.
 *   - `coluna()` devolve um nome de coluna FIXO (nunca vem do usuário): seguro para entrar no SQL.
 * VEJA TAMBÉM: docs/specs/10-relatorios-e-fechamento.md.
 */
final readonly class FiltroRelatorio
{
    public const string BASE_COMPETENCIA = 'competencia';

    public const string BASE_PAGAMENTO = 'pagamento';

    public CarbonImmutable $de;

    public CarbonImmutable $ate;

    public function __construct(
        CarbonImmutable $de,
        CarbonImmutable $ate,
        public string $base = self::BASE_COMPETENCIA,
        public ?int $funcionarioId = null,
    ) {
        if (! in_array($base, [self::BASE_COMPETENCIA, self::BASE_PAGAMENTO], true)) {
            throw new InvalidArgumentException("Base de data desconhecida: {$base}");
        }

        $this->de = $de->startOfMonth();
        $this->ate = $ate->endOfMonth()->startOfDay();
    }

    /** Atalho para "AAAA-MM" a "AAAA-MM". */
    public static function deMeses(string $de, string $ate, string $base = self::BASE_COMPETENCIA, ?int $funcionarioId = null): self
    {
        return new self(
            CarbonImmutable::createFromFormat('!Y-m', $de) ?: throw new InvalidArgumentException("Mês inválido: {$de}"),
            CarbonImmutable::createFromFormat('!Y-m', $ate) ?: throw new InvalidArgumentException("Mês inválido: {$ate}"),
            $base,
            $funcionarioId,
        );
    }

    /** Um mês só (dashboard e fechamento). */
    public static function doMes(CarbonImmutable $mes): self
    {
        return new self($mes, $mes);
    }

    /**
     * Coluna de data usada no filtro (RN-02). Valor fixo, nunca entrada do usuário.
     *
     * @return 'l.data_pagamento'|'l.data_competencia'
     */
    public function coluna(): string
    {
        return $this->base === self::BASE_PAGAMENTO ? 'l.data_pagamento' : 'l.data_competencia';
    }

    public function deTexto(): string
    {
        return $this->de->toDateString();
    }

    public function ateTexto(): string
    {
        return $this->ate->toDateString();
    }
}
