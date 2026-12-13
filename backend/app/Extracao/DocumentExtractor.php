<?php

declare(strict_types=1);

namespace App\Extracao;

use App\Models\Documento;

/**
 * O QUE É: contrato de uma estratégia de extração (Spec 06 RN-01).
 * POR QUE EXISTE: a cascata (OrquestradorExtracao) trata todas as estratégias do mesmo jeito.
 *   Uma estratégia nova (F4: LocalVisionExtractor) só implementa esta interface e entra na lista
 *   de config/finances.php.
 * REGRA: [Spec 05 RN-10] nenhum extrator executa, interpreta ou obedece texto do documento.
 */
interface DocumentExtractor
{
    public function nome(): string;

    public function supports(Documento $documento): bool;

    public function extract(Documento $documento): ExtractionResult;
}
