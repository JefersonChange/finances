<?php

declare(strict_types=1);

namespace App\Actions\Lancamentos;

use App\Data\LinhaRateio;
use App\Models\Funcionario;
use App\Support\Percentual;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * O QUE É: confere uma lista de linhas de rateio e devolve a lista normalizada.
 * POR QUE EXISTE: Spec 04 RN-07, RN-08 e RN-10; Spec 02 RN-06.
 *   - cada percentual com até 2 casas, 0 < p ≤ 100;
 *   - um funcionário no máximo uma vez;
 *   - funcionário precisa existir e estar ativo (exceto quem JÁ estava no rateio deste lançamento:
 *     desativar alguém depois não trava a aprovação do rascunho, Spec 04 seção 9);
 *   - [Invariante I3] se houver linhas, a soma é exatamente 100,00.
 *   Lista vazia é aceita: rascunho pode ficar sem rateio (RN-10). Quem exige rateio é a aprovação (I4).
 * QUEM USA: CriarRascunhoLancamento, AtualizarRascunhoLancamento.
 * CONCEITOS:
 *   - A soma é feita em CENTÉSIMOS INTEIROS (3334 + 3333 + 3333 = 10000), nunca em float.
 *   - Os erros usam a chave `rateios.N.campo`, o mesmo caminho que o FormRequest usa; o front
 *     mostra a mensagem na linha certa do RateioEditor (Spec 13 RN-07).
 * VEJA TAMBÉM: app/Support/Percentual.php.
 */
final class ValidarRateio
{
    /**
     * @param  list<LinhaRateio>  $linhas
     * @param  list<int>  $funcionariosJaNoRateio  quem já estava no rateio deste lançamento
     * @return list<array{funcionario_id: int, percentual: string}>
     */
    public function executar(array $linhas, array $funcionariosJaNoRateio = []): array
    {
        $erros = [];
        $soma = 0;
        $vistos = [];
        $normalizadas = [];

        foreach ($linhas as $i => $linha) {
            try {
                $centesimos = Percentual::emCentesimos($linha->percentual);
            } catch (InvalidArgumentException) {
                $erros["rateios.{$i}.percentual"] = 'Use um percentual com até 2 casas decimais.';

                continue;
            }

            if ($centesimos <= 0 || $centesimos > Percentual::CEM) {
                $erros["rateios.{$i}.percentual"] = 'O percentual deve ser maior que 0 e no máximo 100.';
            }

            if (isset($vistos[$linha->funcionarioId])) {
                $erros["rateios.{$i}.funcionario_id"] = 'Este funcionário já está no rateio.';
            }

            $vistos[$linha->funcionarioId] = true;
            $soma += $centesimos;
            $normalizadas[] = [
                'funcionario_id' => $linha->funcionarioId,
                'percentual' => Percentual::deCentesimos($centesimos),
            ];
        }

        $erros += $this->conferirFuncionarios($linhas, $funcionariosJaNoRateio);

        if ($erros === [] && $linhas !== [] && $soma !== Percentual::CEM) {
            $erros['rateios'] = 'A soma do rateio deve ser 100%. Hoje está em '.Percentual::deCentesimos($soma).'%.';
        }

        if ($erros !== []) {
            throw ValidationException::withMessages($erros);
        }

        return $normalizadas;
    }

    /**
     * @param  list<LinhaRateio>  $linhas
     * @param  list<int>  $funcionariosJaNoRateio
     * @return array<string, string>
     */
    private function conferirFuncionarios(array $linhas, array $funcionariosJaNoRateio): array
    {
        $ids = array_values(array_unique(array_map(fn (LinhaRateio $l): int => $l->funcionarioId, $linhas)));

        /** @var array<int, bool> $ativoPorId */
        $ativoPorId = Funcionario::query()->whereKey($ids)->pluck('ativo', 'id')->all();

        $erros = [];
        foreach ($linhas as $i => $linha) {
            $id = $linha->funcionarioId;

            if (! array_key_exists($id, $ativoPorId)) {
                $erros["rateios.{$i}.funcionario_id"] = 'Funcionário não encontrado.';
            } elseif (! $ativoPorId[$id] && ! in_array($id, $funcionariosJaNoRateio, true)) {
                // [Spec 02 RN-06] Inativo não entra em rateio NOVO.
                $erros["rateios.{$i}.funcionario_id"] = 'Funcionário inativo não pode entrar em um rateio novo.';
            }
        }

        return $erros;
    }
}
