<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Resources\McpGrupoResource;
use App\Models\Grupo;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Gate;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/**
 * O QUE É: tool `listar_grupos`: as classificações opcionais do item (Educação, Moradia...),
 *   cada uma com a cor em hexadecimal.
 * POR QUE EXISTE: [Spec 16] [Spec 12] o modelo precisa ver os grupos. Criar, editar e excluir
 *   ficam na tela: [Invariante I2] não existe tool de excluir.
 * QUEM USA: FinancesServer.
 * VEJA TAMBÉM: app/Mcp/Resources/McpGrupoResource.php.
 */
#[Name('listar_grupos')]
#[Title('Listar grupos')]
#[Description('Lista os grupos que classificam itens. Cada grupo tem id, nome e cor em hexadecimal (#RRGGBB). O grupo é opcional: um item pode não ter grupo. Esta ferramenta só lê.')]
#[IsReadOnly]
final class ListarGrupos extends FerramentaMcp
{
    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'busca' => $schema->string()->description('Parte do nome, sem diferenciar maiúscula ou acento. Opcional.'),
        ];
    }

    protected function executar(Request $request, User $usuario): array
    {
        Gate::forUser($usuario)->authorize('viewAny', Grupo::class);

        $entrada = $this->validar($request, [
            'busca' => ['nullable', 'string', 'max:80'],
        ]);

        $grupos = Grupo::query()
            ->when($entrada->filled('busca'), function ($query) use ($entrada): void {
                $busca = $entrada->string('busca')->toString();
                $query->whereRaw(
                    'lower(f_unaccent(nome)) LIKE lower(f_unaccent(?))',
                    ['%'.addcslashes($busca, '\\%_').'%'],
                );
            })
            ->orderBy('nome')
            ->orderBy('id')
            ->get();

        return ['grupos' => McpGrupoResource::collection($grupos)->resolve()];
    }
}
