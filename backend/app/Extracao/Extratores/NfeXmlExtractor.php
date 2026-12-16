<?php

declare(strict_types=1);

namespace App\Extracao\Extratores;

use App\Enums\FonteCampo;
use App\Enums\FormatoDocumento;
use App\Extracao\CampoExtraido;
use App\Extracao\DocumentExtractor;
use App\Extracao\ErroExtracao;
use App\Extracao\ExtractionResult;
use App\Models\Documento;
use App\Support\Decimal;
use Carbon\CarbonImmutable;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\Storage;

/**
 * O QUE É: extrator de XML de NF-e/NFC-e (modelo 55 e 65), a estratégia mais confiável.
 * POR QUE EXISTE: [Spec 06 RN-09 a RN-11] o XML é o próprio documento fiscal em formato
 *   estruturado: nada de adivinhar, só ler os campos pelo caminho (XPath).
 * QUEM USA: OrquestradorExtracao (primeiro da cascata, ADR 4).
 * CONCEITOS:
 *   - [Segurança] XXE (XML External Entity): um XML malicioso pode declarar uma "entidade" que
 *     aponta para um arquivo do servidor (/etc/passwd) ou uma URL. Defesas: recusamos qualquer
 *     <!DOCTYPE> (sem DOCTYPE não há entidade), carregamos com LIBXML_NONET (sem rede) e sem
 *     LIBXML_NOENT (entidades nunca são substituídas). Limite de 5 MB.
 *   - Namespace: os elementos da NF-e estão em http://www.portalfiscal.inf.br/nfe; o XPath usa o
 *     prefixo "n" registrado para esse namespace.
 *   - Fonte XML, sem bbox (não há imagem de onde o valor veio).
 * VEJA TAMBÉM: tests/fixtures/documentos/nfe-exemplo.xml, tests/Unit/Extracao/NfeXmlExtractorTest.php.
 */
final class NfeXmlExtractor implements DocumentExtractor
{
    public const NAMESPACE_NFE = 'http://www.portalfiscal.inf.br/nfe';

    private const TAMANHO_MAXIMO = 5 * 1024 * 1024;

    public function nome(): string
    {
        return 'NfeXmlExtractor';
    }

    public function supports(Documento $documento): bool
    {
        if ($documento->formato !== FormatoDocumento::NfeXml) {
            return false;
        }

        try {
            $raiz = $this->carregar($documento)->documentElement;
        } catch (ErroExtracao) {
            // XML ilegível, grande demais ou com DOCTYPE: "suportamos" para o extract() falhar com
            // ARQUIVO_ILEGIVEL (motivo mais claro na fila do que FORMATO_NAO_SUPORTADO).
            return true;
        }

        // [Spec 06 RN-11] NFS-e e outros XMLs não são NF-e: outra estratégia (ou FALHA) cuida.
        return $raiz !== null
            && $raiz->namespaceURI === self::NAMESPACE_NFE
            && in_array($raiz->localName, ['nfeProc', 'NFe'], true);
    }

