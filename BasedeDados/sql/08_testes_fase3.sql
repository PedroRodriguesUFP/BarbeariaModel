-- =====================================================================
-- BarbeariaModel — BDAD 2026/27 (UFP) — Fase 3 (v3.0)
-- 08_testes_fase3.sql — continua sql/04_testes_integridade.sql (55
-- testes da Fase 2, que NÃO são alterados e têm de continuar a passar).
-- Acrescenta: testes do trigger RN05 (obrigatório), do trigger opcional
-- de coerência de reviews, e testes de controlo de acesso (ROLE) com
-- SET ROLE / RESET ROLE (enunciado 7.4).
--
-- Mesmo padrão de sql/04_testes_integridade.sql: pg_temp.t(regra, teste,
-- sql, esperado), tudo dentro de uma transação revertida (ROLLBACK).
-- Para os testes de ROLE, "esperado" sem nome de restrição é apenas o
-- SQLSTATE (ex.: '42501'), porque a exceção não vem de um CHECK/FK mas
-- de um RAISE (trigger) ou de uma falta de privilégio.
--
-- Pressupõe 01_schema.sql + 02_seed.sql + 05_vistas.sql + 06_roles.sql +
-- 07_triggers.sql já carregados.
-- Uso:  psql -d <bd> -f sql/08_testes_fase3.sql
-- =====================================================================

BEGIN;

CREATE TEMP TABLE res (
    n         serial,
    regra     text,
    teste     text,
    esperado  text,
    observado text,
    ok        boolean
);

-- Igual ao helper de 04_testes_integridade.sql, mas com um fallback:
-- quando a exceção não tem CONSTRAINT_NAME nem COLUMN_NAME (é o caso de
-- um RAISE EXCEPTION num trigger, ou de um erro de privilégio), o
-- "observado" fica só o SQLSTATE.
CREATE PROCEDURE pg_temp.t(p_regra text, p_teste text, p_sql text, p_esperado text)
LANGUAGE plpgsql AS $$
DECLARE
    v_obs   text;
    v_state text;
    v_cons  text;
    v_col   text;
BEGIN
    BEGIN
        EXECUTE p_sql;
        v_obs := 'aceite';
        RAISE EXCEPTION '__desfazer__';
    EXCEPTION WHEN OTHERS THEN
        IF SQLERRM <> '__desfazer__' THEN
            GET STACKED DIAGNOSTICS v_state = RETURNED_SQLSTATE,
                                    v_cons  = CONSTRAINT_NAME,
                                    v_col   = COLUMN_NAME;
            v_obs := v_state || CASE WHEN NULLIF(v_cons, '') IS NOT NULL THEN ' ' || v_cons
                                     WHEN NULLIF(v_col, '')  IS NOT NULL THEN ' ' || v_col
                                     ELSE '' END;
        END IF;
    END;
    INSERT INTO res (regra, teste, esperado, observado, ok)
    VALUES (p_regra, p_teste, p_esperado, v_obs, v_obs = p_esperado);
END $$;

-- Helper para os testes de ROLE: faz SET LOCAL ROLE, tenta a operação, e
-- devolve sempre a sessão ao utilizador original (postgres), mesmo em
-- caso de erro.
CREATE PROCEDURE pg_temp.t_role(p_regra text, p_teste text, p_role text, p_sql text, p_esperado text)
LANGUAGE plpgsql AS $$
DECLARE
    v_obs   text;
    v_state text;
BEGIN
    BEGIN
        EXECUTE format('SET LOCAL ROLE %I', p_role);
        EXECUTE p_sql;
        v_obs := 'aceite';
        EXECUTE 'RESET ROLE';
        RAISE EXCEPTION '__desfazer__';
    EXCEPTION WHEN OTHERS THEN
        IF SQLERRM <> '__desfazer__' THEN
            GET STACKED DIAGNOSTICS v_state = RETURNED_SQLSTATE;
            v_obs := v_state;
        END IF;
        EXECUTE 'RESET ROLE';
    END;
    INSERT INTO res (regra, teste, esperado, observado, ok)
    VALUES (p_regra, p_teste, p_esperado, v_obs, v_obs = p_esperado);
