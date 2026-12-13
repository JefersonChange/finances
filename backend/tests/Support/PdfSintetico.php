<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * O QUE É: gera um PDF mínimo com CAMADA DE TEXTO a partir de linhas de texto.
 * POR QUE EXISTE: [Spec 06 seção 11] os testes do PdfTextLayerExtractor precisam de PDFs com
 *   texto digital, sem usar documentos reais e sem dependência nova. Um PDF é texto com uma
 *   tabela de posições (xref) no fim; aqui montamos esse texto à mão.
 * CONCEITOS:
 *   - Fonte Helvetica (uma das 14 fontes padrão do PDF: não precisa ser embutida).
 *   - Só ASCII: acentos exigiriam codificação de fonte; os rótulos dos testes não precisam deles.
 *   - Cada linha é desenhada 16 pontos abaixo da anterior, a partir do topo de uma página A4.
 */
final class PdfSintetico
{
    /** @param  list<string>  $linhas */
    public static function gerar(array $linhas): string
    {
        $conteudo = "BT\n/F1 11 Tf\n50 800 Td\n16 TL\n";
        foreach ($linhas as $linha) {
            $escapada = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $linha);
            $conteudo .= "({$escapada}) Tj T*\n";
        }
        $conteudo .= "ET\n";

        $objetos = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 5 0 R >> >> /Contents 4 0 R >>',
            '<< /Length '.strlen($conteudo)." >>\nstream\n{$conteudo}endstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];

        $pdf = "%PDF-1.4\n";
        $posicoes = [];
        foreach ($objetos as $i => $objeto) {
            $posicoes[] = strlen($pdf);
            $pdf .= ($i + 1)." 0 obj\n{$objeto}\nendobj\n";
        }

        $inicioXref = strlen($pdf);
        $pdf .= 'xref'."\n0 ".(count($objetos) + 1)."\n0000000000 65535 f \n";
        foreach ($posicoes as $posicao) {
            $pdf .= sprintf("%010d 00000 n \n", $posicao);
        }
        $pdf .= 'trailer'."\n<< /Size ".(count($objetos) + 1)." /Root 1 0 R >>\nstartxref\n{$inicioXref}\n%%EOF\n";

        return $pdf;
    }

    /** Linhas de uma DANFE fictícia (mesma nota do nfe-exemplo.xml, com chave impressa). */
    public static function danfeFicticia(string $chave = '35261131287465000107550010000045211123456789', bool $comTotal = true): string
    {
        $chaveImpressa = trim(chunk_split($chave, 4, ' '));
        $linhas = [
            'PAPELARIA EXEMPLO FICTICIA LTDA',
            'DANFE - Documento Auxiliar da Nota Fiscal Eletronica',
            'CNPJ: 31.287.465/0001-07',
            'CHAVE DE ACESSO',
            $chaveImpressa,
            'DATA DA EMISSAO: 10/11/2026',
            'Caderno universitario 200 folhas      4   15,00   60,00',
            'Caneta esferografica azul (caixa)     2   20,00   40,00',
            'DESCONTO: 5,00',
        ];
        if ($comTotal) {
            $linhas[] = 'VALOR TOTAL DA NOTA: 95,00';
        }

        return self::gerar($linhas);
    }
}
