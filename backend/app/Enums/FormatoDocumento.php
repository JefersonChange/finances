<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * O QUE É: o formato de um documento, detectado pelo CONTEÚDO do arquivo (Spec 05 RN-01).
 * POR QUE EXISTE: decide a normalização (imagem, PDF ou nada) e quais extratores podem rodar.
 */
enum FormatoDocumento: string
{
    case NfeXml = 'NFE_XML';
    case Pdf = 'PDF';
    case Imagem = 'IMAGEM';

    /** @return list<string> */
    public static function valores(): array
    {
        return array_column(self::cases(), 'value');
    }
}
