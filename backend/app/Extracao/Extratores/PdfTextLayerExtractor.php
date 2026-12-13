<?php

declare(strict_types=1);

namespace App\Extracao\Extratores;

use App\Enums\FonteCampo;
use App\Enums\FormatoDocumento;
use App\Extracao\DocumentExtractor;
use App\Extracao\ErroExtracao;
use App\Extracao\ExtractionResult;
use App\Models\Documento;
use App\Support\Decimal;
use App\Support\ValidacoesFiscais;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use DOMDocument;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

/**
 * O QUE É: extrator da CAMADA DE TEXTO de PDFs (PDF gerado por sistema, como a DANFE baixada do
 *   emissor), sem modelo de IA.
 * POR QUE EXISTE: [Spec 06 RN-12 a RN-14] muitos PDFs já trazem o texto digital; ler com
 *   `pdftotext` é instantâneo e determinístico. Só quando isso não resolve a cascata chama o modelo.
 * QUEM USA: OrquestradorExtracao (segundo da cascata, ADR 4).
 * CONCEITOS:
 *   - `pdftotext -layout`: texto mantendo colunas; `-bbox-layout`: cada palavra com coordenadas,
 *     usadas para o `bbox` (destacar o valor no visualizador).
 *   - Expressões regulares documentadas abaixo, uma por campo. Testadas em tests/Unit/Extracao.
 *   - [Spec 06 RN-14] Com a chave de acesso impressa e DV válido, CNPJ, modelo, série e número
 *     saem da PRÓPRIA chave (leitura do documento, sem consulta externa).
 *   - [Spec 05 RN-10] O texto é dado: é procurado por padrões, nunca interpretado como comando.
 */
final class PdfTextLayerExtractor implements DocumentExtractor
{
    /** [Spec 06 RN-12] mínimo de caracteres não brancos por página para considerar "tem texto". */
    private const MINIMO_POR_PAGINA = 50;

    /** Rótulos do total, em ordem de preferência (o primeiro encontrado vence). */
    private const ROTULOS_TOTAL = [
        'VALOR A PAGAR',
        'VALOR TOTAL DA NOTA',
        'VALOR L[IÍ]QUIDO DA NOTA',
        'VALOR TOTAL',
        'TOTAL R\$',
    ];

    /** Valor no formato brasileiro: 1.234,56 ou 1234,56. */
    private const REGEX_VALOR = '(\d{1,3}(?:\.\d{3})+,\d{2}|\d+,\d{2})';

    /** 44 dígitos, impressos em grupos de 4 separados por espaço ou juntos. */
    private const REGEX_CHAVE = '/(?<!\d)((?:\d{4}[ .]?){10}\d{4})(?!\d)/';

    /** CNPJ numérico ou alfanumérico, com ou sem pontuação. */
    private const REGEX_CNPJ = '/(?<![0-9A-Z])([0-9A-Z]{2}\.?[0-9A-Z]{3}\.?[0-9A-Z]{3}\/?[0-9A-Z]{4}-?\d{2})(?![0-9A-Z])/';

    /** @var array<int, string> cache do texto por documento (supports e extract leem o mesmo). */
    private array $cacheTexto = [];

    public function nome(): string
    {
        return 'PdfTextLayerExtractor';
    }

    public function supports(Documento $documento): bool
    {
        if ($documento->formato !== FormatoDocumento::Pdf) {
            return false;
        }
        $texto = $this->texto($documento);
        $paginas = max(1, $documento->paginas ?? 1);

        return strlen((string) preg_replace('/\s+/', '', $texto)) >= self::MINIMO_POR_PAGINA * $paginas;
    }

