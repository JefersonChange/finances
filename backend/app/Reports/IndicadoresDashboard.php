<?php

declare(strict_types=1);

namespace App\Reports;

use App\Enums\StatusDocumento;
use App\Enums\StatusLancamento;
use App\Models\PeriodoFechado;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * O QUE É: os números do Dashboard de um mês: os 4 cards (investimento, retorno, saldo, ROI), as
 *   pendências (documentos e rascunhos) e a taxa de correção humana.
 * POR QUE EXISTE: [Spec 10 RN-11] uma chamada só para a tela inicial, com tudo vindo do SQL (ADR 5).
 * QUEM USA: DashboardController, (F6) tool MCP de indicadores.
 * CONCEITOS:
 *   - Os cards somam os lançamentos de TODOS os itens no mês (mesma base dos relatórios, RN-01).
 *   - Pendências não dependem do mês: "o que está esperando alguém agora".
 *   - `fechado` diz se o mês tem selo Fechado (a tela mostra o selo e o hash curto).
 * VEJA TAMBÉM: TaxaCorrecaoHumana.php, RankingRoi.php.
 */
final class IndicadoresDashboard
{
    public function __construct(
        private readonly RankingRoi $ranking,
        private readonly TaxaCorrecaoHumana $taxaCorrecao,
    ) {}

    /**
     * @return array{mes: string, investimento: string, retorno: string, saldo: string, roi: string|null, documentos_pendentes: int, rascunhos_pendentes: int, fechado: bool, ranking: list<array<string, mixed>>, taxa_correcao: array<string, mixed>}
     */
    public function executar(CarbonImmutable $mes): array
    {
        $filtro = FiltroRelatorio::doMes($mes);

        $somas = ConsultaBase::lancamentosAprovados($filtro)
            ->selectRaw(ConsultaBase::somaDirecao('CUSTO').' AS investimento')
            ->selectRaw(ConsultaBase::somaDirecao('RETORNO').' AS retorno');

        $cards = DB::query()->fromSub($somas, 's')
            ->select(['s.investimento', 's.retorno'])
            ->selectRaw('(s.retorno - s.investimento)::numeric(16, 2) AS saldo')
            ->selectRaw(Roi::expressao('s.retorno', 's.investimento').' AS roi')
            ->first();

        $documentosPendentes = DB::table('documentos')
            ->whereIn('status', [StatusDocumento::AguardandoRevisao->value, StatusDocumento::Falha->value])
            ->count();

        $rascunhos = DB::table('lancamentos')->where('status', StatusLancamento::Rascunho->value)->count();

        return [
            'mes' => $filtro->de->format('Y-m'),
            'investimento' => ConsultaBase::texto($cards->investimento ?? '0.00'),
            'retorno' => ConsultaBase::texto($cards->retorno ?? '0.00'),
            'saldo' => ConsultaBase::texto($cards->saldo ?? '0.00'),
            'roi' => ConsultaBase::textoOuNulo($cards?->roi),
            'documentos_pendentes' => $documentosPendentes,
            'rascunhos_pendentes' => $rascunhos,
            'fechado' => PeriodoFechado::estaFechado($filtro->de),
            'ranking' => $this->ranking->executar($filtro, 10),
            'taxa_correcao' => $this->taxaCorrecao->executar(CarbonImmutable::now()),
        ];
    }
}
