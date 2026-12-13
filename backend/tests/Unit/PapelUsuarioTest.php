<?php

declare(strict_types=1);

/*
 * PROVA: [Spec 01 RN-04] existem exatamente os três papéis da matriz de permissões.
 */

use App\Enums\PapelUsuario;

it('RN-04: os papéis são exatamente admin, revisor e consulta', function (): void {
    expect(PapelUsuario::valores())->toBe(['admin', 'revisor', 'consulta']);
});