    public function extract(Documento $documento): ExtractionResult
    {
        $texto = $this->texto($documento);
        $palavras = $this->palavrasComPosicao($documento);
        $fonte = FonteCampo::PdfTexto;
        $r = new ExtractionResult;
        $r->texto = $texto;

        // ---- Chave de acesso: a primeira com DV válido ----
        preg_match_all(self::REGEX_CHAVE, $texto, $m);
        $chavesValidas = array_values(array_unique(array_filter(
            array_map(fn (string $c): string => (string) preg_replace('/\D/', '', $c), $m[1]),
            ValidacoesFiscais::chaveAcessoValida(...),
        )));
        $chave = $chavesValidas[0] ?? null;
        if (count($chavesValidas) > 1) {
            $r->aviso('CHAVES_MULTIPLAS', 'Mais de uma chave de acesso no PDF; usada a primeira.');
        }
        $r->campo('chave_acesso', $chave, $fonte);

        // ---- Total: primeiro rótulo conhecido seguido de um valor ----
        foreach (self::ROTULOS_TOTAL as $rotulo) {
            if (preg_match('/'.$rotulo.'[^\d\n]{0,20}'.self::REGEX_VALOR.'/iu', $texto, $mt) === 1) {
                $r->campo('valor_total', Decimal::dinheiro($mt[1]), $fonte, $this->bbox($palavras, $mt[1]));
                break;
            }
        }
        foreach (['valor_desconto' => 'DESCONTO', 'valor_frete' => 'FRETE'] as $campo => $rotulo) {
            if (preg_match('/'.$rotulo.'[^\d\n]{0,20}'.self::REGEX_VALOR.'/iu', $texto, $mv) === 1) {
                $r->campo($campo, Decimal::dinheiro($mv[1]), $fonte, $this->bbox($palavras, $mv[1]));
            }
        }

        // ---- CNPJ do emitente: o primeiro com DV válido; senão, o de dentro da chave ----
        preg_match_all(self::REGEX_CNPJ, strtoupper($texto), $mc);
        $cnpj = null;
        foreach ($mc[1] as $candidato) {
            if (ValidacoesFiscais::cnpjValido($candidato)) {
                $cnpj = $candidato;
                break;
            }
        }
        $dadosChave = $chave !== null ? ValidacoesFiscais::dadosDaChave($chave) : null;
        $r->campo(
            'emitente_cnpj',
            $cnpj !== null ? ValidacoesFiscais::normalizarCnpj($cnpj) : $dadosChave['cnpj'] ?? null,
            $fonte,
            $cnpj !== null ? $this->bbox($palavras, $cnpj) : null,
        );

        // ---- Data de emissão: perto do rótulo "EMISSÃO"; senão, a primeira data do texto ----
        $data = null;
        if (preg_match('/EMISS[AÃ]O[^\d\n]{0,30}(\d{2})\/(\d{2})\/(\d{4})/iu', $texto, $md) === 1
            || preg_match('/(?<!\d)(\d{2})\/(\d{2})\/(\d{4})(?!\d)/', $texto, $md) === 1) {
            $data = checkdate((int) $md[2], (int) $md[1], (int) $md[3]) ? "{$md[3]}-{$md[2]}-{$md[1]}" : null;
            $r->campo('data_emissao', $data, $fonte, $data !== null ? $this->bbox($palavras, "{$md[1]}/{$md[2]}/{$md[3]}") : null);
        }

        // ---- Emitente: primeira linha não vazia (cabeçalho da DANFE) ----
        foreach (preg_split('/\R/', $texto) ?: [] as $linha) {
            if (trim($linha) !== '') {
                $r->campo('emitente_nome', mb_substr((string) preg_replace('/\s{2,}.*/', '', trim($linha)), 0, 150), $fonte);
                break;
            }
        }

        if ($dadosChave !== null) {
            $modelo = in_array($dadosChave['modelo'], ['55', '65'], true) ? $dadosChave['modelo'] : 'OUTRO';
            $r->campo('modelo', $modelo, $fonte);
            $r->campo('serie', $dadosChave['serie'], $fonte);
            $r->campo('numero', $dadosChave['numero'], $fonte);
        }

        return $r;
    }

    /** Texto da camada do PDF (`pdftotext -layout`). */
    public function texto(Documento $documento): string
    {
        return $this->cacheTexto[$documento->id] ??= $this->rodar(['pdftotext', '-layout', '-enc', 'UTF-8', $this->caminho($documento), '-']);
    }

