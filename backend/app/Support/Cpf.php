<?php

declare(strict_types=1);

namespace App\Support;

use RuntimeException;

/**
 * O QUE É: funções puras sobre CPF: normalizar, validar o dígito verificador, mascarar e gerar
 *   o hash de busca.
 * POR QUE EXISTE: [Spec 02 RN-02, RN-03] o CPF é normalizado, validado, cifrado e transformado em
 *   hash sempre do mesmo jeito. Ter isso num lugar só evita que "123.456.789-09" e "12345678909"
 *   virem dois funcionários.
 * QUEM USA: App\Rules\CpfValido, Actions de funcionário, FuncionarioResource, factories.
 * CONCEITOS:
 *   - DV (dígito verificador): os 2 últimos dígitos são calculados a partir dos 9 primeiros.
 *     Um erro de digitação quase sempre quebra a conta.
 *   - HMAC-SHA256: hash COM CHAVE. [Decisão] Um SHA-256 puro seria quebrado por força bruta em
 *     minutos (só existem ~10⁹ CPFs); sem a chave, o HMAC não pode ser recalculado.
 * VEJA TAMBÉM: config/finances.php, docs/specs/02-funcionarios.md.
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

    /** [Spec 02 RN-03] HMAC-SHA256 do CPF normalizado, com a chave dedicada (64 caracteres hex). */
    public static function hash(string $cpf): string
    {
        $chave = config('finances.cpf_hash_key');

        // Sem chave, o hash viraria um SHA-256 quebrável. Melhor falhar alto do que gravar errado.
        if (! is_string($chave) || $chave === '') {
            throw new RuntimeException('CPF_HASH_KEY não configurada no .env (rode `make setup`).');
        }

        return hash_hmac('sha256', self::normalizar($cpf), $chave);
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
