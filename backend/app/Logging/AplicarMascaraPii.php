<?php

declare(strict_types=1);

namespace App\Logging;

use Illuminate\Log\Logger;
use Monolog\Logger as Monolog;

/**
 * O QUE É: o "tap" que liga o MascararPiiProcessor a um canal de log.
 * POR QUE EXISTE: [Spec 11 RN-06(b)] o Laravel chama esta classe ao montar cada canal que a lista
 *   em `tap` (config/logging.php). Todos os canais a listam, então todo log passa pelo masker.
 * QUEM USA: config/logging.php.
 * CONCEITOS:
 *   - [Laravel] `tap`: classes com __invoke(Logger) que ajustam o Monolog de um canal depois de
 *     criado (aqui: adicionam um processor).
 * VEJA TAMBÉM: MascararPiiProcessor.php.
 */
final readonly class AplicarMascaraPii
{
    public function __construct(private MascararPiiProcessor $processor) {}

    public function __invoke(Logger $logger): void
    {
        $monolog = $logger->getLogger();

        if ($monolog instanceof Monolog) {
            $monolog->pushProcessor($this->processor);
        }
    }
}
