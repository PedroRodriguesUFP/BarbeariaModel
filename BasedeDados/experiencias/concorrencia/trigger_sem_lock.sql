-- =====================================================================
-- experiencias/concorrencia/trigger_sem_lock.sql
-- Versão INGÉNUA do trigger RN05 — SÓ PARA A EXPERIÊNCIA C2 (Tarefa 6).
--
-- Igual a fn_check_subscription_quota() em sql/07_triggers.sql, mas SEM
-- o "PERFORM ... FOR UPDATE" que serializa as marcações da mesma
-- subscrição. Demonstra a anomalia: duas sessões podem contar a mesma
-- quota disponível ao mesmo tempo e as duas passarem, ultrapassando
-- "cuts_per_month".
--
-- NÃO FICA INSTALADA EM PRODUÇÃO. Uso (dentro da experiência C2):
--   1. psql -d barbearia_fase3_c2 -f sql/01_schema.sql
--      psql -d barbearia_fase3_c2 -f sql/02_seed.sql
--      psql -d barbearia_fase3_c2 -f experiencias/concorrencia/trigger_sem_lock.sql
--   2. Correr o cenário C2.1 (ver docs/fase3/05-concorrencia.md).
--   3. Para repor a versão final: psql -f sql/07_triggers.sql (faz
--      CREATE OR REPLACE da mesma função, com o lock).
-- =====================================================================

CREATE OR REPLACE FUNCTION fn_check_subscription_quota()
RETURNS trigger
LANGUAGE plpgsql
AS $$
DECLARE
    v_status     varchar(20);
    v_start_date date;
    v_end_date   date;
    v_cuts       integer;
    v_usados     integer;
BEGIN
    -- *** SEM "PERFORM ... FOR UPDATE" aqui (é a única diferença para a
    -- versão final em sql/07_triggers.sql) ***

    SELECT s.status, s.start_date, s.end_date, p.cuts_per_month
      INTO v_status, v_start_date, v_end_date, v_cuts
    FROM subscriptions s
    JOIN subscription_plans p ON p.id = s.subscription_plan_id
    WHERE s.id = NEW.subscription_id;

    IF v_status IS DISTINCT FROM 'active' THEN
        RAISE EXCEPTION 'RN05: a subscricao % nao esta ativa (estado atual: %)',
            NEW.subscription_id, v_status
            USING ERRCODE = 'BQ002';
    END IF;

    IF NEW.date < v_start_date OR (v_end_date IS NOT NULL AND NEW.date > v_end_date) THEN
        RAISE EXCEPTION 'RN05: a data % da marcacao esta fora do periodo da subscricao % ([%, %])',
            NEW.date, NEW.subscription_id, v_start_date, COALESCE(v_end_date::text, 'em curso')
            USING ERRCODE = 'BQ003';
    END IF;

    SELECT count(*) INTO v_usados
    FROM appointments
    WHERE subscription_id = NEW.subscription_id
      AND status <> 'cancelled'
      AND date_trunc('month', date) = date_trunc('month', NEW.date)
      AND id <> COALESCE(NEW.id, 0);

    IF v_usados >= v_cuts THEN
        RAISE EXCEPTION 'RN05: a subscricao % ja atingiu a quota de % corte(s) no mes de %',
            NEW.subscription_id, v_cuts, to_char(NEW.date, 'YYYY-MM')
            USING ERRCODE = 'BQ001';
    END IF;

    RETURN NEW;
END;
$$;
-- O trigger (DDL) já existe de sql/07_triggers.sql; só a função muda.
