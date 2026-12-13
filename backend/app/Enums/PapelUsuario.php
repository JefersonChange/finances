<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * O QUE É: os três papéis de usuário do sistema.
 * POR QUE EXISTE: cada usuário tem exatamente um papel, e o papel decide o que ele pode fazer
 *   (matriz da Spec 01, seção 3). Um Enum impede strings soltas como "Admin" ou "adm".
 * QUEM USA: Model User (cast), Policies, Gates, FormRequests e o comando usuarios:criar-admin.
 * CONCEITOS:
 *   - Backed Enum do PHP: cada caso tem um valor string, que é o que vai para o banco e para o JSON.
 * VEJA TAMBÉM: docs/specs/01-autenticacao-e-papeis.md, migration add_papel_e_ativo_to_users.
 */
enum PapelUsuario: string
{
    /** Dono do sistema: faz tudo, inclusive fechar mês, desaprovar e gerenciar usuários. */
    case Admin = 'admin';

    /** Confere comprovantes, cria e aprova lançamentos. Lê os cadastros, mas não os altera. */
    case Revisor = 'revisor';

    /** Só lê telas e relatórios. */
    case Consulta = 'consulta';

    /**
     * Valores aceitos, na forma usada pela regra `in:` da validação e pelo CHECK do banco.
     *
     * @return list<string>
     */
    public static function valores(): array
    {
        return array_map(static fn (self $papel): string => $papel->value, self::cases());
    }
}
