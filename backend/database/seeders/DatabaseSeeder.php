<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Actions\Itens\CriarItem;
use App\Actions\Lancamentos\CriarRascunhoLancamento;
use App\Actions\TiposLancamento\CriarTipoLancamento;
use App\Actions\Usuarios\CriarUsuario;
use App\Data\DadosItem;
use App\Data\DadosLancamento;
use App\Data\DadosTipoLancamento;
use App\Enums\DirecaoLancamento;
use App\Enums\OrigemLancamento;
use App\Enums\PapelUsuario;
use App\Models\Item;
use App\Models\TipoLancamento;
use App\Models\User;
use App\Support\Dinheiro;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * O QUE É: dados iniciais do ambiente de DESENVOLVIMENTO.
 * POR QUE EXISTE: [Spec 14 RN-03] o `make setup` precisa deixar um sistema em que dá para logar.
 *   Cria um usuário de cada papel, para testar a matriz de permissões à mão e no E2E.
 * QUEM USA: `php artisan db:seed` (chamado pelo `make setup`) e os testes E2E (Playwright).
 * CONCEITOS:
 *   - [Laravel] Seeder: classe que popula o banco. Roda quantas vezes quiser (é idempotente aqui).
 *   - [Invariante I1] O seeder NUNCA aprova: todo lançamento criado aqui é RASCUNHO, para você
 *     aprovar pela tela (ou pela API) como uma pessoa faria.
 *   - [CLAUDE.md] Nomes, itens e valores fictícios: nada real.
 * VEJA TAMBÉM: Makefile (alvo setup), docs/specs/03-tipos-de-lancamento.md (RN-07: tipos só no dev).
 */
final class DatabaseSeeder extends Seeder
{
    /** Senha só de desenvolvimento, impressa no terminal pelo setup. Nunca existe fora de APP_ENV=local/testing. */
    public const SENHA_DEV = 'senha-dev-123';

    public function run(
        CriarUsuario $criarUsuario,
        CriarTipoLancamento $criarTipo,
        CriarItem $criarItem,
        CriarRascunhoLancamento $criarRascunho,
    ): void {
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->warn('Seeder de desenvolvimento ignorado: APP_ENV não é local. Use usuarios:criar-admin.');

            return;
        }

        $usuarios = [
            ['Admin Dev', 'admin@finances.local', PapelUsuario::Admin],
            ['Revisor Dev', 'revisor@finances.local', PapelUsuario::Revisor],
            ['Consulta Dev', 'consulta@finances.local', PapelUsuario::Consulta],
            // [Spec 12 RN-03c] Usuário em nome de quem o MCP age (MCP_USUARIO_EMAIL no .env.example).
            // Revisor: cria rascunhos, mas o MCP não tem tool de aprovar (Invariante I2).
            ['Assistente MCP', 'mcp@finances.local', PapelUsuario::Revisor],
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

        // Domínio fictício: só na primeira vez (rodar o seeder de novo não duplica nada).
        if (TipoLancamento::query()->exists()) {
            return;
        }

        /** @var User $admin */
        $admin = User::where('email', 'admin@finances.local')->firstOrFail();

        /** @var array<string, TipoLancamento> $tipos */
        $tipos = [];
        foreach ([
            ['Anuidade', DirecaoLancamento::Custo, 'Taxa anual de cartão ou serviço'],
            ['Mensalidade', DirecaoLancamento::Custo, null],
            ['Manutenção', DirecaoLancamento::Custo, null],
            ['Cashback', DirecaoLancamento::Retorno, 'Dinheiro devolvido pelo cartão'],
            ['Reembolso', DirecaoLancamento::Retorno, null],
            ['Aluguel recebido', DirecaoLancamento::Retorno, null],
        ] as [$nome, $direcao, $descricao]) {
            $tipos[$nome] = $criarTipo->executar(new DadosTipoLancamento($nome, $direcao, $descricao, true), $admin);
        }

        // [ADR 12] Itens de exemplo de pessoa física e de empresa. Nomes de COISAS, nunca de pessoas.
        /** @var array<string, Item> $itens */
        $itens = [];
        foreach ([
            ['Cartão de crédito', 'Cartão principal da casa'],
            ['Curso de inglês', 'Escola de idiomas, plano anual'],
            ['Carro', null],
            ['Apartamento alugado', 'Imóvel alugado para terceiros'],
        ] as [$nome, $descricao]) {
            $itens[$nome] = $criarItem->executar(new DadosItem($nome, $descricao, true), $admin);
        }

        $mes = CarbonImmutable::now()->startOfMonth();

        foreach ([
            [$itens['Cartão de crédito'], $tipos['Anuidade'], 'Anuidade do cartão', '480.00'],
            [$itens['Cartão de crédito'], $tipos['Cashback'], 'Cashback da fatura', '35.90'],
            [$itens['Curso de inglês'], $tipos['Mensalidade'], 'Mensalidade do curso', '450.00'],
            [$itens['Curso de inglês'], $tipos['Reembolso'], 'Reembolso da empresa (50%)', '225.00'],
            [$itens['Carro'], $tipos['Manutenção'], 'Revisão dos 30 mil km', '1200.00'],
            [$itens['Apartamento alugado'], $tipos['Aluguel recebido'], 'Aluguel do mês', '2300.00'],
        ] as [$item, $tipo, $descricao, $valor]) {
            $criarRascunho->executar(new DadosLancamento(
                itemId: $item->id,
                tipoId: $tipo->id,
                descricao: $descricao,
                valor: Dinheiro::de($valor),
                dataCompetencia: $mes,
            ), OrigemLancamento::Form, $admin);
        }

        $this->command?->info('Tipos, itens e lançamentos (todos RASCUNHO) fictícios criados.');
    }
}