END $$;

-- Silencia as etiquetas "CALL" dos testes (portátil: \o /dev/null não existe no Windows).
\set QUIET on

-- ===================== TRIGGER RN05 (quota de subscrição) =====================

CALL pg_temp.t('RN05-trigger', 'marcação coberta dentro da quota (sub. 4, 1/2 usados)',
  $q$INSERT INTO appointments (customer_id, barber_id, service_id, subscription_id, date, time, status)
     VALUES (7, 2, 1, 4, '2026-10-20', '09:00', 'pending')$q$,
  'aceite');

CALL pg_temp.t('RN05-trigger', 'marcação que excede a quota (sub. 1, já 4/4 em outubro)',
  $q$INSERT INTO appointments (customer_id, barber_id, service_id, subscription_id, date, time, status)
     VALUES (5, 2, 1, 1, '2026-10-15', '09:00', 'pending')$q$,
  'BQ001');

CALL pg_temp.t('RN05-trigger', 'marcação cancelada liberta quota (sub. 1: cancela a 4ª, insere outra)',
  $q$DO $do$
     BEGIN
       UPDATE appointments SET status = 'cancelled' WHERE id = 16;
       INSERT INTO appointments (customer_id, barber_id, service_id, subscription_id, date, time, status)
       VALUES (5, 2, 1, 1, '2026-10-20', '09:00', 'pending');
     END
     $do$$q$,
  'aceite');

CALL pg_temp.t('RN05-trigger', 'mover marcação para outro mês com quota livre (sub. 1: out.→nov.)',
  $q$UPDATE appointments SET date = '2026-11-13' WHERE id = 14$q$,
  'aceite');

CALL pg_temp.t('RN05-trigger', 'mover marcação para mês já cheio (sub. 2: set.→out., já 2/2)',
  $q$UPDATE appointments SET date = '2026-10-25' WHERE id = 11$q$,
  'BQ001');

CALL pg_temp.t('RN05-trigger', 'subscrição não ativa (sub. 6, suspensa)',
  $q$INSERT INTO appointments (customer_id, barber_id, service_id, subscription_id, date, time, status)
     VALUES (10, 4, 4, 6, '2026-10-20', '11:00', 'pending')$q$,
  'BQ002');

CALL pg_temp.t('RN05-trigger', 'data fora do período da subscrição (sub. 7 só começa a 2026-10-15)',
  $q$INSERT INTO appointments (customer_id, barber_id, service_id, subscription_id, date, time, status)
     VALUES (12, 2, 1, 7, '2026-10-10', '14:00', 'pending')$q$,
  'BQ003');

CALL pg_temp.t('RN05-trigger', 'marcação sem subscrição não é afetada pelo trigger',
  $q$INSERT INTO appointments (customer_id, barber_id, service_id, date, time, status)
     VALUES (6, 3, 4, '2026-10-20', '13:00', 'pending')$q$,
  'aceite');

-- ===================== TRIGGER OPCIONAL (coerência reviews) =====================

CALL pg_temp.t('coerencia-reviews', 'barber_id não coincide com o barbeiro da marcação 7 (é o 4, não o 2)',
  $q$INSERT INTO reviews (reviewer_id, appointment_id, barber_id, rating) VALUES (5, 7, 2, 4)$q$,
  'BQ004');

CALL pg_temp.t('coerencia-reviews', 'service_id não coincide com o serviço da marcação 7 (é o 2, não o 1)',
  $q$INSERT INTO reviews (reviewer_id, appointment_id, service_id, rating) VALUES (5, 7, 1, 4)$q$,
  'BQ005');

CALL pg_temp.t('coerencia-reviews', 'avaliação coerente com a marcação 7 (barbeiro certo)',
  $q$INSERT INTO reviews (reviewer_id, appointment_id, barber_id, rating) VALUES (5, 7, 4, 5)$q$,
  'aceite');

-- ===================== ROLES E PRIVILÉGIOS =====================

CALL pg_temp.t_role('RBAC-barbeiro', 'barbeiro confirma o estado da sua marcação (coluna status)',
  'barbeiro_role',
  $q$UPDATE appointments SET status = 'confirmed' WHERE id = 26$q$,
  'aceite');

