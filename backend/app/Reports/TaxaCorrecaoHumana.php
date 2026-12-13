<?php

declare(strict_types=1);

namespace App\Reports;

use App\Enums\StatusDocumento;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * O QUE É: quantos campos extraídos automaticamente o revisor precisou corrigir, por campo e por
 *   fonte (estratégia de extração), nos documentos aprovados nos últimos N dias.
 * POR QUE EXISTE: [Spec 08 RN-14] é a medida honesta da qualidade da extração. A confiança diz o
 *   que o sistema ACHA; a taxa de correção diz o que o humano precisou mudar.
 * QUEM USA: IndicadoresDashboard.
 * CONCEITOS:
 *   - Lê `documentos.extracao->'final'->'campos'`, gravado por AprovarDocumento:
 *     `{ "valor_total": {"extraido": "123.45", "final": "123.40", "fonte": "PdfTextLayerExtractor"} }`.
 *   - `jsonb_each` transforma o objeto em linhas (uma por campo); daí é SQL comum.
 *   - Só conta campo que FOI extraído (`extraido` não nulo): campo que o revisor preencheu do zero
 *     não é correção, é lacuna.
 *   - Corrigido = `final IS DISTINCT FROM extraido` (comparação de texto; os dois lados passaram
 *     pelo mesmo normalizador).
 *   - taxa = corrigidos / extraídos, em SQL, com NULLIF (sem campos → null, nunca divisão por zero).
 * VEJA TAMBÉM: app/Actions/Revisao/AprovarDocumento.php (camposFinais), docs/specs/08-revisao-lado-a-lado.md.
 */
final class TaxaCorrecaoHumana
{
    /**
     * @return array{dias: int, geral: array{extraidos: int, corrigidos: int, taxa: string|null}, por_campo: list<array{campo: string, extraidos: int, corrigidos: int, taxa: string|null}>, por_fonte: list<array{fonte: string, extraidos: int, corrigidos: int, taxa: string|null}>}
     */
    public function executar(CarbonImmutable $ate, int $dias = 30): array
    {
        $desde = $ate->subDays($dias);

        $campos = DB::table('documentos as d')
            ->crossJoin(DB::raw("LATERAL jsonb_each(d.extracao->'final'->'campos') AS c(campo, dados)"))
            ->where('d.status', StatusDocumento::Aprovado->value)
            ->whereRaw("(d.extracao->'final'->>'aprovado_em')::timestamptz BETWEEN ? AND ?", [$desde->toIso8601String(), $ate->toIso8601String()])
            ->whereRaw("c.dados->>'extraido' IS NOT NULL")
            ->selectRaw("c.campo, COALESCE(c.dados->>'fonte', 'desconhecida') AS fonte")
            ->selectRaw("(c.dados->>'final' IS DISTINCT FROM c.dados->>'extraido')::int AS corrigido");

        /** @param 'campo'|'fonte'|null $chave */
        $agrupar = function (?string $chave) use ($campos): array {
            $q = DB::query()->fromSub($campos, 'x')
                ->selectRaw('count(*) AS extraidos, COALESCE(sum(x.corrigido), 0) AS corrigidos')
                ->selectRaw('round(sum(x.corrigido)::numeric / NULLIF(count(*), 0), 4) AS taxa');

            if ($chave !== null) {
                $q->addSelect("x.{$chave}")->groupBy("x.{$chave}")->orderBy("x.{$chave}");
            }

            return array_values($q->get()->map(fn (object $l): array => [
                'chave' => $chave !== null ? ConsultaBase::texto($l->{$chave}) : '',
                'extraidos' => ConsultaBase::inteiro($l->extraidos),
                'corrigidos' => ConsultaBase::inteiro($l->corrigidos),
                'taxa' => ConsultaBase::textoOuNulo($l->taxa),
            ])->all());
        };

        $geral = $agrupar(null)[0] ?? ['extraidos' => 0, 'corrigidos' => 0, 'taxa' => null];

        return [
            'dias' => $dias,
            'geral' => ['extraidos' => $geral['extraidos'], 'corrigidos' => $geral['corrigidos'], 'taxa' => $geral['taxa']],
            'por_campo' => array_map(fn (array $l): array => ['campo' => $l['chave'], 'extraidos' => $l['extraidos'], 'corrigidos' => $l['corrigidos'], 'taxa' => $l['taxa']], $agrupar('campo')),
            'por_fonte' => array_map(fn (array $l): array => ['fonte' => $l['chave'], 'extraidos' => $l['extraidos'], 'corrigidos' => $l['corrigidos'], 'taxa' => $l['taxa']], $agrupar('fonte')),
        ];
    }
}
