-- =====================================================================
-- BarbeariaModel — BDAD 2026/27 (UFP) — Fase 3 (v3.0)
-- 07_triggers.sql — trigger (enunciado 7.3).
--
-- Trigger OBRIGATÓRIO: quota de subscrição (RN05). É uma regra explícita
-- da Fase 1 (fórmula em docs/fase1.md §2.2, RN05) e a Fase 2 já tinha
-- identificado que NÃO é declarativa (docs/fase2/01-mapeamento-relacional.md
-- §4, "Regras que o SQL declarativo não cobre"): precisa de CONTAR linhas
-- de "appointments" agrupadas por mês, o que nem CHECK nem FK conseguem
-- expressar (um CHECK só vê a própria linha; uma FK só verifica
-- existência, não contagens). Até agora (Fase 2) a quota só era
-- *calculada* em Q04/NI04 e na vista v_saldo_cortes, nunca *imposta*.
--
-- Trigger OPCIONAL: coerência de "reviews" com a marcação indicada
-- (ver docs/fase2/00-correcoes-fase1.md, pendência identificada mas
-- nunca implementada). Também não é declarativa pelo mesmo motivo:
-- precisa de comparar colunas de DUAS tabelas diferentes.
--
-- Uso:  psql -d <bd> -v ON_ERROR_STOP=1 -f sql/07_triggers.sql
-- (Depois de 01_schema.sql e 02_seed.sql.)
-- =====================================================================

-- =======================================================================
-- TRIGGER 1 (obrigatório) — RN05: quota mensal de subscrição
-- =======================================================================
-- Rejeita um INSERT/UPDATE em "appointments" que:
--   (a) use uma subscrição que não está 'active';
--   (b) tenha uma data fora de [start_date, end_date] da subscrição;
--   (c) faça a subscrição ultrapassar "cuts_per_month" marcações não
--       canceladas no mês de NEW.date (excluindo a própria linha, para o
--       UPDATE "mover de mês" não se contar a si próprio duas vezes).
--
-- ATENÇÃO À CONCORRÊNCIA (ligação à Tarefa 6, experiência C2): duas
-- sessões a marcar o último corte da mesma subscrição em simultâneo
-- podem ambas "ver" a mesma contagem antes de qualquer uma fazer COMMIT
-- e passar as duas. "PERFORM ... FOR UPDATE" bloqueia a linha da
-- subscrição logo no início da função: a segunda sessão só lê a
-- contagem depois da primeira terminar (COMMIT ou ROLLBACK), por isso
-- nunca vê um valor desatualizado. A versão SEM este bloqueio está em
-- experiencias/concorrencia/trigger_sem_lock.sql, só para demonstrar a
-- anomalia (não deve ficar instalada em produção).
-- -----------------------------------------------------------------------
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
    -- Serializa as marcações desta subscrição (ver nota acima e C2).
    PERFORM 1 FROM subscriptions WHERE id = NEW.subscription_id FOR UPDATE;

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

DROP TRIGGER IF EXISTS trg_check_subscription_quota ON appointments;
CREATE TRIGGER trg_check_subscription_quota
    BEFORE INSERT OR UPDATE OF subscription_id, status, date ON appointments
    FOR EACH ROW
    WHEN (NEW.subscription_id IS NOT NULL AND NEW.status <> 'cancelled')
    EXECUTE FUNCTION fn_check_subscription_quota();

COMMENT ON FUNCTION fn_check_subscription_quota() IS
  'RN05 (quota de subscricao): ver docs/fase3/03-triggers-e-testes.md e docs/fase2/01-mapeamento-relacional.md §4.';

-- =======================================================================
-- TRIGGER 2 (opcional) — coerência de reviews com a marcação indicada
-- =======================================================================
-- "reviews.barber_id"/"service_id" têm de coincidir com o barbeiro/
-- serviço da marcação indicada em "reviews.appointment_id", quando essa
-- marcação existe. Hoje (sem este trigger) nada impede uma avaliação
-- com "appointment_id" de uma marcação e um "barber_id" de um barbeiro
-- diferente do que a realizou.
-- -----------------------------------------------------------------------
CREATE OR REPLACE FUNCTION fn_check_review_coherence()
RETURNS trigger
LANGUAGE plpgsql
AS $$
DECLARE
    v_barber_id  bigint;
    v_service_id bigint;
BEGIN
    SELECT barber_id, service_id INTO v_barber_id, v_service_id
    FROM appointments WHERE id = NEW.appointment_id;

    -- Se a marcação indicada não existe, este trigger não tem nada a
    -- dizer: quem garante isso é a FK fk_reviews_appointment (23503).
    -- Sem este corte, "FOUND = false" dava v_barber_id/v_service_id a
    -- NULL e o IS DISTINCT FROM abaixo confundia "não existe" com
    -- "existe mas não coincide", mascarando o erro da FK (visto no
    -- teste 44 de 04_testes_integridade.sql).
    IF NOT FOUND THEN
        RETURN NEW;
    END IF;

    IF NEW.barber_id IS NOT NULL AND NEW.barber_id IS DISTINCT FROM v_barber_id THEN
        RAISE EXCEPTION 'coerencia reviews: a marcacao % foi feita com o barbeiro %, nao %',
            NEW.appointment_id, v_barber_id, NEW.barber_id
            USING ERRCODE = 'BQ004';
    END IF;

    IF NEW.service_id IS NOT NULL AND NEW.service_id IS DISTINCT FROM v_service_id THEN
        RAISE EXCEPTION 'coerencia reviews: a marcacao % foi para o servico %, nao %',
            NEW.appointment_id, v_service_id, NEW.service_id
            USING ERRCODE = 'BQ005';
    END IF;

    RETURN NEW;
END;
$$;

DROP TRIGGER IF EXISTS trg_check_review_coherence ON reviews;
CREATE TRIGGER trg_check_review_coherence
    BEFORE INSERT OR UPDATE OF appointment_id, barber_id, service_id ON reviews
    FOR EACH ROW
    WHEN (NEW.appointment_id IS NOT NULL)
    EXECUTE FUNCTION fn_check_review_coherence();

COMMENT ON FUNCTION fn_check_review_coherence() IS
  'Coerencia reviews/marcacao (trigger opcional) — ver docs/fase2/00-correcoes-fase1.md e docs/fase3/03-triggers-e-testes.md.';
