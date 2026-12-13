<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PapelUsuario;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * O QUE É: uma pessoa que entra no sistema (admin, revisor ou consulta).
 * POR QUE EXISTE: login, autorização e "quem fez o quê" (aprovado_por, criado_por...) dependem dele.
 *   Não confundir com Funcionario: funcionário é quem tem custo/retorno; usuário é quem opera o sistema.
 * QUEM USA: autenticação (Sanctum), Policies, Actions que registram autoria.
 * CONCEITOS:
 *   - [Laravel] Model Eloquent: só relações, casts e scopes. Regra de negócio fica em app/Actions.
 *   - [Laravel] Atributos #[Fillable]/#[Hidden]: quais campos aceitam atribuição em massa
 *     e quais nunca aparecem quando o model vira JSON.
 *   - [Laravel] Cast para Enum: `$user->papel` já vem como PapelUsuario, não como string.
 * VEJA TAMBÉM: app/Enums/PapelUsuario.php, docs/specs/01-autenticacao-e-papeis.md.
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property PapelUsuario $papel
 * @property bool $ativo
 */
#[Fillable(['name', 'email', 'password', 'papel', 'ativo'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'papel' => PapelUsuario::class,
            'ativo' => 'boolean',
        ];
    }

    public function temPapel(PapelUsuario ...$papeis): bool
    {
        return in_array($this->papel, $papeis, true);
    }
}
