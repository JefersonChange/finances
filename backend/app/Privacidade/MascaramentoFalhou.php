<?php

declare(strict_types=1);

namespace App\Privacidade;

use RuntimeException;

/**
 * O QUE É: erro lançado quando o masker não consegue garantir que o texto saiu mascarado.
 * POR QUE EXISTE: [Spec 11, seção 9] na dúvida, NADA sai sem máscara. Quem captura decide:
 *   o MCP responde um erro genérico; o log troca a mensagem por "[falha ao mascarar]".
 * QUEM USA: SensitiveDataMasker (lança); FerramentaMcp e MascararPiiProcessor (capturam).
 * VEJA TAMBÉM: docs/specs/11-privacidade-masker.md.
 */
final class MascaramentoFalhou extends RuntimeException {}
