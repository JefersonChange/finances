<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Usuarios\CriarUsuario;
use App\Enums\PapelUsuario;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * O QUE É: comando interativo que cria um usuário admin.
 * POR QUE EXISTE: [Spec 01 RN-03] sem cadastro público, alguém precisa criar o primeiro admin.
 *   A senha é perguntada (e não passada como argumento) para não ficar no histórico do shell.
 * QUEM USA: quem instala o sistema: `docker compose exec backend php artisan usuarios:criar-admin`.
 * CONCEITOS:
 *   - [Laravel] Comando Artisan: classe com `$signature` (nome e opções) e `handle()`.
 *   - [Laravel] Prompts: `text()` e `password()` leem do terminal com validação; password não ecoa.
 * VEJA TAMBÉM: app/Actions/Usuarios/CriarUsuario.php.
 */
final class CriarAdmin extends Command
{
    protected $signature = 'usuarios:criar-admin';

    protected $description = 'Cria um usuário com papel admin (pergunta nome, e-mail e senha)';

    public function handle(CriarUsuario $criarUsuario): int
    {
        $nome = text(label: 'Nome', required: true, validate: ['nome' => 'string|min:3|max:150']);
        $email = text(label: 'E-mail', required: true, validate: ['email' => 'email|max:255|unique:users,email']);
        $senha = password(label: 'Senha (mínimo 12 caracteres)', required: true, validate: ['senha' => 'string|min:12']);
        $confirmacao = password(label: 'Repita a senha', required: true);

        if ($senha !== $confirmacao) {
            $this->error('As senhas não conferem. Nada foi criado.');

            return self::FAILURE;
        }

        // Validação final (o e-mail pode ter sido cadastrado por outra pessoa enquanto digitávamos).
        $validacao = Validator::make(['email' => mb_strtolower($email)], ['email' => 'unique:users,email']);
        if ($validacao->fails()) {
            $this->error('Já existe um usuário com este e-mail.');

            return self::FAILURE;
        }

        $usuario = $criarUsuario->executar($nome, $email, $senha, PapelUsuario::Admin);

        $this->info("Admin criado: {$usuario->email}");

        return self::SUCCESS;
    }
}
