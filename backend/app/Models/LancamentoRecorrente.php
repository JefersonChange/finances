<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\DinheiroCast;
use App\Data\DadosRecorrencia;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Database\Factories\LancamentoRecorrenteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * O QUE É: um lançamento que se repete todo mês (salário, bolsa, mentoria): o "molde" que gera um
 *   RASCUNHO por mês.
 * POR QUE EXISTE: [Spec 09] digitar o salário de 30 pessoas todo mês é trabalho repetido e fonte de
 *   erro. A recorrência gera o rascunho; uma pessoa continua aprovando (I1).
 * QUEM USA: Actions de app/Actions/Recorrencias, RecorrenciaController, comando recorrencias:gerar.
 * CONCEITOS:
 *   - [Invariante I5] `valor` é Money (DinheiroCast), nunca float.
 *   - [Spec 09 RN-06] editar a recorrência NÃO muda rascunhos já gerados: cada rascunho copia o
 *     valor no momento da geração.
 *   - `dataDeGeracao()`: [Spec 09 RN-02] o `dia_do_mes` do mês; se o mês não tem esse dia (31 em
 *     fevereiro), o último dia do mês.
 * VEJA TAMBÉM: docs/specs/09-recorrencias.md, app/Actions/Recorrencias/GerarRascunhosRecorrentes.php.
 *
 * @property int $id
 * @property int $funcionario_id
 * @property int $tipo_id
 * @property string $descricao
 * @property Money $valor
 * @property int $dia_do_mes
 * @property CarbonImmutable $inicio
 * @property CarbonImmutable|null $fim
 * @property bool $ativo
 * @property int|null $criado_por
 * @property-read Funcionario $funcionario
 * @property-read TipoLancamento $tipo
 */
#[Fillable(['funcionario_id', 'tipo_id', 'descricao', 'valor', 'dia_do_mes', 'inicio', 'fim', 'ativo'])]
class LancamentoRecorrente extends Model
{
    /** @use HasFactory<LancamentoRecorrenteFactory> */
    use HasFactory;

    protected $table = 'lancamentos_recorrentes';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'valor' => DinheiroCast::class,
            'dia_do_mes' => 'integer',
            'inicio' => 'immutable_date',
            'fim' => 'immutable_date',
            'ativo' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Funcionario, $this> */
    public function funcionario(): BelongsTo
    {
        return $this->belongsTo(Funcionario::class);
    }

    /** @return BelongsTo<TipoLancamento, $this> */
    public function tipo(): BelongsTo
    {
        return $this->belongsTo(TipoLancamento::class, 'tipo_id');
    }

    /** @return HasMany<Lancamento, $this> */
    public function lancamentos(): HasMany
    {
        return $this->hasMany(Lancamento::class, 'recorrencia_id');
    }

    /** [Spec 09 RN-02] Dia de geração dentro do mês informado (31 em fevereiro → 28 ou 29). */
    public function dataDeGeracao(CarbonImmutable $mes): CarbonImmutable
    {
        $inicioDoMes = $mes->startOfMonth();

        return $inicioDoMes->setDay(min($this->dia_do_mes, $inicioDoMes->daysInMonth));
    }

    /**
     * Atributos a gravar a partir dos dados validados. [Spec 09 RN-01] Descrição vazia → nome do tipo.
     *
     * @return array<string, mixed>
     */
    public static function atributosDe(DadosRecorrencia $dados): array
    {
        $descricao = trim($dados->descricao);
        if ($descricao === '') {
            $nome = TipoLancamento::query()->whereKey($dados->tipoId)->value('nome');
            $descricao = is_string($nome) ? $nome : '';
        }

        return [
            'funcionario_id' => $dados->funcionarioId,
            'tipo_id' => $dados->tipoId,
            'descricao' => $descricao,
            'valor' => $dados->valor,
            'dia_do_mes' => $dados->diaDoMes,
            'inicio' => $dados->inicio,
            'fim' => $dados->fim,
            'ativo' => $dados->ativo,
        ];
    }

    /**
     * Retrato para a auditoria (valor como string, datas como AAAA-MM-DD).
     *
     * @return array<string, mixed>
     */
    public function dadosAuditaveis(): array
    {
        return [
            'funcionario_id' => $this->funcionario_id,
            'tipo_id' => $this->tipo_id,
            'descricao' => $this->descricao,
            'valor' => (string) $this->valor->getAmount(),
            'dia_do_mes' => $this->dia_do_mes,
            'inicio' => $this->inicio->toDateString(),
            'fim' => $this->fim?->toDateString(),
            'ativo' => $this->ativo,
        ];
    }
}
