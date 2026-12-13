<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Actions\Usuarios\CriarUsuario;
use App\Enums\PapelUsuario;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * O QUE É: dados iniciais do ambiente de DESENVOLVIMENTO.
 * POR QUE EXISTE: [Spec 14 RN-03] o `make setup` precisa deixar um sistema em que dá para logar.
 *   Cria um usuário de cada papel, para testar a matriz de permissões à mão e no E2E.
 * QUEM USA: `php artisan db:seed` (chamado pelo `make setup`) e os testes E2E (Playwright).
 * CONCEITOS:
 *   - [Laravel] Seeder: classe que popula o banco. Roda quantas vezes quiser (é idempotente aqui).
 * VEJA TAMBÉM: Makefile (alvo setup). A partir da F1 também cria funcionários e tipos FICTÍCIOS.
 */
final class DatabaseSeeder extends Seeder
{
    /** Senha só de desenvolvimento, impressa no terminal pelo setup. Nunca existe fora de APP_ENV=local/testing. */
    public const SENHA_DEV = 'senha-dev-123';

    public function run(CriarUsuario $criarUsuario): void
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->warn('Seeder de desenvolvimento ignorado: APP_ENV não é local. Use usuarios:criar-admin.');

            return;
        }

        $usuarios = [
            ['Admin Dev', 'admin@finances.local', PapelUsuario::Admin],
            ['Revisor Dev', 'revisor@finances.local', PapelUsuario::Revisor],
            ['Consulta Dev', 'consulta@finances.local', PapelUsuario::Consulta],
        ];

        foreach ($usuarios as [$nome, $email, $papel]) {
            if (User::where('email', $email)->exists()) {
                continue;
            }
            $criarUsuario->executar($nome, $email, self::SENHA_DEV, $papel);
        }

        $this->command?->info('Usuários de desenvolvimento (senha: '.self::SENHA_DEV.'):');
        foreach ($usuarios as [, $email, $papel]) {
            $this->command?->line("  {$email}  ({$papel->value})");
        }
    }
}
