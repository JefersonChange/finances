<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Documento;
use App\Models\DocumentoPagina;
use App\Models\Lancamento;
use App\Models\TipoLancamento;
use App\Support\Dinheiro;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\URL;

/**
 * O QUE É: formato JSON de um documento na API (Spec 05 seção 7).
 * POR QUE EXISTE: [Q05.4] páginas, URL do arquivo e o resultado da extração só saem para quem pode
 *   ver o arquivo (admin e revisor); `consulta` recebe só o status.
 * CONCEITOS:
 *   - URL assinada temporária (5 min, Spec 05 RN-05): o link do arquivo carrega uma assinatura;
 *     alterado ou vencido, a rota responde 403. É RELATIVA (`/api/v1/...`) para funcionar atrás do
 *     proxy do Vite (mesma origem, o cookie de sessão vai junto).
 *   - `extracao` só vem no detalhe (`comDetalhe()`), nunca na lista: pode ser grande.
 *
 * @mixin Documento
 */
final class DocumentoResource extends JsonResource
{
    private bool $detalhe = false;

    public function comDetalhe(): self
    {
        $this->detalhe = true;

        return $this;
    }

    /** @return array<int|string, mixed> */
    public function toArray(Request $request): array
    {
        $podeVerArquivo = (bool) $request->user()?->can('verArquivo', $this->resource);

        return [
            'id' => $this->id,
            'formato' => $this->formato->value,
            'nome_original' => $this->nome_original,
            'status' => $this->status->value,
            'version' => $this->version,
            'paginas' => $this->paginas,
            'chave_acesso' => $this->chave_acesso,
            'erro' => $this->erro,
            'motivo_rejeicao' => $this->motivo_rejeicao,
            'revisando_por' => $this->revisando_por !== null && $this->revisando_desde?->greaterThan(now()->subMinutes(15))
                ? ['id' => $this->revisando_por, 'nome' => $this->revisor?->name, 'desde' => $this->revisando_desde->toIso8601String()]
                : null,
            'lancamento_id' => $this->lancamento_id,
            'lancamento' => $this->when(
                $this->relationLoaded('lancamento') && $this->lancamento instanceof Lancamento,
                function (): array {
                    $lancamento = $this->lancamento;
                    assert($lancamento instanceof Lancamento);
                    $tipo = $lancamento->relationLoaded('tipo') ? $lancamento->tipo : null;

                    return [
                        'id' => $lancamento->id,
                        'descricao' => $lancamento->descricao,
                        'valor' => Dinheiro::paraString($lancamento->valor),
                        'status' => $lancamento->status->value,
                        'tipo' => $tipo instanceof TipoLancamento
                            ? [
                                'id' => $tipo->id,
                                'nome' => $tipo->nome,
                                'direcao' => $tipo->direcao->value,
                            ]
                            : null,
                        'funcionario_id' => ($rateio = $lancamento->relationLoaded('rateios')
                            ? $lancamento->rateios->first()
                            : null) !== null
                            ? $rateio->funcionario_id
                            : null,
                    ];
                },
            ),
            'enviado_por' => ['id' => $this->enviado_por, 'nome' => $this->remetente->name],
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            $this->mergeWhen($this->detalhe && $podeVerArquivo, fn (): array => [
                'arquivo_url' => $this->urlArquivo(null),
                'paginas_imagens' => $this->paginasGeradas->map(fn (DocumentoPagina $p): array => [
                    'numero' => $p->numero,
                    'largura' => $p->largura,
                    'altura' => $p->altura,
                    'url' => $this->urlArquivo($p->numero),
                ])->values()->all(),
                'extracao' => $this->extracao,
            ]),
        ];
    }

    private function urlArquivo(?int $pagina): string
    {
        return URL::temporarySignedRoute(
            'documentos.arquivo',
            now()->addMinutes(5),
            ['documento' => $this->id, 'pagina' => $pagina ?? 0],
            absolute: false,
        );
    }
}
