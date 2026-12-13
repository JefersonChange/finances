<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * O QUE É: de onde veio o valor de um campo extraído (Spec 06 RN-03).
 * POR QUE EXISTE: a tela de revisão mostra a fonte ao lado de cada campo, e a confiança
 *   (Spec 07) depende dela: XML é o mais confiável, MODELO o menos.
 */
enum FonteCampo: string
{
    case Xml = 'XML';
    case PdfTexto = 'PDF_TEXTO';
    case Modelo = 'MODELO';
}
