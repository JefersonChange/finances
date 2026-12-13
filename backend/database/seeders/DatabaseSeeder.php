<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Actions\Funcionarios\CriarFuncionario;
use App\Actions\Lancamentos\CriarRascunhoLancamento;
use App\Actions\Recorrencias\CriarRecorrencia;
use App\Actions\TiposLancamento\CriarTipoLancamento;
use App\Actions\Usuarios\CriarUsuario;
use App\Data\DadosFuncionario;
use App\Data\DadosLancamento;
use App\Data\DadosRecorrencia;
use App\Data\DadosTipoLancamento;
use App\Data\LinhaRateio;
use App\Enums\DirecaoLancamento;
use App\Enums\OrigemLancamento;
use App\Enums\PapelUsuario;
use App\Models\TipoLancamento;
use App\Models\User;
use App\Support\Cpf;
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
 *   - [CLAUDE.md] Nomes com sobrenome "Exemplo" e CPFs gerados com DV válido: nada real.
 * VEJA TAMBÉM: Makefile (alvo setup), docs/specs/03-tipos-de-lancamento.md (RN-07: tipos só no dev).
 */
final class DatabaseSeeder extends Seeder
{
    /** Senha só de desenvolvimento, impressa no terminal pelo setup. Nunca existe fora de APP_ENV=local/testing. */
    public const SENHA_DEV = 'senha-dev-123';

    public function run(
        CriarUsuario $criarUsuario,
        CriarTipoLancamento $criarTipo,
        CriarFuncionario $criarFuncionario,
        CriarRascunhoLancamento $criarRascunho,
        CriarRecorrencia $criarRecorrencia,
    ): void {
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

        // Domínio fictício: só na primeira vez (rodar o seeder de novo não duplica nada).
        if (TipoLancamento::query()->exists()) {
            return;
        }

        /** @var User $admin */
        $admin = User::where('email', 'admin@finances.local')->firstOrFail();

        /** @var array<string, TipoLancamento> $tipos */
        $tipos = [];
        foreach ([
            ['Salário', DirecaoLancamento::Custo, 'Salário bruto mensal'],
            ['Curso e treinamento', DirecaoLancamento::Custo, null],
            ['Equipamento', DirecaoLancamento::Custo, null],
            ['Vendas', DirecaoLancamento::Retorno, 'Receita de vendas atribuída ao funcionário'],
            ['Contrato fechado', DirecaoLancamento::Retorno, null],
        ] as [$nome, $direcao, $descricao]) {
            $tipos[$nome] = $criarTipo->executar(new DadosTipoLancamento($nome, $direcao, $descricao, true), $admin);
        }

        $funcionarios = [];
        foreach ([
            ['Ana Exemplo', 'Vendedora', 'Comercial'],
            ['Bruno Exemplo', 'Vendedor', 'Comercial'],
            ['Carla Exemplo', 'Analista', 'Operações'],
            ['Diego Exemplo', 'Desenvolvedor', 'Operações'],
        ] as [$nome, $cargo, $centro]) {
            $funcionarios[] = $criarFuncionario->executar(new DadosFuncionario(
                nome: $nome,
                cpf: Cpf::gerarFicticio(),
                cargo: $cargo,
                centroCusto: $centro,
                admitidoEm: CarbonImmutable::parse('2024-02-01'),
                desligadoEm: null,
                ativo: true,
            ), $admin);
        }

        [$ana, $bruno, $carla] = $funcionarios;
        $mes = CarbonImmutable::now()->startOfMonth();

        foreach ([
            [$tipos['Salário'], 'Salário', '3500.00', [[$ana, '100.00']]],
            [$tipos['Salário'], 'Salário', '3500.00', [[$bruno, '100.00']]],
            [$tipos['Curso e treinamento'], 'Curso de negociação', '1200.00', [[$ana, '50.00'], [$bruno, '50.00']]],
            [$tipos['Vendas'], 'Vendas do mês', '18000.00', [[$ana, '60.00'], [$bruno, '40.00']]],
            [$tipos['Equipamento'], 'Notebook', '4800.00', [[$carla, '100.00']]],
            // Sem rateio de propósito: mostra que rascunho pode ficar incompleto (Spec 04 RN-10).
            [$tipos['Contrato fechado'], 'Contrato a confirmar', '7500.00', []],
        ] as [$tipo, $descricao, $valor, $rateio]) {
            $criarRascunho->executar(new DadosLancamento(
                tipoId: $tipo->id,
                descricao: $descricao,
                valor: Dinheiro::de($valor),
                dataCompetencia: $mes,
                rateios: array_map(fn (array $l): LinhaRateio => new LinhaRateio($l[0]->id, $l[1]), $rateio),
            ), OrigemLancamento::Form, $admin);
        }

        // [Spec 09] Uma recorrência de exemplo. Os rascunhos dela aparecem quando o agendador roda
        // (ou com `php artisan recorrencias:gerar`): o seeder não gera nada sozinho.
        $criarRecorrencia->executar(new DadosRecorrencia(
            funcionarioId: $carla->id,
            tipoId: $tipos['Salário']->id,
            descricao: 'Salário',
            valor: Dinheiro::de('3200.00'),
            diaDoMes: 5,
            inicio: $mes,
        ), $admin);

        $this->command?->info('Tipos, funcionários, lançamentos (todos RASCUNHO) e 1 recorrência fictícios criados.');
    }
}
