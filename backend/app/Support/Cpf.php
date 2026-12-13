<?php

declare(strict_types=1);

namespace App\Support;

/**
 * O QUE É: funções puras sobre CPF: normalizar, validar o dígito verificador, formatar, mascarar e
 *   gerar um CPF fictício.
 * POR QUE EXISTE: o CPF continua aparecendo em documentos (notas fiscais). Validar e mascarar do
 *   mesmo jeito em todo lugar evita que um CPF escape inteiro de um log ou do MCP (I9).
 * QUEM USA: testes e geradores de dados fictícios; o SensitiveDataMasker (Spec 11), que só mascara CPF com
 *   DV válido. Desde o ADR 12 o sistema não guarda CPF de ninguém.
 * CONCEITOS:
 *   - DV (dígito verificador): os 2 últimos dígitos são calculados a partir dos 9 primeiros.
 *     Um erro de digitação quase sempre quebra a conta.
 *   - [Decisão] ADR 12: antes o sistema guardava o CPF do funcionário (cifrado, com hash de busca).
 *     O cadastro de pessoas saiu; o hash e a chave CPF_HASH_KEY saíram junto.
 * VEJA TAMBÉM: docs/adr/0012-controle-financeiro-por-item.md, docs/specs/11-*.md (masker).
 */
final class Cpf
{
    /** Remove tudo que não é dígito: "123.456.789-09" → "12345678909". */
    public static function normalizar(string $cpf): string
    {
        return (string) preg_replace('/\D/', '', $cpf);
    }

    public static function valido(string $cpf): bool
    {
        $digitos = self::normalizar($cpf);

        if (strlen($digitos) !== 11) {
            return false;
        }

        // [Spec 02, seção 9] "111.111.111-11" passa na conta do DV, mas não é um CPF de verdade.
        if (preg_match('/^(\d)\1{10}$/', $digitos) === 1) {
            return false;
        }

        return substr($digitos, 9, 2) === self::calcularDigitos(substr($digitos, 0, 9));
    }

    /** Calcula os 2 dígitos verificadores a partir dos 9 primeiros dígitos. */
    public static function calcularDigitos(string $noveDigitos): string
    {
        $base = $noveDigitos;

        for ($rodada = 0; $rodada < 2; $rodada++) {
            $soma = 0;
            $peso = strlen($base) + 1; // 10 na primeira rodada, 11 na segunda

            foreach (str_split($base) as $digito) {
                $soma += (int) $digito * $peso--;
            }

            $resto = $soma % 11;
            $base .= $resto < 2 ? '0' : (string) (11 - $resto);
        }

        return substr($base, 9, 2);
    }

    /**
     * [Spec 01 Q01.2] Máscara para quem não é admin: "12345678909" → "***.456.789-**".
     * Os 3 primeiros e os 2 últimos dígitos ficam escondidos.
     */
    public static function mascarar(string $cpf): string
    {
        $d = self::normalizar($cpf);

        if (strlen($d) !== 11) {
            return '***.***.***-**';
        }

        return '***.'.substr($d, 3, 3).'.'.substr($d, 6, 3).'-**';
    }

    /** Formata para exibição: "12345678909" → "123.456.789-09". */
    public static function formatar(string $cpf): string
    {
        $d = self::normalizar($cpf);

        return strlen($d) === 11
            ? substr($d, 0, 3).'.'.substr($d, 3, 3).'.'.substr($d, 6, 3).'-'.substr($d, 9, 2)
            : $d;
    }

    /**
     * Gera um CPF FICTÍCIO com DV válido, para factories, seeders e testes.
     * [CLAUDE.md] Nunca use CPF real em fixtures. O prefixo aleatório não é de ninguém conhecido;
     * se coincidir com um CPF existente, é por acaso e o dado continua fictício.
     */
    public static function gerarFicticio(): string
    {
        do {
            $nove = '';
            for ($i = 0; $i < 9; $i++) {
                $nove .= (string) random_int(0, 9);
            }
        } while (preg_match('/^(\d)\1{8}$/', $nove) === 1);

        return $nove.self::calcularDigitos($nove);
    }
}
