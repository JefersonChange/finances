<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * O QUE É: tabela `tipos_lancamento`: as categorias de gasto (CUSTO) e de retorno (RETORNO)
 *   que o próprio usuário cria. O sistema nunca sugere categorias.
 * POR QUE EXISTE: Spec 03, seção 6.
 * CONCEITOS:
 *   - `nome_normalizado`: o nome em minúsculas, sem acento e sem espaços nas pontas, preenchido
 *     pela aplicação. O UNIQUE fica nele para "Salário" e "salario " contarem como o mesmo nome.
 * VEJA TAMBÉM: app/Models/TipoLancamento.php, app/Actions/TiposLancamento/, docs/specs/03-tipos-de-lancamento.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tipos_lancamento', function (Blueprint $table): void {
            $table->id();
            $table->string('nome', 80);
            $table->string('nome_normalizado', 80);
            $table->string('direcao', 10);
            $table->text('descricao')->nullable();
            $table->boolean('ativo')->default(true);
            $table->timestampsTz();

            // [Decisão] O PROMPT pede UNIQUE(nome, direcao); a coluna normalizada cumpre a mesma
            // intenção e ainda pega diferenças de acento e caixa (Spec 03, seção 6).
            $table->unique(['nome_normalizado', 'direcao'], 'tipos_lancamento_nome_unico_por_direcao');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE tipos_lancamento ADD CONSTRAINT tipos_lancamento_direcao_valida
            CHECK (direcao IN ('CUSTO', 'RETORNO'))
        SQL);

        DB::statement(<<<'SQL'
            COMMENT ON CONSTRAINT tipos_lancamento_nome_unico_por_direcao ON tipos_lancamento IS
            'Spec 03 RN-02: impede "Salário" e "salario" como tipos diferentes na mesma direção.'
        SQL);
        DB::statement(<<<'SQL'
            COMMENT ON CONSTRAINT tipos_lancamento_direcao_valida ON tipos_lancamento IS
            'Spec 03 RN-01: só existem duas direções; outra string quebraria o cálculo de ROI (I10).'
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('tipos_lancamento');
    }
};
