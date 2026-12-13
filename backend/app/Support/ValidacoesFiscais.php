<?php

declare(strict_types=1);

namespace App\Support;

use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * O QUE É: validações de documentos fiscais: dígito verificador (DV) da chave de acesso e do
 *   CNPJ (numérico e alfanumérico), soma dos itens e data de emissão.
 * POR QUE EXISTE: [Spec 06 RN-15 a RN-18] os extratores conferem o que leram; cada validação que
 *   passa aumenta a confiança do campo e cada uma que falha vira aviso (Spec 07 RN-10/RN-11).
 *   Também será usada pelo PiiMasker (Spec 11) para reconhecer CNPJ de verdade num texto.
 * QUEM USA: App\Extracao\*, App\Extracao\CalculadoraConfianca.
 * CONCEITOS:
 *   - Módulo 11: soma ponderada dos dígitos; o resto da divisão por 11 dá o DV.
 *   - CNPJ alfanumérico (a partir de 2026): as 12 primeiras posições podem ser letras A–Z; cada
 *     caractere vale ord(c) − 48 (então '0' = 0, ..., '9' = 9, 'A' = 17, 'B' = 18...). Os 2 DVs
 *     continuam numéricos.
 *   - Dinheiro comparado em centavos exatos (BigDecimal), nunca float (Invariante I5).
 * VEJA TAMBÉM: tests/Unit/ValidacoesFiscaisTest.php.
 */
final class ValidacoesFiscais
{
    /** [Spec 06 RN-15] 44 dígitos; DV = módulo 11 das 43 primeiras, pesos 2..9 da direita. */
    public static function chaveAcessoValida(?string $chave): bool
    {
        if ($chave === null || preg_match('/^\d{44}$/', $chave) !== 1) {
            return false;
        }

        $soma = 0;
        $peso = 2;
        for ($i = 42; $i >= 0; $i--) {
            $soma += ((int) $chave[$i]) * $peso;
            $peso = $peso === 9 ? 2 : $peso + 1;
        }
        $resto = $soma % 11;
        $dv = $resto < 2 ? 0 : 11 - $resto;

        return $dv === (int) $chave[43];
    }

    /** Tira pontuação e passa para maiúsculas: "12.ABC.345/01DE-35" → "12ABC34501DE35". */
    public static function normalizarCnpj(string $cnpj): string
    {
        return strtoupper((string) preg_replace('/[^0-9A-Za-z]/', '', $cnpj));
    }

    /** [Spec 06 RN-16] CNPJ numérico ou alfanumérico com os 2 DVs conferidos. */
    public static function cnpjValido(?string $cnpj): bool
    {
        if ($cnpj === null) {
            return false;
        }
        $c = self::normalizarCnpj($cnpj);
        if (preg_match('/^[0-9A-Z]{12}\d{2}$/', $c) !== 1 || count(array_unique(str_split($c))) === 1) {
            return false;
        }

        return substr($c, 12, 2) === self::digitosCnpj(substr($c, 0, 12));
    }

    /** Calcula os 2 DVs para as 12 primeiras posições (usado também para gerar CNPJ fictício). */
    public static function digitosCnpj(string $base12): string
    {
        $valores = array_map(fn (string $ch): int => ord($ch) - 48, str_split($base12));
        foreach ([[5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2], [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]] as $pesos) {
            $soma = 0;
            foreach ($pesos as $i => $peso) {
                $soma += $valores[$i] * $peso;
            }
            $resto = $soma % 11;
            $valores[] = $resto < 2 ? 0 : 11 - $resto;
        }

        return $valores[12].$valores[13];
    }

    /** CNPJ fictício numérico com DV válido, para fixtures e seed (CLAUDE.md: nunca dado real). */
    public static function gerarCnpjFicticio(): string
    {
        $base = '';
        for ($i = 0; $i < 8; $i++) {
            $base .= (string) random_int(0, 9);
        }
        $base .= '0001';

        return $base.self::digitosCnpj($base);
    }

    /**
     * [Spec 06 RN-17] Σ itens − desconto + frete = total, com tolerância de R$ 0,01.
     *
     * @param  list<string>  $valoresItens  decimais "123.45"
     */
    public static function somaItensConfere(array $valoresItens, string $total, ?string $desconto, ?string $frete): bool
    {
        $soma = BigDecimal::zero();
        foreach ($valoresItens as $valor) {
            $soma = $soma->plus(BigDecimal::of($valor));
        }
        $esperado = $soma->minus(BigDecimal::of($desconto ?? '0'))->plus(BigDecimal::of($frete ?? '0'));
        $diferenca = $esperado->minus(BigDecimal::of($total))->abs();

        return $diferenca->isLessThanOrEqualTo(BigDecimal::of('0.01'));
    }

    /** [Spec 06 RN-18] Data "AAAA-MM-DD" não pode estar no futuro (fuso de São Paulo). */
    public static function dataNaoFutura(string $data): bool
    {
        return $data <= CarbonImmutable::now('America/Sao_Paulo')->toDateString();
    }

    /**
     * [Spec 06 RN-14] Dados que estão DENTRO da chave de acesso (leitura do próprio documento,
     * sem consulta externa): AAMM de emissão, CNPJ do emitente, modelo, série e número.
     *
     * @return array{ano_mes: string, cnpj: string, modelo: string, serie: string, numero: string}
     */
    public static function dadosDaChave(string $chave): array
    {
        return [
            'ano_mes' => '20'.substr($chave, 2, 2).'-'.substr($chave, 4, 2),
            'cnpj' => substr($chave, 6, 14),
            'modelo' => substr($chave, 20, 2),
            'serie' => ltrim(substr($chave, 22, 3), '0') ?: '0',
            'numero' => ltrim(substr($chave, 25, 9), '0') ?: '0',
        ];
    }

    /**
     * Gera uma chave de acesso fictícia com DV válido (fixtures e testes).
     * Formato: cUF(2) AAMM(4) CNPJ(14) mod(2) serie(3) nNF(9) tpEmis(1) cNF(8) DV(1).
     */
    public static function gerarChaveFicticia(string $cnpj, string $anoMes = '2611', string $modelo = '55', int $numero = 1): string
    {
        $base = '35'.$anoMes.$cnpj.$modelo.'001'.str_pad((string) $numero, 9, '0', STR_PAD_LEFT).'1'.'12345678';
        $soma = 0;
        $peso = 2;
        for ($i = 42; $i >= 0; $i--) {
            $soma += ((int) $base[$i]) * $peso;
            $peso = $peso === 9 ? 2 : $peso + 1;
        }
        $resto = $soma % 11;

        return $base.($resto < 2 ? 0 : 11 - $resto);
    }
}
