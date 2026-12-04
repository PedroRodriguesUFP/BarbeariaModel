-- =====================================================================
-- T4 (opcional) — SAVEPOINT: rollback parcial dentro de uma transação
-- Tarefa 5 (enunciado 7.5). Ver docs/fase3/04-transacoes.md.
--
-- Objetivo: ao contrário de T1 (onde o erro aborta a transação
-- inteira), um SAVEPOINT permite desfazer só o passo que falhou e
-- continuar a mesma transação até ao fim com COMMIT.
--
-- Estado inicial: cliente 11 (Diogo Rocha) sem marcação em
-- 2026-12-12; barbeiro 2 sem marcação às 10:00 nesse dia.
--
-- Uso:  psql -d barbearia_fase3_tx -f T4_savepoint_rollback_parcial.sql
-- =====================================================================
\set ON_ERROR_STOP off
\pset pager off

\echo '=== ESTADO INICIAL ==='
SELECT count(*) AS marcacoes_antes FROM appointments;

BEGIN;

-- Passo A (válido): Diogo Rocha marca com o barbeiro 2.
INSERT INTO appointments (customer_id, barber_id, service_id, date, time, status)
VALUES (11, 2, 1, '2026-12-12', '10:00', 'pending')
RETURNING id AS marcacao_a_id \gset
\echo 'Passo A inserido (válido), id = ' :marcacao_a_id

SAVEPOINT antes_do_passo_b;

-- Passo B (inválido de propósito): o barbeiro Tiago Costa (id 2) a
-- marcar consigo próprio — viola ck_appointments_customer_not_barber.
INSERT INTO appointments (customer_id, barber_id, service_id, date, time, status)
VALUES (2, 2, 1, '2026-12-12', '11:00', 'pending');

\echo 'Passo B falhou (esperado) — a transação NÃO fica abortada graças ao SAVEPOINT'
ROLLBACK TO SAVEPOINT antes_do_passo_b;

-- A transação continua viva: o passo A continua lá, por isso dá para
-- prosseguir e registar o pagamento do passo A.
INSERT INTO payments (appointment_id, amount, method, status, paid_at)
VALUES (:marcacao_a_id, 12.00, 'mbway', 'paid', now())
RETURNING id AS pagamento_a_id \gset
\echo 'Pagamento do passo A inserido, id = ' :pagamento_a_id

COMMIT;

\echo ''
\echo '=== ESTADO FINAL: o passo A e o pagamento ficam; o passo B nunca existiu ==='
SELECT count(*) AS marcacoes_depois FROM appointments;
SELECT * FROM appointments WHERE id = :marcacao_a_id;
SELECT count(*) AS pagamentos_do_passo_a FROM payments WHERE appointment_id = :marcacao_a_id;
SELECT count(*) AS marcacao_b_existe FROM appointments WHERE customer_id = 2 AND barber_id = 2 AND date = '2026-12-12';
