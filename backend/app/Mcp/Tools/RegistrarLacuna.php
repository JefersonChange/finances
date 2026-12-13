<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Actions\Mcp\RegistrarLacunaMcp;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;

/**
 * O QUE É: tool `registrar_lacuna`: anota uma pergunta que o modelo não conseguiu responder com as
 *   outras tools.
 * POR QUE EXISTE: [Spec 12 RN-02, RN-09] em vez de inventar uma resposta, o modelo registra a
 *   lacuna. O admin vê a lista na tela de Configurações MCP e decide o que falta construir.
 * QUEM USA: FinancesServer.
 * CONCEITOS:
 *   - Qualquer papel pode registrar (não altera dados financeiros).
 *   - [Invariante I9] O texto é mascarado na Action antes de ir para o banco.
 * VEJA TAMBÉM: app/Actions/Mcp/RegistrarLacunaMcp.php.
 */
#[Name('registrar_lacuna')]
#[Title('Registrar lacuna')]
#[Description('Registra uma pergunta que você não conseguiu responder com as ferramentas disponíveis. Use em vez de estimar ou inventar números. Parâmetros: pergunta (até 2000 caracteres), contexto opcional (até 2000).')]
final class RegistrarLacuna extends FerramentaMcp
{
    public function __construct(private readonly RegistrarLacunaMcp $registrar) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'pergunta' => $schema->string()->min(1)->max(2000)->required()->description('A pergunta que ficou sem resposta.'),
            'contexto' => $schema->string()->max(2000)->description('O que você tentou e por que não deu certo.'),
        ];
    }

    protected function executar(Request $request, User $usuario): array
    {
        $entrada = $this->validar($request, [
            'pergunta' => ['required', 'string', 'max:2000'],
            'contexto' => ['nullable', 'string', 'max:2000'],
        ]);

        $this->registrar->executar(
            $entrada->string('pergunta')->toString(),
            $entrada->filled('contexto') ? $entrada->string('contexto')->toString() : null,
            $usuario,
        );

        return ['registrado' => true];
    }
}
