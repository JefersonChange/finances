<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\FuncionarioFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * O QUE É: uma pessoa cujo custo e retorno o sistema acompanha.
 * POR QUE EXISTE: Spec 02. Não confundir com User (quem OPERA o sistema).
 * QUEM USA: Actions de funcionário, rateios, FuncionarioResource, relatórios.
 * CONCEITOS:
 *   - [Laravel] Cast `encrypted`: o Laravel cifra o CPF com a APP_KEY ao gravar e decifra ao ler.
 *     No banco fica um texto longo e ilegível (Spec 02 RN-03).
 *   - [Laravel] #[Hidden]: `cpf` e `cpf_hash` nunca saem num toArray()/JSON acidental. Quem
 *     mostra o CPF é o FuncionarioResource, mascarado conforme o papel.
 *   - [Laravel] Local scope (`scopeFiltrar`): filtros reutilizáveis chamados como `Funcionario::filtrar(...)`.
 * VEJA TAMBÉM: app/Support/Cpf.php, docs/specs/02-funcionarios.md.
 *
 * @property int $id
 * @property string $nome
 * @property string $cpf CPF normalizado (11 dígitos), já decifrado
 * @property string $cpf_hash
 * @property string $cargo
 * @property string|null $centro_custo
 * @property bool $ativo
 * @property CarbonImmutable $admitido_em
 * @property CarbonImmutable|null $desligado_em
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['nome', 'cpf', 'cpf_hash', 'cargo', 'centro_custo', 'ativo', 'admitido_em', 'desligado_em'])]
#[Hidden(['cpf', 'cpf_hash'])]
class Funcionario extends Model
{
    /** @use HasFactory<FuncionarioFactory> */
    use HasFactory;

    protected $table = 'funcionarios';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'cpf' => 'encrypted',
            'ativo' => 'boolean',
            'admitido_em' => 'immutable_date',
            'desligado_em' => 'immutable_date',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** @return HasMany<Rateio, $this> */
    public function rateios(): HasMany
    {
        return $this->hasMany(Rateio::class);
    }

    /**
     * [Spec 02 RN-08] "Foto" do funcionário que pode ir para a auditoria (antes/depois).
     * Lista EXPLÍCITA de campos: uma coluna sensível nova não vaza para a auditoria por padrão.
     *
     * @return array<string, mixed>
     */
    public function dadosAuditaveis(): array
    {
        return [
            'nome' => $this->nome,
            'cargo' => $this->cargo,
            'centro_custo' => $this->centro_custo,
            'ativo' => $this->ativo,
            'admitido_em' => $this->admitido_em->toDateString(),
            'desligado_em' => $this->desligado_em?->toDateString(),
        ];
    }

    /** [Spec 02 RN-10] Primeira palavra do nome, usada no pseudônimo do MCP (F6). */
    public function primeiroNome(): string
    {
        return explode(' ', trim($this->nome))[0];
    }

    /**
     * [Spec 02 RN-07] Filtros da lista. Cada chave é opcional.
     *
     * @param  Builder<self>  $query
     * @param  array{nome?: string|null, cpf_hash?: string|null, cargo?: string|null, centro_custo?: string|null, ativo?: bool|null}  $filtros
     */
    public function scopeFiltrar(Builder $query, array $filtros): void
    {
        $nome = $filtros['nome'] ?? null;
        if ($nome !== null && $nome !== '') {
            // f_unaccent + lower dos dois lados: "joao" acha "João" (usa o índice funcionarios_nome_busca_idx).
            $query->whereRaw('lower(f_unaccent(nome)) LIKE lower(f_unaccent(?))', ['%'.self::escaparLike($nome).'%']);
        }

        if (($filtros['cpf_hash'] ?? null) !== null) {
            $query->where('cpf_hash', $filtros['cpf_hash']);
        }

        $cargo = $filtros['cargo'] ?? null;
        if ($cargo !== null && $cargo !== '') {
            $query->whereRaw('lower(f_unaccent(cargo)) LIKE lower(f_unaccent(?))', ['%'.self::escaparLike($cargo).'%']);
        }

        $centro = $filtros['centro_custo'] ?? null;
        if ($centro !== null && $centro !== '') {
            $query->where('centro_custo', $centro);
        }

        if (($filtros['ativo'] ?? null) !== null) {
            $query->where('ativo', $filtros['ativo']);
        }
    }

    /** `%` e `_` digitados pelo usuário viram texto literal, não curingas do LIKE. */
    private static function escaparLike(string $texto): string
    {
        return addcslashes($texto, '\\%_');
    }
}
