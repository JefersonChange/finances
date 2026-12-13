<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Support\Cpf;
use App\Support\ValidacoesFiscais;

/**
 * O QUE É: gera CPFs e CNPJs FICTÍCIOS para os testes de privacidade (masker e MCP).
 * POR QUE EXISTE: [CLAUDE.md] nunca usar documento real em teste. Aqui tudo é sorteado e o DV é
 *   calculado; as versões "com DV errado" servem para provar que o masker não apaga números que só
 *   parecem documentos (Spec 11 RN-03).
 * QUEM USA: tests/Unit/SensitiveDataMaskerTest.php, tests/Feature/Mcp/*, tests/Feature/Privacidade/*.
 * VEJA TAMBÉM: app/Support/Cpf.php, app/Support/ValidacoesFiscais.php.
 */
final class DocumentosFicticios
{
    /** "123.456.789-09" a partir de um CPF fictício de 11 dígitos. */
    public static function cpfFormatado(): string
    {
        return Cpf::formatar(Cpf::gerarFicticio());
    }

    /** Mesmo CPF com o último dígito trocado: DV inválido. */
    public static function comDvErrado(string $documento): string
    {
        $ultimo = (int) substr($documento, -1);

        return substr($documento, 0, -1).(string) (($ultimo + 1) % 10);
    }

    /** CNPJ numérico fictício no formato "12.345.678/0001-95". */
    public static function cnpjFormatado(?string $cnpj = null): string
    {
        $c = $cnpj ?? ValidacoesFiscais::gerarCnpjFicticio();

        return substr($c, 0, 2).'.'.substr($c, 2, 3).'.'.substr($c, 5, 3).'/'.substr($c, 8, 4).'-'.substr($c, 12, 2);
    }

    /** CNPJ alfanumérico fictício (novo formato da Receita): 12 posições [0-9A-Z] + 2 dígitos de DV. */
    public static function cnpjAlfanumerico(): string
    {
        $alfabeto = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';
        do {
            $base = '';
            for ($i = 0; $i < 12; $i++) {
                $base .= $alfabeto[random_int(0, 35)];
            }
        } while (ctype_digit($base)); // garante ao menos uma letra

        return $base.ValidacoesFiscais::digitosCnpj($base);
    }
}