    public function extract(Documento $documento): ExtractionResult
    {
        $xpath = new DOMXPath($this->carregar($documento));
        $xpath->registerNamespace('n', self::NAMESPACE_NFE);
        $ler = fn (string $caminho): ?string => $this->texto($xpath, $caminho);

        $r = new ExtractionResult;
        $fonte = FonteCampo::Xml;

        $id = $ler('//n:infNFe/@Id');
        $r->campo('chave_acesso', $id !== null ? (string) preg_replace('/\D/', '', $id) : null, $fonte);
        $r->campo('emitente_cnpj', $ler('//n:emit/n:CNPJ'), $fonte);
        $r->campo('emitente_nome', $ler('//n:emit/n:xNome'), $fonte);
        $r->campo('data_emissao', $this->data($ler('//n:ide/n:dhEmi') ?? $ler('//n:ide/n:dEmi')), $fonte);
        $r->campo('modelo', $ler('//n:ide/n:mod'), $fonte);
        $r->campo('serie', $ler('//n:ide/n:serie'), $fonte);
        $r->campo('numero', $ler('//n:ide/n:nNF'), $fonte);
        $r->campo('valor_total', Decimal::dinheiro($ler('//n:total/n:ICMSTot/n:vNF')), $fonte);
        $r->campo('valor_desconto', Decimal::dinheiro($ler('//n:total/n:ICMSTot/n:vDesc')), $fonte);
        $r->campo('valor_frete', Decimal::dinheiro($ler('//n:total/n:ICMSTot/n:vFrete')), $fonte);

        $produtos = $xpath->query('//n:det/n:prod');
        foreach ($produtos === false ? [] : $produtos as $prod) {
            if (! $prod instanceof \DOMElement) {
                continue;
            }
            $item = [];
            foreach ([
                'descricao' => ['xProd', null],
                'quantidade' => ['qCom', 'quantidade'],
                'valor_unitario' => ['vUnCom', 'quantidade'],
                'valor_total' => ['vProd', 'dinheiro'],
            ] as $campo => [$tag, $normalizar]) {
                $bruto = $this->texto($xpath, "n:{$tag}", $prod);
                $valor = match ($normalizar) {
                    'dinheiro' => Decimal::dinheiro($bruto),
                    'quantidade' => Decimal::quantidade($bruto),
                    default => $bruto,
                };
                $item[$campo] = new CampoExtraido($valor, $fonte);
            }
            $r->itens[] = $item;
        }

        // [Spec 06 seção 9] Nota de homologação (teste da SEFAZ) não bloqueia, mas avisa.
        if ($ler('//n:ide/n:tpAmb') === '2') {
            $r->aviso('NFE_HOMOLOGACAO', 'Nota emitida em ambiente de homologação (teste).');
        }

        $r->texto = $this->textoLegivel($r);

        return $r;
    }

    private function carregar(Documento $documento): DOMDocument
    {
        $conteudo = Storage::disk('local')->get($documento->storage_path);
        if ($conteudo === null || strlen($conteudo) > self::TAMANHO_MAXIMO) {
            throw new ErroExtracao('ARQUIVO_ILEGIVEL', 'XML ausente ou maior que 5 MB.');
        }
        if (stripos($conteudo, '<!DOCTYPE') !== false) {
            throw new ErroExtracao('ARQUIVO_ILEGIVEL', 'XML com DOCTYPE recusado (proteção contra XXE).');
        }

        $dom = new DOMDocument;
        $anterior = libxml_use_internal_errors(true);
        $ok = $dom->loadXML($conteudo, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($anterior);

        if (! $ok) {
            throw new ErroExtracao('ARQUIVO_ILEGIVEL', 'XML malformado.');
        }

        return $dom;
    }

    private function texto(DOMXPath $xpath, string $caminho, ?\DOMNode $contexto = null): ?string
    {
        $nos = $xpath->query($caminho, $contexto);
        $no = $nos === false ? null : $nos->item(0);
        $valor = $no instanceof \DOMNode ? trim((string) $no->textContent) : null;

        return $valor === '' ? null : $valor;
    }

    /** "2026-11-10T10:00:00-03:00" → "2026-11-10" no fuso de São Paulo. */
    private function data(?string $bruto): ?string
    {
        if ($bruto === null) {
            return null;
        }
        try {
            return CarbonImmutable::parse($bruto)->setTimezone('America/Sao_Paulo')->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    /** Texto para documentos.texto_extraido (Spec 06 RN-08): emitente e descrições dos itens, sem o XML cru. */
    private function textoLegivel(ExtractionResult $r): string
    {
        $linhas = [($r->valor('emitente_nome') ?? '')];
        foreach ($r->itens as $item) {
            $linhas[] = $item['descricao']->valor ?? '';
        }

        return trim(implode("\n", $linhas));
    }
}