    /**
     * Palavras com página e coordenadas, lidas do XHTML de `pdftotext -bbox-layout`.
     *
     * @return list<array{texto: string, pagina: int, x: string, y: string, w: string, h: string}>
     */
    private function palavrasComPosicao(Documento $documento): array
    {
        $html = $this->rodar(['pdftotext', '-bbox-layout', '-enc', 'UTF-8', $this->caminho($documento), '-']);
        $dom = new DOMDocument;
        $anterior = libxml_use_internal_errors(true);
        // Saída do nosso próprio pdftotext: sem DTD externo, sem rede.
        $dom->loadXML((string) preg_replace('/<!DOCTYPE[^>]*>/i', '', $html), LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($anterior);

        $palavras = [];
        $numeroPagina = 0;
        foreach ($dom->getElementsByTagName('page') as $pagina) {
            $numeroPagina++;
            $largura = $this->numero($pagina->getAttribute('width'), '1');
            $altura = $this->numero($pagina->getAttribute('height'), '1');
            foreach ($pagina->getElementsByTagName('word') as $palavra) {
                $x1 = $this->numero($palavra->getAttribute('xMin'));
                $y1 = $this->numero($palavra->getAttribute('yMin'));
                $palavras[] = [
                    'texto' => trim($palavra->textContent),
                    'pagina' => $numeroPagina,
                    'x' => $this->fracao($x1, $largura),
                    'y' => $this->fracao($y1, $altura),
                    'w' => $this->fracao($this->numero($palavra->getAttribute('xMax'))->minus($x1), $largura),
                    'h' => $this->fracao($this->numero($palavra->getAttribute('yMax'))->minus($y1), $altura),
                ];
            }
        }

        return $palavras;
    }

    /**
     * Retângulo (0 a 1) da primeira palavra igual ao valor encontrado; null se não achar.
     * As frações já vêm como texto decimal com 4 casas (BigDecimal, sem float: I5 vale para a
     * pasta inteira, e o teste de arquitetura não precisa abrir exceção para geometria).
     *
     * @param  list<array{texto: string, pagina: int, x: string, y: string, w: string, h: string}>  $palavras
     * @return array{pagina: int, x: string, y: string, w: string, h: string}|null
     */
    private function bbox(array $palavras, string $valor): ?array
    {
        foreach ($palavras as $p) {
            if ($p['texto'] === $valor || str_ends_with($p['texto'], $valor)) {
                return [
                    'pagina' => $p['pagina'],
                    'x' => $p['x'],
                    'y' => $p['y'],
                    'w' => $p['w'],
                    'h' => $p['h'],
                ];
            }
        }

        return null;
    }

    /** Atributo numérico do pdftotext ("56.123000") como BigDecimal; inválido → padrão. */
    private function numero(string $texto, string $padrao = '0'): BigDecimal
    {
        return is_numeric($texto) ? BigDecimal::of($texto) : BigDecimal::of($padrao);
    }

    /** parte ÷ todo com 4 casas, limitado a 0..1 (posição relativa na página). */
    private function fracao(BigDecimal $parte, BigDecimal $todo): string
    {
        if ($todo->isZero()) {
            return '0.0000';
        }
        $f = $parte->dividedBy($todo, 4, RoundingMode::HalfUp);
        if ($f->isNegative()) {
            return '0.0000';
        }

        return $f->isGreaterThan(1) ? '1.0000' : (string) $f;
    }

    private function caminho(Documento $documento): string
    {
        return Storage::disk('local')->path($documento->storage_path);
    }

    /** @param  list<string>  $comando */
    private function rodar(array $comando): string
    {
        $resultado = Process::timeout(60)->run($comando);
        if ($resultado->exitCode() === 127) {
            throw new ErroExtracao('DEPENDENCIA_AUSENTE', 'pdftotext não está instalado no container.');
        }
        if (! $resultado->successful()) {
            throw new ErroExtracao('ARQUIVO_ILEGIVEL', 'Não foi possível ler o PDF (corrompido ou protegido por senha).');
        }

        return $resultado->output();
    }
}
