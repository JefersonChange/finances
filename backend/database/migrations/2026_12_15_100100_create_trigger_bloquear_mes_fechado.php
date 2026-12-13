<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * O QUE É: trigger que recusa, no próprio banco, qualquer mudança em lançamento ou rateio de um
 *   mês fechado.
 * POR QUE EXISTE: [Invariante I7] [Spec 10 RN-15, Q10.4] as Actions já respondem 409, mas uma
 *   correção feita por SQL direto, um seeder ou um bug futuro também não podem mudar o passado.
 *   Correção de mês fechado é sempre um lançamento AJUSTE no mês corrente (ADR 7).
 * CONCEITOS:
 *   - BEFORE INSERT OR UPDATE OR DELETE: o banco confere a competência ANTIGA (UPDATE/DELETE) e a
 *     NOVA (INSERT/UPDATE). Mudar a competência de um lançamento para dentro de um mês fechado
 *     também é recusado.
 *   - Em `rateios`, o mês vem do lançamento dono da linha.
 *   - DROP FUNCTION IF EXISTS antes do CREATE: `migrate:fresh` apaga tabelas, mas não funções.
 *   - SQLSTATE próprio 'P0007' com mensagem em português: aparece no log e nos testes.
 * VEJA TAMBÉM: app/Actions/Lancamentos/GarantirCompetenciaAberta.php, docs/adr/0007-fechamento-e-ajustes.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            -- `migrate:fresh` apaga tabelas, mas não funções: apagar antes deixa a migration repetível.
            DROP FUNCTION IF EXISTS bloquear_mes_fechado() CASCADE;
            DROP FUNCTION IF EXISTS mes_esta_fechado(date);

            -- O parâmetro NÃO pode se chamar "competencia": numa função SQL o nome da coluna vence
            -- o do parâmetro, e a comparação viraria "coluna = coluna" (todo mês pareceria fechado).
            CREATE FUNCTION mes_esta_fechado(p_data date) RETURNS boolean
            LANGUAGE sql STABLE AS $$
                SELECT EXISTS (
                    SELECT 1 FROM periodos_fechados pf
                    WHERE pf.competencia = date_trunc('month', p_data)::date
                )
            $$;

            CREATE FUNCTION bloquear_mes_fechado() RETURNS trigger
            LANGUAGE plpgsql AS $$
            DECLARE
                antiga date;
                nova date;
            BEGIN
                IF TG_TABLE_NAME = 'lancamentos' THEN
                    IF TG_OP IN ('UPDATE', 'DELETE') THEN antiga := OLD.data_competencia; END IF;
                    IF TG_OP IN ('INSERT', 'UPDATE') THEN nova := NEW.data_competencia; END IF;
                ELSE
                    IF TG_OP IN ('UPDATE', 'DELETE') THEN
                        SELECT data_competencia INTO antiga FROM lancamentos WHERE id = OLD.lancamento_id;
                    END IF;
                    IF TG_OP IN ('INSERT', 'UPDATE') THEN
                        SELECT data_competencia INTO nova FROM lancamentos WHERE id = NEW.lancamento_id;
                    END IF;
                END IF;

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

            CREATE TRIGGER lancamentos_bloquear_mes_fechado
                BEFORE INSERT OR UPDATE OR DELETE ON lancamentos
                FOR EACH ROW EXECUTE FUNCTION bloquear_mes_fechado();

            CREATE TRIGGER rateios_bloquear_mes_fechado
                BEFORE INSERT OR UPDATE OR DELETE ON rateios
                FOR EACH ROW EXECUTE FUNCTION bloquear_mes_fechado();

            COMMENT ON FUNCTION bloquear_mes_fechado() IS
                '[Invariante I7] Spec 10 RN-15: lançamento ou rateio de mês fechado não muda; correção vira AJUSTE.';
            COMMENT ON TRIGGER lancamentos_bloquear_mes_fechado ON lancamentos IS
                '[Invariante I7] recusa INSERT/UPDATE/DELETE com competência (antiga ou nova) em mês fechado.';
            COMMENT ON TRIGGER rateios_bloquear_mes_fechado ON rateios IS
                '[Invariante I7] recusa mudança de rateio de lançamento com competência em mês fechado.';
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS rateios_bloquear_mes_fechado ON rateios;
            DROP TRIGGER IF EXISTS lancamentos_bloquear_mes_fechado ON lancamentos;
            DROP FUNCTION IF EXISTS bloquear_mes_fechado();
            DROP FUNCTION IF EXISTS mes_esta_fechado(date);
        SQL);
    }
};
