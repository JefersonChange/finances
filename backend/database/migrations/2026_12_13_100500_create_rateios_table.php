<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * O QUE É: tabela `rateios`: como um lançamento se divide entre funcionários, em percentuais.
 *   Exemplo: curso de R$ 1.000,00 → Ana 70,00% e Bruno 30,00%.
 * POR QUE EXISTE: Spec 04 RN-07 a RN-11.
 * CONCEITOS:
 *   - [Invariante I3] "a soma dá 100" envolve VÁRIAS linhas, e um CHECK só enxerga uma linha.
 *     Por isso a soma é garantida pela Action ValidarRateio e conferida pelo comando
 *     `invariantes:verificar` (um trigger foi descartado: difícil de ensinar e testar, Q04.5).
 *   - Chave primária composta (lancamento_id, funcionario_id): um funcionário aparece uma vez por lançamento.
 * VEJA TAMBÉM: app/Actions/Lancamentos/ValidarRateio.php, 2026_12_13_100510_create_partes_rateio_view.php.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rateios', function (Blueprint $table): void {
            // Apagar o lançamento (só rascunho pode) apaga junto as linhas do rateio dele.
            $table->foreignId('lancamento_id')->constrained('lancamentos')->cascadeOnDelete();
            // Funcionário com rateio não pode ser apagado (Spec 02 RN-05): é desativado.
            $table->foreignId('funcionario_id')->constrained('funcionarios')->restrictOnDelete();
            $table->decimal('percentual', 5, 2);
            $table->index('funcionario_id');
        });

        // SQL explícito porque, no Postgres, o Laravel ignora o NOME passado para $table->primary(),
        // e o nome é o que o COMMENT abaixo (e a mensagem de erro) usa.
        DB::statement(<<<'SQL'
            ALTER TABLE rateios ADD CONSTRAINT rateios_funcionario_uma_vez_por_lancamento
            PRIMARY KEY (lancamento_id, funcionario_id)
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE rateios ADD CONSTRAINT rateios_percentual_entre_0_e_100
            CHECK (percentual > 0 AND percentual <= 100)
        SQL);

        DB::statement(<<<'SQL'
            COMMENT ON CONSTRAINT rateios_funcionario_uma_vez_por_lancamento ON rateios IS
            'Spec 04 RN-07: um funcionário aparece uma vez por lançamento.'
        SQL);
        DB::statement(<<<'SQL'
            COMMENT ON CONSTRAINT rateios_percentual_entre_0_e_100 ON rateios IS
            'Spec 04 RN-07: cada parte é maior que zero e no máximo o lançamento inteiro.'
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('rateios');
    }
};
