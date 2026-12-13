<?php

declare(strict_types=1);

namespace App\Extracao;

use RuntimeException;

/**
 * O QUE É: erro técnico de extração ou normalização, com um código curto.
 * POR QUE EXISTE: [Spec 05 RN-08] [Spec 06 RN-07] FALHA é só para erro técnico (arquivo ilegível,
 *   dependência ausente, formato não suportado, duplicata). O código e a mensagem vão para
 *   `documentos.erro`. A mensagem NUNCA contém conteúdo do documento.
 */
final class ErroExtracao extends RuntimeException
{
    public function __construct(public readonly string $codigo, string $mensagem)
    {
        parent::__construct($mensagem);
    }
}
