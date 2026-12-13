<?php

declare(strict_types=1);

namespace App\Privacidade;

/**
 * O QUE É: o contrato "recebe um texto, devolve o mesmo texto com CPF e CNPJ escondidos".
 * POR QUE EXISTE: [Spec 11 RN-01] quem precisa mascarar (MCP, logs, auditoria, mcp_lacunas)
 *   depende desta interface, não da implementação. Trocar o masker no futuro é trocar UMA linha
 *   no AppServiceProvider.
 * QUEM USA: as tools MCP (app/Mcp/Tools), MascararPiiProcessor (logs), RegistrarAuditoria,
 *   RegistrarLacunaMcp.
 * CONCEITOS:
 *   - [Invariante I9] nenhum CPF/CNPJ válido sai pelo MCP: toda saída passa por aqui.
 *   - [Laravel] Interface ligada no container: quem pede `PiiMasker` no construtor recebe a
 *     classe registrada em AppServiceProvider::register().
 * VEJA TAMBÉM: SensitiveDataMasker.php, docs/specs/11-privacidade-masker.md,
 *   docs/adr/0003-masker-php-vs-presidio.md.
 */
interface PiiMasker
{
    /** Devolve o texto com cada CPF válido trocado por "[CPF]" e cada CNPJ válido por "[CNPJ]". */
    public function mask(string $text): string;
}
