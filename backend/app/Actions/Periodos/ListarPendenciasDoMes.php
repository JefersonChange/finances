<?php

declare(strict_types=1);

namespace App\Actions\Periodos;

use App\Enums\StatusDocumento;
use App\Enums\StatusLancamento;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * O QUE É: o que impede um mês de fechar: rascunhos com competência no mês e documentos ainda
 *   não resolvidos cuja data de emissão (quando conhecida) cai no mês.
 * POR QUE EXISTE: [Spec 10 RN-12] usada em dois lugares: o modal "Fechar mês" mostra a lista ANTES
 *   do clique (GET), e FecharPeriodo confere de novo DENTRO da transação (o que vale é a 2ª vez).
 * QUEM USA: FecharPeriodo, PeriodoFechadoController::pendencias.
 * CONCEITOS:
 *   - A data de emissão vem de `extracao->campos->data_emissao->valor` (AAAA-MM-DD, normalizada
 *     pela cascata). Documento ainda sem extração (RECEBIDO, NORMALIZANDO...) não tem data
 *     conhecida e não bloqueia: a spec diz "quando conhecida".
 *   - Só id, descrição, valor e status: nada de CPF ou texto do documento.
 * VEJA TAMBÉM: FecharPeriodo.php, docs/specs/10-relatorios-e-fechamento.md.
 */
final class ListarPendenciasDoMes
{
    /** Status de documento que ainda não chegaram ao fim (APROVADO ou REJEITADO). */
    private const array DOCUMENTOS_PENDENTES = [
        StatusDocumento::Recebido,
        StatusDocumento::Normalizando,
        StatusDocumento::Extraindo,
        StatusDocumento::AguardandoRevisao,
        StatusDocumento::Falha,
    ];

    /**
     * @return array{rascunhos: list<array{id: int, descricao: string, valor: string, data_competencia: string, direcao: string, funcionario_id: int|null}>, documentos: list<array{id: int, nome_original: string, status: string, data_emissao: string}>}
     */
    public function executar(CarbonImmutable $competencia): array
    {
        $de = $competencia->startOfMonth()->toDateString();
        $ate = $competencia->endOfMonth()->toDateString();

        $rascunhos = DB::table('lancamentos as l')
            ->join('tipos_lancamento as t', 't.id', '=', 'l.tipo_id')
            ->where('l.status', StatusLancamento::Rascunho->value)
            ->whereBetween('l.data_competencia', [$de, $ate])
            ->orderBy('l.id')
            ->selectRaw(<<<'SQL'
                l.id,
                l.descricao,
                l.valor,
                l.data_competencia,
                t.direcao,
                (SELECT r.funcionario_id FROM rateios r WHERE r.lancamento_id = l.id ORDER BY r.funcionario_id LIMIT 1) AS funcionario_id
            SQL)
            ->get();

        $documentos = DB::table('documentos')
            ->whereIn('status', array_map(fn (StatusDocumento $s): string => $s->value, self::DOCUMENTOS_PENDENTES))
            ->selectRaw("id, nome_original, status, left(extracao->'campos'->'data_emissao'->>'valor', 10) AS data_emissao")
            ->whereRaw("(extracao->'campos'->'data_emissao'->>'valor') ~ '^\\d{4}-\\d{2}-\\d{2}'")
            ->whereRaw("left(extracao->'campos'->'data_emissao'->>'valor', 10)::date BETWEEN ? AND ?", [$de, $ate])
            ->orderBy('id')
            ->get();

        return [
            'rascunhos' => array_values($rascunhos->map(fn (object $l): array => [
                'id' => (int) (is_numeric($l->id) ? $l->id : 0),
                'descricao' => is_string($l->descricao) ? $l->descricao : '',
                'valor' => is_string($l->valor) ? $l->valor : '',
                'data_competencia' => is_string($l->data_competencia) ? $l->data_competencia : '',
                'direcao' => is_string($l->direcao) ? $l->direcao : '',
                'funcionario_id' => isset($l->funcionario_id) && is_numeric($l->funcionario_id)
                    ? (int) $l->funcionario_id
                    : null,
            ])->all()),
            'documentos' => array_values($documentos->map(fn (object $d): array => [
                'id' => (int) (is_numeric($d->id) ? $d->id : 0),
                'nome_original' => is_string($d->nome_original) ? $d->nome_original : '',
                'status' => is_string($d->status) ? $d->status : '',
                'data_emissao' => is_string($d->data_emissao) ? $d->data_emissao : '',
            ])->all()),
        ];
    }
}
