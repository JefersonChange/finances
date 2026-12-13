<?php

declare(strict_types=1);

namespace App\Providers;

use App\Enums\PapelUsuario;
use App\Extracao\CalculadoraConfianca;
use App\Extracao\DocumentExtractor;
use App\Extracao\OrquestradorExtracao;
use App\Models\Documento;
use App\Models\Item;
use App\Models\Lancamento;
use App\Models\McpLacuna;
use App\Models\TipoLancamento;
use App\Models\User;
use App\Privacidade\PiiMasker;
use App\Privacidade\SensitiveDataMasker;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * O QUE É: configuração da aplicação feita na inicialização.
 * POR QUE EXISTE: registra o "apelido" dos models na auditoria, as permissões que não são de um
 *   model (auditoria, lacunas do MCP), o limite de taxa do MCP e o PiiMasker (Spec 11).
 * CONCEITOS:
 *   - [Laravel] Morph map: em vez de gravar `App\Models\Lancamento` em `auditoria.subject_type`,
 *     grava `lancamento`. Renomear uma classe no futuro não quebra o histórico, e o filtro
 *     `?alvo_tipo=lancamento` da tela de Auditoria fica legível.
 *   - [Laravel] Gate: permissão que não pertence a um model específico (ver a auditoria).
 *     Permissões sobre models ficam nas Policies em app/Policies (descobertas pelo nome).
 * VEJA TAMBÉM: app/Policies/, docs/specs/01-autenticacao-e-papeis.md (matriz da seção 3).
 */
class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // [Spec 11 RN-01] Trocar o masker (ex.: por um com NER no futuro) é trocar esta linha.
        $this->app->singleton(PiiMasker::class, SensitiveDataMasker::class);

        // [Spec 06 RN-05] A cascata recebe as estratégias na ordem de config/finances.php.
        $this->app->bind(OrquestradorExtracao::class, function (Application $app): OrquestradorExtracao {
            /** @var list<class-string<DocumentExtractor>> $classes */
            $classes = config('finances.extratores', []);

            return new OrquestradorExtracao(
                array_map(function (string $classe) use ($app): DocumentExtractor {
                    /** @var DocumentExtractor $extrator */
                    $extrator = $app->make($classe);

                    return $extrator;
                }, $classes),
                $app->make(CalculadoraConfianca::class),
            );
        });
    }

    public function boot(): void
    {
        Relation::morphMap([
            'usuario' => User::class,
            'item' => Item::class,
            'tipo_lancamento' => TipoLancamento::class,
            'lancamento' => Lancamento::class,
            'documento' => Documento::class,
            'mcp_lacuna' => McpLacuna::class,
        ]);

        // [Spec 01, matriz] Só o admin vê a auditoria.
        Gate::define('ver-auditoria', fn (User $usuario): bool => $usuario->temPapel(PapelUsuario::Admin));

        // [Spec 12, seção 8] Só o admin vê as lacunas do MCP (as perguntas sem resposta).
        Gate::define('ver-lacunas-mcp', fn (User $usuario): bool => $usuario->temPapel(PapelUsuario::Admin));

        // [Spec 12 RN-11] [Laravel] Rate limiter nomeado: usado como `throttle:mcp` em routes/ai.php.
        // Há um token só, então o limite é por IP (na prática, a própria máquina).
        RateLimiter::for('mcp', fn (Request $request): Limit => Limit::perMinute(Config::integer('finances.mcp.chamadas_por_minuto', 60))
            ->by('mcp:'.$request->ip()));
    }
}