CALL pg_temp.t_role('RBAC-barbeiro', 'barbeiro tenta mudar a data da marcação (recusado)',
  'barbeiro_role',
  $q$UPDATE appointments SET date = '2026-11-01' WHERE id = 26$q$,
  '42501');

CALL pg_temp.t_role('RBAC-barbeiro', 'barbeiro tenta ler a password de um utilizador (recusado)',
  'barbeiro_role',
  $q$SELECT password FROM users WHERE id = 2$q$,
  '42501');

CALL pg_temp.t_role('RBAC-barbeiro', 'barbeiro tenta ler payments (recusado)',
  'barbeiro_role',
  $q$SELECT * FROM payments LIMIT 1$q$,
  '42501');

CALL pg_temp.t_role('RBAC-barbeiro', 'barbeiro tenta ler subscriptions (recusado)',
  'barbeiro_role',
  $q$SELECT * FROM subscriptions LIMIT 1$q$,
  '42501');

CALL pg_temp.t_role('RBAC-barbeiro', 'barbeiro acrescenta um período ao seu horário (aceite)',
  'barbeiro_role',
  $q$INSERT INTO working_hours (user_id, day_of_week, start_time, end_time) VALUES (2, 1, '09:00', '13:00')$q$,
  'aceite');

CALL pg_temp.t_role('RBAC-cliente', 'cliente lê o catálogo público de barbeiros (aceite)',
  'cliente_role',
  $q$SELECT 1 FROM v_barbeiros_publico LIMIT 1$q$,
  'aceite');

CALL pg_temp.t_role('RBAC-cliente', 'cliente tenta alterar o preço de um serviço (recusado)',
  'cliente_role',
  $q$UPDATE services SET price = price WHERE id = 1$q$,
  '42501');

CALL pg_temp.t_role('RBAC-cliente', 'cliente marca um serviço (aceite)',
  'cliente_role',
  $q$INSERT INTO appointments (customer_id, barber_id, service_id, date, time, status)
     VALUES (6, 3, 4, '2026-10-20', '15:00', 'pending')$q$,
  'aceite');

CALL pg_temp.t_role('RBAC-cliente', 'cliente tenta ler payments diretamente (recusado)',
  'cliente_role',
  $q$SELECT * FROM payments LIMIT 1$q$,
  '42501');

CALL pg_temp.t_role('RBAC-gestor', 'gestor tenta apagar um pagamento (recusado, nunca há DELETE)',
  'gestor_role',
  $q$DELETE FROM payments WHERE id = 1$q$,
  '42501');

CALL pg_temp.t_role('RBAC-gestor', 'gestor audita os pagamentos (aceite, SELECT em tudo)',
  'gestor_role',
  $q$SELECT * FROM payments LIMIT 1$q$,
  'aceite');

CALL pg_temp.t_role('RBAC-gestor', 'gestor cria um serviço no catálogo (aceite, INSERT em services)',
  'gestor_role',
  $q$INSERT INTO services (name, price, duration_minutes, category) VALUES ('Corte teste RBAC', 12.50, 30, 'hair')$q$,
  'aceite');

CALL pg_temp.t_role('RBAC-gestor', 'gestor atualiza o preço de um plano de subscrição (aceite, UPDATE em subscription_plans)',
  'gestor_role',
  $q$UPDATE subscription_plans SET monthly_price = monthly_price + 1 WHERE id = 1$q$,
  'aceite');

CALL pg_temp.t_role('RBAC-gestor', 'gestor tenta alterar uma marcação (recusado, sem UPDATE em appointments)',
  'gestor_role',
  $q$UPDATE appointments SET status = 'cancelled' WHERE id = 1$q$,
  '42501');

\set QUIET off

SELECT n, regra, teste, esperado, observado, CASE WHEN ok THEN 'PASSOU' ELSE 'FALHOU' END AS resultado
FROM res ORDER BY n;

SELECT count(*)                          AS total,
       count(*) FILTER (WHERE ok)        AS passaram,
       count(*) FILTER (WHERE NOT ok)    AS falharam
FROM res;

ROLLBACK;
