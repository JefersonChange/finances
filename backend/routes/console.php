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
 * VEJA TAMBÉM: docker-compose.yml (serviço scheduler).
 */

// Nenhum comando agendado: recorrências saíram do produto.
