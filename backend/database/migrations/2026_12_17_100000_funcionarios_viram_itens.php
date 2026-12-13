<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * O QUE É: troca funcionários e rateio por ITENS. Cria `itens`, converte os dados, liga cada
 *   lançamento a um item (`lancamentos.item_id`) e remove `rateios`, `partes_rateio` e `funcionarios`.
 * POR QUE EXISTE: [Decisão] ADR 12. O sistema passou a ser um controle financeiro por item (cartão,
 *   curso, carro...), para pessoa física ou jurídica, com um item por lançamento.
 *   Migration NOVA: as antigas já foram commitadas e não se editam (CLAUDE.md).
 * QUEM USA: `php artisan migrate`.
 * CONCEITOS:
 *   - Conversão (Spec 02 seção 6):
 *     1. cada funcionário vira um item (nome = nome; descrição = cargo; mesmo `ativo`);
 *     2. cada lançamento fica com o funcionário de MAIOR percentual no rateio (empate: menor id);
 *     3. rascunho sem rateio vai para o item "A classificar".
 *     Um lançamento dividido entre vários funcionários fica INTEIRO num item só. Aceito porque os
 *     dados até aqui são fictícios (seed); ver ADR 12, "Consequências".
 *   - [Invariante I7] A conversão RECUSA rodar se existir mês fechado. O snapshot de um mês fechado
 *     guarda funcionários e rateios, e o `invariantes:verificar` recalcula esse snapshot para provar
 *     que o passado não mudou. Depois da conversão, esse formato não pode mais ser recalculado, e
 *     o mês acusaria "alterado" para sempre. Hoje nenhuma base tem mês fechado (os dados são
 *     fictícios). Com isso, o trigger da I7 também não precisa ser desligado: sem mês fechado, ele
 *     não barra o preenchimento de `item_id`.
 *   - Duas pessoas com o mesmo nome viram itens com o id no fim ("Ana Exemplo (#7)"), porque o nome
 *     do item é único (Spec 02 RN-02).
 * VEJA TAMBÉM: docs/adr/0012-controle-financeiro-por-item.md, docs/specs/02-itens.md,
 *   2026_12_15_100100_create_trigger_bloquear_mes_fechado.php.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            -- [Invariante I7] Ver cabeçalho: com mês fechado, a conversão quebraria a prova do snapshot.
            DO $$
            BEGIN
                IF EXISTS (SELECT 1 FROM periodos_fechados) THEN
                    RAISE EXCEPTION 'Há meses fechados: a conversão de funcionários para itens (ADR 12) só roda sem eles. Use uma base nova (migrate:fresh) ou fale com quem administra o sistema.';
                END IF;
            END
            $$;

            CREATE TABLE itens (
                id bigserial PRIMARY KEY,
                nome varchar(150) NOT NULL,
                nome_normalizado varchar(150) NOT NULL,
                descricao varchar(500) NULL,
                ativo boolean NOT NULL DEFAULT true,
                -- Só durante esta migration: liga o item novo ao funcionário de origem.
                funcionario_origem_id bigint NULL,
                created_at timestamptz NULL,
                updated_at timestamptz NULL,
                CONSTRAINT itens_nome_normalizado_unico UNIQUE (nome_normalizado)
            );
            COMMENT ON CONSTRAINT itens_nome_normalizado_unico ON itens IS
                'Spec 02 RN-02: impede item duplicado que só muda maiúscula, acento ou espaço.';
            CREATE INDEX itens_ativo_nome_idx ON itens (ativo, nome);
            CREATE INDEX itens_nome_busca_idx ON itens (lower(f_unaccent(nome)));

            -- 1. Funcionário → item. Nome repetido ganha o id no fim para continuar único.
            INSERT INTO itens (nome, nome_normalizado, descricao, ativo, funcionario_origem_id, created_at, updated_at)
            SELECT novo_nome, lower(f_unaccent(novo_nome)), cargo, ativo, id, created_at, updated_at
            FROM (
                SELECT f.*,
                    CASE WHEN row_number() OVER (
                        PARTITION BY lower(f_unaccent(trim(f.nome))) ORDER BY f.id
                    ) = 1
                        THEN left(trim(f.nome), 150)
                        ELSE left(trim(f.nome), 135) || ' (#' || f.id || ')'
                    END AS novo_nome
                FROM funcionarios f
            ) origem
            -- Ordem fixa: os itens ganham ids na mesma ordem dos funcionários (conversão reproduzível).
            ORDER BY id;

            ALTER TABLE lancamentos ADD COLUMN item_id bigint NULL
                CONSTRAINT lancamentos_item_id_foreign REFERENCES itens (id) ON DELETE RESTRICT;
            COMMENT ON CONSTRAINT lancamentos_item_id_foreign ON lancamentos IS
                '[Invariante I3] [Spec 02 RN-04] Item com lançamento não some: RESTRICT barra o DELETE.';

            -- 2. Cada lançamento fica com o funcionário de maior percentual (empate: menor id).
            UPDATE lancamentos l SET item_id = (
                SELECT i.id
                FROM rateios r
                JOIN itens i ON i.funcionario_origem_id = r.funcionario_id
                WHERE r.lancamento_id = l.id
                ORDER BY r.percentual DESC, r.funcionario_id ASC
                LIMIT 1
            );

            -- 3. Sem rateio (só rascunho podia): vai para "A classificar", criado só se precisar.
            INSERT INTO itens (nome, nome_normalizado, descricao, ativo, created_at, updated_at)
            SELECT 'A classificar', 'a classificar',
                   'Criado na conversão de funcionários para itens (ADR 12): rascunhos que não tinham rateio.',
                   true, now(), now()
            WHERE EXISTS (SELECT 1 FROM lancamentos WHERE item_id IS NULL)
            ON CONFLICT (nome_normalizado) DO NOTHING;

            UPDATE lancamentos
            SET item_id = (SELECT id FROM itens WHERE nome_normalizado = 'a classificar')
            WHERE item_id IS NULL;

            ALTER TABLE lancamentos ALTER COLUMN item_id SET NOT NULL;
            COMMENT ON COLUMN lancamentos.item_id IS
                '[Invariante I3] Spec 04 RN-07: todo lançamento pertence a exatamente um item; RESTRICT impede apagar item usado.';
            CREATE INDEX lancamentos_item_competencia_idx ON lancamentos (item_id, data_competencia);

            -- O rateio sai (ADR 12). A view depende da tabela, então sai primeiro.
            DROP VIEW partes_rateio;
            DROP TABLE rateios;
            DROP TABLE funcionarios;
            ALTER TABLE itens DROP COLUMN funcionario_origem_id;

            -- O trigger da I7 tinha um ramo para `rateios`; sem a tabela, ele fica só com lançamentos.
            CREATE OR REPLACE FUNCTION bloquear_mes_fechado() RETURNS trigger
            LANGUAGE plpgsql AS $$
            DECLARE
                antiga date;
                nova date;
            BEGIN
                IF TG_OP IN ('UPDATE', 'DELETE') THEN antiga := OLD.data_competencia; END IF;
                IF TG_OP IN ('INSERT', 'UPDATE') THEN nova := NEW.data_competencia; END IF;

                IF (antiga IS NOT NULL AND mes_esta_fechado(antiga))
                   OR (nova IS NOT NULL AND mes_esta_fechado(nova)) THEN
                    RAISE EXCEPTION 'Mês fechado: % em % não pode ser alterado; use um lançamento de ajuste.',
                        TG_OP, TG_TABLE_NAME
                        USING ERRCODE = 'P0007';
                END IF;

                IF TG_OP = 'DELETE' THEN RETURN OLD; END IF;
                RETURN NEW;
            END;
            $$;
            COMMENT ON FUNCTION bloquear_mes_fechado() IS
                '[Invariante I7] Spec 10 RN-15: lançamento de mês fechado não muda; correção vira AJUSTE.';
        SQL);
    }

    /**
     * [Decisão] Sem volta automática: a conversão junta rateios num item só e apaga o CPF cifrado,
     * então não há como recriar os dados antigos. Para voltar, restaure um backup do banco.
     */
    public function down(): void
    {
        throw new RuntimeException(
            'A conversão de funcionários para itens (ADR 12) não tem rollback: restaure um backup do banco.'
        );
    }
};
