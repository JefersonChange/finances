<?php

declare(strict_types=1);

namespace App\Privacidade;

use App\Support\Cpf;
use App\Support\ValidacoesFiscais;

/**
 * O QUE É: a implementação do PiiMasker: acha candidatos a CPF e CNPJ por regex e troca só os que
 *   têm dígito verificador (DV) válido.
 * POR QUE EXISTE: [Spec 11] impedir que CPF/CNPJ saiam pelo MCP, pelos logs ou pela auditoria, sem
 *   apagar por engano valores, códigos de barras e números de pedido que só PARECEM documentos.
 * QUEM USA: qualquer classe que peça PiiMasker (ligação no AppServiceProvider).
 * CONCEITOS:
 *   - [Spec 11 RN-02] Candidatos:
 *       CPF  = 11 dígitos, com ou sem "." e "-"           ex.: 123.456.789-09 ou 12345678909
 *       CNPJ = 12 posições [0-9A-Z] + 2 dígitos de DV, com ou sem "." "/" "-" (numérico ou o novo
 *              alfanumérico; minúsculas também contam, RN-05).
 *   - Fronteira: o candidato não pode estar colado em outro dígito (ou letra, no CNPJ). Assim um
 *     pedaço de um número maior (ex.: a chave de acesso de 44 dígitos) não é confundido com CPF.
 *     A fronteira NÃO depende de espaço: CPF dentro de URL ou de JSON também é achado.
 *   - [Spec 11 RN-03] Só mascara se o DV conferir. "pedido 12345678901" fica como está.
 *     Falso positivo aceito: um telefone de 11 dígitos que por acaso tenha DV válido vira [CPF]
 *     (é raro, e o erro é para o lado seguro).
 *   - CNPJ é trocado ANTES do CPF: depois da troca não sobram dígitos para o CPF achar por engano.
 *   - [Spec 11 RN-09] Desempenho: as regex são constantes (o PCRE compila uma vez e guarda em
 *     cache) e o texto é percorrido uma vez por tipo. Meta: 100 KB em menos de 50 ms.
 *   - [Decisão] Nomes de pessoas em texto livre NÃO são detectados (Spec 11 RN-07, ADR 3): isso
 *     exigiria um modelo de NER (o Presidio), pesado e impreciso em português. O risco fica menor
 *     porque o MCP só devolve campos escolhidos (Mcp*Resource) e o sistema não cadastra pessoas.
 * VEJA TAMBÉM: app/Support/Cpf.php e app/Support/ValidacoesFiscais.php (as contas do DV),
 *   tests/Unit/SensitiveDataMaskerTest.php.
 */
final class SensitiveDataMasker implements PiiMasker
{
    /**
     * 2+3+3+4 posições alfanuméricas e 2 dígitos, com a pontuação opcional do formato
     * "12.ABC.345/01DE-35". Flag `i`: minúsculas também são candidatas (RN-05).
     */
    private const string REGEX_CNPJ = '/(?<![0-9A-Za-z])[0-9A-Z]{2}\.?[0-9A-Z]{3}\.?[0-9A-Z]{3}\/?[0-9A-Z]{4}-?\d{2}(?![0-9A-Za-z])/i';

    /** 3+3+3+2 dígitos com a pontuação opcional de "123.456.789-09". */
    private const string REGEX_CPF = '/(?<!\d)\d{3}\.?\d{3}\.?\d{3}-?\d{2}(?!\d)/';

    public function mask(string $text): string
    {
        // Atalho: sem nenhum dígito não há CPF nem CNPJ (todo CNPJ termina com 2 dígitos).
        if (strpbrk($text, '0123456789') === false) {
            return $text;
        }

        $semCnpj = preg_replace_callback(
            self::REGEX_CNPJ,
            fn (array $m): string => ValidacoesFiscais::cnpjValido($m[0]) ? '[CNPJ]' : $m[0],
            $text,
        );

        $semCpf = preg_replace_callback(
            self::REGEX_CPF,
            fn (array $m): string => Cpf::valido($m[0]) ? '[CPF]' : $m[0],
            $semCnpj ?? throw new MascaramentoFalhou('Regex de CNPJ falhou: '.preg_last_error_msg()),
        );

        // [Spec 11, seção 9] Se o PCRE falhar (ex.: texto com UTF-8 inválido), quem chamou decide o
        // que fazer; nunca devolvemos o texto original como se estivesse mascarado.
        return $semCpf ?? throw new MascaramentoFalhou('Regex de CPF falhou: '.preg_last_error_msg());
    }
}
