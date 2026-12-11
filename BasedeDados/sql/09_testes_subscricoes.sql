-- =====================================================================
-- BarbeariaModel — Subscrições (mensal e anual) — v3.1
-- 09_testes_subscricoes.sql — continua sql/08_testes_fase3.sql (81
-- testes das Fases 2/3, que NÃO são alterados e têm de continuar a
-- passar). Acrescenta os casos obrigatórios da secção 6.1 do plano de
-- implementação (docs/fase3/07-subscricoes.md), para a janela de
-- marcação (D1), a marcação em bloco (D2) e a independência mensal da
-- quota (D3), mais RBAC de subscrições.
--
-- Mesmo padrão de 04/08: pg_temp.t(regra, teste, sql, esperado), tudo
-- dentro de uma transação revertida (ROLLBACK) — nenhuma CALL altera
-- dados definitivamente, incluindo as fixtures abaixo.
--
-- FIXTURES PRÓPRIAS (ids 901-905/901-903): em vez de reaproveitar as
-- subscrições do seed (02_seed.sql), que têm períodos fixos ligados à
-- data fictícia "2026-10-31" usada nas consultas (03_consultas.sql),
-- criam-se aqui subscrições/planos/clientes dedicados com datas
-- relativas a CURRENT_DATE (ver nota do plano, secção 6.1: "nos testes
-- de janela usa datas relativas a CURRENT_DATE, para não expirarem com
-- o tempo"). Tudo é revertido no ROLLBACK final, tal como as inserções
-- de teste em appointments.
--
-- Pressupõe 01_schema.sql + 02_seed.sql + 05_vistas.sql + 06_roles.sql +
-- 07_triggers.sql já carregados.
-- Uso:  psql -d <bd> -f sql/09_testes_subscricoes.sql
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

-- Helpers idênticos aos de sql/08_testes_fase3.sql (ficheiro à parte,
-- sessão própria: pg_temp não é partilhado entre psql -f diferentes).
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

\set QUIET on

-- ===================== FIXTURES (revertidas no ROLLBACK final) =====================

INSERT INTO users (id, name, email, role, active) VALUES
 (901, 'Teste Subscricoes',   'teste.subscricoes@example.test',  'client', TRUE),
 (902, 'Teste Sem Bloco',     'teste.sembloco@example.test',     'client', TRUE),
 (903, 'Teste Suspensa',      'teste.suspensa@example.test',     'client', TRUE);

INSERT INTO subscription_plans (id, name, monthly_price, cuts_per_month, billing_period, booking_window_days, allows_bulk_booking) VALUES
 (901, 'Plano Teste Mensal',     25.00, 2, 'monthly', 15, TRUE),
 (902, 'Plano Teste Sem Bloco',  25.00, 2, 'monthly', 15, FALSE);

-- Período amplo (6 meses no passado, sem fim) para cobrir qualquer mês
-- usado nos testes, seja qual for o dia em que esta bateria corra.
INSERT INTO subscriptions (id, user_id, subscription_plan_id, start_date, end_date, status) VALUES
 (901, 901, 901, (CURRENT_DATE - INTERVAL '6 months')::date, NULL, 'active'),
 (902, 902, 902, (CURRENT_DATE - INTERVAL '6 months')::date, NULL, 'active'),
 (905, 903, 901, (CURRENT_DATE - INTERVAL '6 months')::date, NULL, 'suspended');

-- ===================== D3 — QUOTA MENSAL (RN-S02, RN-S03) =====================

CALL pg_temp.t('RN-S02/S03', 'S01: 1.a e 2.a marcacao no mes, subscricao ativa',
  $q$INSERT INTO appointments (id, customer_id, barber_id, service_id, subscription_id, date, time, status)
     VALUES (901, 901, 2, 1, 901, (date_trunc('month', CURRENT_DATE))::date + 4,  '09:00', 'pending'),
            (902, 901, 3, 1, 901, (date_trunc('month', CURRENT_DATE))::date + 11, '09:00', 'pending')$q$,
  'aceite');

CALL pg_temp.t('RN-S02', 'S02: 3.a marcacao no mesmo mes',
  $q$INSERT INTO appointments (id, customer_id, barber_id, service_id, subscription_id, date, time, status)
     VALUES (903, 901, 2, 1, 901, (date_trunc('month', CURRENT_DATE))::date + 4,  '09:00', 'pending'),
            (904, 901, 3, 1, 901, (date_trunc('month', CURRENT_DATE))::date + 11, '09:00', 'pending'),
            (905, 901, 4, 1, 901, (date_trunc('month', CURRENT_DATE))::date + 18, '10:00', 'pending')$q$,
  'BQ001');

CALL pg_temp.t('RN05', 'S03: cancelar 1 marcacao e marcar outra no mesmo mes',
  $q$DO $do$
     BEGIN
       INSERT INTO appointments (id, customer_id, barber_id, service_id, subscription_id, date, time, status)
       VALUES (906, 901, 2, 1, 901, (date_trunc('month', CURRENT_DATE))::date + 4,  '09:00', 'pending'),
              (907, 901, 3, 1, 901, (date_trunc('month', CURRENT_DATE))::date + 11, '09:00', 'pending');
       UPDATE appointments SET status = 'cancelled' WHERE id = 907;
       INSERT INTO appointments (id, customer_id, barber_id, service_id, subscription_id, date, time, status)
       VALUES (908, 901, 4, 1, 901, (date_trunc('month', CURRENT_DATE))::date + 18, '10:00', 'pending');
     END
     $do$$q$,
  'aceite');

CALL pg_temp.t('RN-S03', 'S04: 2 marcacoes em cada um de dois meses diferentes (bloco)',
  $q$INSERT INTO appointments (id, customer_id, barber_id, service_id, subscription_id, booked_in_bulk, date, time, status)
     VALUES (909, 901, 2, 1, 901, TRUE, (date_trunc('month', CURRENT_DATE))::date + 4,                       '09:00', 'pending'),
            (910, 901, 3, 1, 901, TRUE, (date_trunc('month', CURRENT_DATE) + interval '1 month')::date + 4,  '09:00', 'pending')$q$,
  'aceite');

CALL pg_temp.t('RN-S03', 'S05: mes 2 usa a sua propria quota, nao a do mes 1 (2+2, bloco)',
  $q$INSERT INTO appointments (id, customer_id, barber_id, service_id, subscription_id, booked_in_bulk, date, time, status)
     VALUES (911, 901, 2, 1, 901, TRUE, (date_trunc('month', CURRENT_DATE))::date + 4,                        '09:00', 'pending'),
            (912, 901, 3, 1, 901, TRUE, (date_trunc('month', CURRENT_DATE))::date + 11,                       '09:00', 'pending'),
            (913, 901, 4, 1, 901, TRUE, (date_trunc('month', CURRENT_DATE) + interval '2 months')::date + 4,  '10:00', 'pending'),
            (914, 901, 2, 1, 901, TRUE, (date_trunc('month', CURRENT_DATE) + interval '2 months')::date + 11, '10:00', 'pending')$q$,
  'aceite');

CALL pg_temp.t('RN-S06', 'S06: marcacao antes de starts_on',
  $q$INSERT INTO appointments (customer_id, barber_id, service_id, subscription_id, date, time, status)
     VALUES (901, 2, 1, 901, (CURRENT_DATE - INTERVAL '6 months')::date - 10, '09:00', 'pending')$q$,
  'BQ003');

CALL pg_temp.t('RN-S06', 'S07: subscricao suspended',
  $q$INSERT INTO appointments (customer_id, barber_id, service_id, subscription_id, date, time, status)
     VALUES (903, 2, 1, 905, (date_trunc('month', CURRENT_DATE))::date + 4, '09:00', 'pending')$q$,
  'BQ002');

-- ===================== D1 — JANELA DE MARCACAO =====================

CALL pg_temp.t('D1-janela', 'S08: janela fechada (mes daqui a 3 meses, booked_in_bulk=FALSE)',
  $q$INSERT INTO appointments (customer_id, barber_id, service_id, subscription_id, date, time, status)
     VALUES (901, 2, 1, 901, (date_trunc('month', CURRENT_DATE) + interval '3 months')::date + 4, '09:00', 'pending')$q$,
  'BQ006');

CALL pg_temp.t('D1-janela', 'S09: janela aberta (mes corrente)',
  $q$INSERT INTO appointments (customer_id, barber_id, service_id, subscription_id, date, time, status)
     VALUES (901, 2, 1, 901, (date_trunc('month', CURRENT_DATE))::date + 4, '09:00', 'pending')$q$,
  'aceite');

-- ===================== D2 — MARCACAO EM BLOCO =====================

CALL pg_temp.t('D2-bloco', 'S10: bloco fora da janela com booked_in_bulk=TRUE',
  $q$INSERT INTO appointments (customer_id, barber_id, service_id, subscription_id, booked_in_bulk, date, time, status)
     VALUES (901, 2, 1, 901, TRUE, (date_trunc('month', CURRENT_DATE) + interval '3 months')::date + 4, '09:00', 'pending')$q$,
  'aceite');

CALL pg_temp.t('D2-bloco', 'S11: bloco com plano allows_bulk_booking=FALSE',
  $q$INSERT INTO appointments (customer_id, barber_id, service_id, subscription_id, booked_in_bulk, date, time, status)
     VALUES (902, 2, 1, 902, TRUE, (date_trunc('month', CURRENT_DATE))::date + 4, '09:00', 'pending')$q$,
  'BQ007');

CALL pg_temp.t('D2-bloco', 'S12: bloco que excede a quota do mes',
  $q$INSERT INTO appointments (id, customer_id, barber_id, service_id, subscription_id, booked_in_bulk, date, time, status)
     VALUES (915, 901, 2, 1, 901, TRUE, (date_trunc('month', CURRENT_DATE) + interval '3 months')::date + 4,  '09:00', 'pending'),
            (916, 901, 3, 1, 901, TRUE, (date_trunc('month', CURRENT_DATE) + interval '3 months')::date + 11, '09:00', 'pending'),
            (917, 901, 4, 1, 901, TRUE, (date_trunc('month', CURRENT_DATE) + interval '3 months')::date + 18, '10:00', 'pending')$q$,
  'BQ001');

-- ===================== RN-S04 — QUALQUER BARBEIRO HABILITADO =====================

CALL pg_temp.t('RN-S04', 'S13: qualquer barbeiro habilitado (2 barbeiros diferentes no mesmo mes)',
  $q$INSERT INTO appointments (id, customer_id, barber_id, service_id, subscription_id, date, time, status)
     VALUES (918, 901, 2, 1, 901, (date_trunc('month', CURRENT_DATE))::date + 4,  '11:00', 'pending'),
            (919, 901, 4, 1, 901, (date_trunc('month', CURRENT_DATE))::date + 11, '11:00', 'pending')$q$,
  'aceite');

CALL pg_temp.t('RN-S04', 'S14: barbeiro nao habilitado para o servico (Tiago sem Aparar barba)',
  $q$INSERT INTO appointments (customer_id, barber_id, service_id, subscription_id, date, time, status)
     VALUES (901, 2, 4, 901, (date_trunc('month', CURRENT_DATE))::date + 4, '09:00', 'pending')$q$,
  '23503 fk_appointments_barber_service');

-- ===================== RN-S07 — UMA SO SUBSCRICAO VIVA =====================

CALL pg_temp.t('RN-S07', 'S15: segunda subscricao viva do mesmo cliente',
  $q$INSERT INTO subscriptions (user_id, subscription_plan_id, start_date, status)
     VALUES (901, 901, CURRENT_DATE, 'pending_payment')$q$,
  '23505 uq_subscriptions_one_live_per_user');

-- ===================== RN-S01 / RN-S08 — CHECKS DO MODELO =====================

CALL pg_temp.t('RN-S01', 'S16: billing_period invalido',
  $q$INSERT INTO subscription_plans (name, monthly_price, cuts_per_month, billing_period)
     VALUES ('Plano Teste Invalido', 10, 2, 'weekly')$q$,
  '23514 ck_plans_billing_period');

CALL pg_temp.t('RN-S08', 'S17: pagamento com subscription_id e appointment_id',
  $q$INSERT INTO payments (appointment_id, subscription_id, amount, method)
     VALUES (1, 901, 10, 'card')$q$,
  '23514 ck_payments_single_origin');

-- ===================== RN-S02 — QUOTA LIDA DO PLANO, NAO FIXA =====================

CALL pg_temp.t('RN-S02', 'S18: alterar cuts_per_month do plano para 3 permite a 3.a marcacao',
  $q$DO $do$
     BEGIN
       UPDATE subscription_plans SET cuts_per_month = 3 WHERE id = 901;
       INSERT INTO appointments (id, customer_id, barber_id, service_id, subscription_id, date, time, status)
       VALUES (920, 901, 2, 1, 901, (date_trunc('month', CURRENT_DATE))::date + 4,  '09:00', 'pending'),
              (921, 901, 3, 1, 901, (date_trunc('month', CURRENT_DATE))::date + 11, '09:00', 'pending'),
              (922, 901, 4, 1, 901, (date_trunc('month', CURRENT_DATE))::date + 18, '10:00', 'pending');
     END
     $do$$q$,
  'aceite');

-- ===================== RBAC — SUBSCRICOES (06_roles.sql) =====================

CALL pg_temp.t_role('RBAC-cliente-sub', 'S19a: cliente le o catalogo de planos (aceite)',
  'cliente_role',
  $q$SELECT 1 FROM subscription_plans LIMIT 1$q$,
  'aceite');

CALL pg_temp.t_role('RBAC-cliente-sub', 'S19b: cliente tenta apagar uma subscricao (recusado)',
  'cliente_role',
  $q$DELETE FROM subscriptions WHERE id = 901$q$,
  '42501');

CALL pg_temp.t_role('RBAC-cliente-sub', 'S19c: cliente tenta alterar o preco de um plano (recusado)',
  'cliente_role',
  $q$UPDATE subscription_plans SET monthly_price = monthly_price + 1 WHERE id = 901$q$,
  '42501');

CALL pg_temp.t_role('RBAC-gestor-sub', 'S20a: gestor consulta subscricoes (aceite, SELECT em tudo)',
  'gestor_role',
  $q$SELECT 1 FROM subscriptions LIMIT 1$q$,
  'aceite');

CALL pg_temp.t_role('RBAC-barbeiro-sub', 'S20b: barbeiro nao le o catalogo de planos (recusado)',
  'barbeiro_role',
  $q$SELECT 1 FROM subscription_plans LIMIT 1$q$,
  '42501');

-- ===================== CONFIRMAR/CONCLUIR DEPOIS DE SUSPENDER =====================

CALL pg_temp.t('RN05', 'S21a: confirmar marcacao coberta depois de a subscricao ser suspensa (aceite)',
  $q$DO $do$
     BEGIN
       INSERT INTO appointments (id, customer_id, barber_id, service_id, subscription_id, date, time, status)
       VALUES (931, 901, 2, 1, 901, (date_trunc('month', CURRENT_DATE))::date + 4, '09:00', 'pending');
       UPDATE subscriptions SET status = 'suspended' WHERE id = 901;
       UPDATE appointments SET status = 'confirmed' WHERE id = 931;
       UPDATE appointments SET status = 'completed' WHERE id = 931;
     END
     $do$$q$,
  'aceite');

CALL pg_temp.t('RN05', 'S21b: reabrir marcacao cancelada com subscricao suspensa (recusado)',
  $q$DO $do$
     BEGIN
       INSERT INTO appointments (id, customer_id, barber_id, service_id, subscription_id, date, time, status)
       VALUES (932, 901, 2, 1, 901, (date_trunc('month', CURRENT_DATE))::date + 4, '09:00', 'pending');
       UPDATE appointments SET status = 'cancelled' WHERE id = 932;
       UPDATE subscriptions SET status = 'suspended' WHERE id = 901;
       UPDATE appointments SET status = 'pending' WHERE id = 932;
     END
     $do$$q$,
  'BQ002');

\set QUIET off

SELECT n, regra, teste, esperado, observado, CASE WHEN ok THEN 'PASSOU' ELSE 'FALHOU' END AS resultado
FROM res ORDER BY n;

SELECT count(*) AS total, count(*) FILTER (WHERE ok) AS passaram, count(*) FILTER (WHERE NOT ok) AS falharam
FROM res;

ROLLBACK;
