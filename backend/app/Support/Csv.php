<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\Response;

/**
 * O QUE É: gera um CSV que abre certo no Excel em português.
 * POR QUE EXISTE: [Spec 10 RN-17] UTF-8 com BOM (sem ele o Excel mostra "SalÃ¡rio"), separador
 *   `;` (no Brasil a vírgula é decimal), decimal com vírgula e datas dd/mm/aaaa.
 * QUEM USA: RelatorioController (todos os relatórios com `?formato=csv`).
 * CONCEITOS:
 *   - Os números vêm prontos das consultas (strings "1234.56"); aqui só troca o ponto pela
 *     vírgula. Nenhuma conta é feita (ADR 5).
 *   - Sem separador de milhar: "1234,56" o Excel lê como número; "1.234,56" às vezes vira texto.
 *   - Célula começando com = + - @ é prefixada com ' para o Excel não executar como fórmula
 *     (CSV injection). Números negativos ("-50,00") ficam como estão: são números, não fórmulas.
 */
final class Csv
{
    /**
     * @param  list<string>  $cabecalho
     * @param  list<list<string|int|null>>  $linhas
     */
    public static function resposta(string $nomeArquivo, array $cabecalho, array $linhas): Response
    {
        $saida = fopen('php://temp', 'r+');
        if ($saida === false) {
            throw new \RuntimeException('Não foi possível gerar o CSV.');
        }

        fwrite($saida, "\xEF\xBB\xBF");
        fputcsv($saida, $cabecalho, ';', '"', '');
        foreach ($linhas as $linha) {
            fputcsv($saida, array_map(self::celula(...), $linha), ';', '"', '');
        }
        rewind($saida);
        $conteudo = (string) stream_get_contents($saida);
        fclose($saida);

        return new Response($conteudo, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$nomeArquivo.'"',
        ]);
    }

    /** "1234.56" → "1234,56"; null → "" (ex.: ROI sem investimento). */
    public static function decimal(?string $valor): string
    {
        return $valor === null ? '' : str_replace('.', ',', $valor);
    }

    /** "2026-03" → "03/2026"; "2026-03-15" → "15/03/2026". */
    public static function data(string $valor): string
    {
        $partes = explode('-', $valor);

        return implode('/', array_reverse($partes));
    }

    private static function celula(string|int|null $valor): string
    {
        $texto = (string) $valor;

        if ($texto !== '' && in_array($texto[0], ['=', '+', '@'], true)) {
            return "'".$texto;
        }
        if ($texto !== '' && $texto[0] === '-' && preg_match('/^-\d+(,\d+)?$/', $texto) !== 1) {
            return "'".$texto;
        }

        return $texto;
    }
}
