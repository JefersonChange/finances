<?php

declare(strict_types=1);

namespace App\Extracao;

use App\Enums\FonteCampo;
use App\Support\ValidacoesFiscais;

/**
 * O QUE É: calcula a confiança de cada campo extraído por REGRAS, e gera os avisos das validações.
 * POR QUE EXISTE: [Spec 07 RN-09 a RN-13] [CLAUDE.md] a confiança nunca vem da autoavaliação do
 *   modelo. É: base pela fonte + bônus por validação cruzada que passou; validação que falha zera o
 *   bônus e limita o campo a 0,30.
 * QUEM USA: OrquestradorExtracao (depois que uma estratégia vence).
 * CONCEITOS (valores em centésimos: 100 = 1,00):
 *   - Base: XML = 100; PDF_TEXTO = 80; MODELO = 40.
 *   - chave_acesso com DV válido: +50.
 *   - emitente_cnpj com DV válido: +40; e se bate com o CNPJ de dentro da chave: +20.
 *   - valor_total = Σ itens − desconto + frete: +40 no total e +20 em cada item.
 *   - data_emissao não futura e com ano/mês igual ao da chave: +30.
 *   - Limite: 100. Falha: o campo fica em no máximo 30 e vira aviso.
 *   - Exemplo: total lido pelo modelo (40) que bate com Σ itens (+40) = 80 (amarelo na tela).
 * VEJA TAMBÉM: docs/glossario.md (Confiança), tests/Unit/CalculadoraConfiancaTest.php.
 */
final class CalculadoraConfianca
{
    private const BASE = ['XML' => 100, 'PDF_TEXTO' => 80, 'MODELO' => 40];

    private const LIMITE_FALHA = 30;

    public function aplicar(ExtractionResult $r): void
    {
        foreach ($r->campos as $campo) {
            $campo->confianca = self::BASE[$campo->fonte->value];
        }
        foreach ($r->itens as $item) {
            foreach ($item as $campo) {
                $campo->confianca = self::BASE[$campo->fonte->value];
            }
        }

        $chave = $r->valor('chave_acesso');
        $chaveValida = $chave !== null && ValidacoesFiscais::chaveAcessoValida($chave);
        $dadosChave = $chaveValida ? ValidacoesFiscais::dadosDaChave($chave) : null;

        if ($chave !== null) {
            $this->resultado($r, 'chave_acesso', $chaveValida, 50, 'CHAVE_DV_INVALIDO', 'A chave de acesso tem dígito verificador inválido.');
        }

        $cnpj = $r->valor('emitente_cnpj');
        if ($cnpj !== null) {
            $valido = ValidacoesFiscais::cnpjValido($cnpj);
            $this->resultado($r, 'emitente_cnpj', $valido, 40, 'CNPJ_DV_INVALIDO', 'O CNPJ do emitente tem dígito verificador inválido.');
            if ($valido && $dadosChave !== null) {
                $bate = ValidacoesFiscais::normalizarCnpj($cnpj) === $dadosChave['cnpj'];
                $this->resultado($r, 'emitente_cnpj', $bate, 20, 'CNPJ_DIVERGE_CHAVE', 'O CNPJ do emitente não é o mesmo da chave de acesso.');
            }
        }

        $total = $r->valor('valor_total');
        $valoresItens = array_values(array_filter(array_map(fn (array $i): ?string => isset($i['valor_total']) ? $i['valor_total']->valor : null, $r->itens)));
        if ($total !== null && $valoresItens !== [] && count($valoresItens) === count($r->itens)) {
            $confere = ValidacoesFiscais::somaItensConfere($valoresItens, $total, $r->valor('valor_desconto'), $r->valor('valor_frete'));
            $this->resultado($r, 'valor_total', $confere, 40, 'SOMA_ITENS_DIVERGE', 'A soma dos itens (menos desconto, mais frete) não bate com o total.');
            foreach ($r->itens as $item) {
                foreach ($item as $campo) {
                    $campo->confianca = $confere ? min(100, $campo->confianca + 20) : min($campo->confianca, self::LIMITE_FALHA);
                }
            }
        }

        $data = $r->valor('data_emissao');
        if ($data !== null) {
            $ok = ValidacoesFiscais::dataNaoFutura($data)
                && ($dadosChave === null || str_starts_with($data, $dadosChave['ano_mes']));
            $this->resultado($r, 'data_emissao', $ok, 30, 'DATA_EMISSAO_SUSPEITA', 'A data de emissão está no futuro ou não bate com o mês da chave.');
        }
    }

    private function resultado(ExtractionResult $r, string $nome, bool $passou, int $bonus, string $codigo, string $detalhe): void
    {
        $campo = $r->campos[$nome];
        if ($passou) {
            $campo->confianca = min(100, $campo->confianca + $bonus);

            return;
        }
        $campo->confianca = min($campo->confianca, self::LIMITE_FALHA);
        $r->aviso($codigo, $detalhe);
    }

    /** Faixa da tela (Spec 07 RN-13): alta ≥ 90, média 60–89, baixa < 60. */
    public static function faixa(int $confianca): string
    {
        return match (true) {
            $confianca >= 90 => 'alta',
            $confianca >= 60 => 'media',
            default => 'baixa',
        };
    }

    public static function fonteBase(FonteCampo $fonte): int
    {
        return self::BASE[$fonte->value];
    }
}
