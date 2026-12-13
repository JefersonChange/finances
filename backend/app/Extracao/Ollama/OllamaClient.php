<?php

declare(strict_types=1);

namespace App\Extracao\Ollama;

use App\Extracao\ErroExtracao;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * O QUE É: cliente HTTP mínimo do Ollama (servidor de modelos local).
 * POR QUE EXISTE: [Spec 07 RN-01, RN-02] um lugar só fala com o Ollama; o extrator não conhece
 *   URLs nem formatos de requisição. Nos testes, `Http::fake()` simula as respostas.
 * QUEM USA: LocalVisionExtractor, comando extracao:benchmark (indiretamente).
 * CONCEITOS:
 *   - `POST /api/chat` com `format` = JSON Schema: o Ollama restringe a saída do modelo ao schema
 *     (saída estruturada). Conferido na versão instalada (0.40) com o glm-ocr em 2026-12-13.
 *   - `stream: false`: uma resposta só, com o JSON inteiro em `message.content`.
 *   - Erros viram ErroExtracao com código (o documento vai para FALHA com esse código):
 *       sem conexão / modelo não baixado → MODELO_INDISPONIVEL; demorou demais → TIMEOUT.
 *   - [CLAUDE.md] Nada do conteúdo do documento vai para log ou para a mensagem de erro.
 * VEJA TAMBÉM: config/extracao.php, docs/adr/0002-modelo-local-cpu.md.
 */
final class OllamaClient
{
    /**
     * @param  list<string>  $imagensBase64
     * @param  array<string, mixed>  $schema
     * @return string conteúdo devolvido pelo modelo (deveria ser JSON; quem chama valida)
     */
    public function chat(string $prompt, array $imagensBase64, array $schema, ?string $modelo = null): string
    {
        $url = config()->string('extracao.ollama.url');
        $modeloPadrao = config()->string('extracao.ollama.modelo');
        $mensagem = ['role' => 'user', 'content' => $prompt];
        if ($imagensBase64 !== []) {
            $mensagem['images'] = $imagensBase64;
        }

        try {
            $resposta = Http::baseUrl($url)
                ->timeout(config()->integer('extracao.ollama.timeout'))
                ->acceptJson()
                ->post('/api/chat', [
                    'model' => $modelo ?? $modeloPadrao,
                    'messages' => [$mensagem],
                    'format' => $schema,
                    'stream' => false,
                    'keep_alive' => config()->string('extracao.ollama.keep_alive'),
                    'options' => [
                        'temperature' => 0,
                        'num_thread' => config()->integer('extracao.ollama.num_thread'),
                    ],
                ]);
        } catch (ConnectionException $e) {
            $tempoEsgotado = str_contains(strtolower($e->getMessage()), 'timed out');
            throw new ErroExtracao(
                $tempoEsgotado ? 'TIMEOUT' : 'MODELO_INDISPONIVEL',
                $tempoEsgotado ? 'O modelo local demorou demais para responder.' : 'O modelo local (Ollama) não está acessível.',
            );
        }

        if ($resposta->status() === 404) {
            throw new ErroExtracao('MODELO_INDISPONIVEL', 'O modelo configurado não está baixado no Ollama (rode `make modelo`).');
        }
        if (! $resposta->successful()) {
            throw new ErroExtracao('MODELO_INDISPONIVEL', "O Ollama respondeu com erro HTTP {$resposta->status()}.");
        }

        $conteudo = $resposta->json('message.content');

        return is_string($conteudo) ? $conteudo : '';
    }
}
