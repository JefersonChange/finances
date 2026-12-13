<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Recorrencias\GerarRascunhosRecorrentes;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * O QUE É: `php artisan recorrencias:gerar {--data=AAAA-MM-DD}`: gera os rascunhos mensais das
 *   recorrências.
 * POR QUE EXISTE: [Spec 09 RN-03, seção 7] o agendador chama todo dia às 06:00
 *   (routes/console.php). `--data` simula "hoje", para testes e para recuperar meses perdidos à mão.
 * QUEM USA: o agendador do Laravel (`schedule:work` no container `scheduler`), testes, você.
 * CONCEITOS:
 *   - [Laravel] comando fino: lê a opção, chama a Action, imprime o resultado.
 *   - [Invariante I1] nada aqui aprova: só rascunhos.
 * VEJA TAMBÉM: app/Actions/Recorrencias/GerarRascunhosRecorrentes.php.
 */
final class GerarRecorrencias extends Command
{
    protected $signature = 'recorrencias:gerar {--data= : Simula o dia de hoje (AAAA-MM-DD)}';

    protected $description = 'Gera os rascunhos mensais das recorrências ativas (Spec 09)';

    public function handle(GerarRascunhosRecorrentes $gerar): int
    {
        $opcao = $this->option('data');
        $hoje = CarbonImmutable::now();

        if (is_string($opcao) && $opcao !== '') {
            $data = CarbonImmutable::createFromFormat('!Y-m-d', $opcao);
            if ($data === null || $data->format('Y-m-d') !== $opcao) {
                $this->error('Use --data=AAAA-MM-DD, por exemplo --data=2026-03-05.');

                return self::FAILURE;
            }
            $hoje = $data;
        }

        $resultado = $gerar->executar($hoje);

        $this->info(sprintf(
            'Gerados: %d · pulados (já existiam): %d · meses fechados pulados: %d',
            $resultado['gerados'],
            $resultado['pulados'],
            $resultado['meses_fechados'],
        ));

        return self::SUCCESS;
    }
}
