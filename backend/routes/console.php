<?php

declare(strict_types=1);

/*
 * O QUE É: comandos agendados (o "cron" do Laravel).
 * POR QUE EXISTE: o container `scheduler` roda `php artisan schedule:work`, que lê este arquivo e
 *   dispara cada comando no horário.
 * CONCEITOS:
 *   - [Laravel] `withoutOverlapping()`: se a execução anterior ainda estiver rodando, a próxima
 *     não começa (usa um lock no cache/Redis).
 *   - O fuso vem de config('app.timezone') = America/Sao_Paulo: "06:00" é 6h de Brasília.
 * VEJA TAMBÉM: docker-compose.yml (serviço scheduler), docs/specs/09-recorrencias.md.
 */

use Illuminate\Support\Facades\Schedule;

// [Spec 09 RN-03] Gera os rascunhos mensais das recorrências. Idempotente (RN-05): rodar duas
// vezes no mesmo dia não duplica nada.
Schedule::command('recorrencias:gerar')->dailyAt('06:00')->withoutOverlapping();
