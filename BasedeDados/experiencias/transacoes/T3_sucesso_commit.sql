-- =====================================================================
-- T3 — Caso com sucesso (COMMIT), para contraste com T1 e T2
-- Tarefa 5 (enunciado 7.5). Ver docs/fase3/04-transacoes.md.
--
-- Objetivo: a mesma unidade "marcação + pagamento" de T1, mas com os
-- dois passos válidos: COMMIT, e os dois ficam gravados.
--
-- Estado inicial: cliente 9 (Sofia Almeida), barbeiro 4, serviço 4
-- (par habilitado em service_user), sem marcação em 2026-12-11 às
-- 11:00 para o barbeiro 4.
--
-- Uso:  psql -d barbearia_fase3_tx -f T3_sucesso_commit.sql
-- =====================================================================
\set ON_ERROR_STOP on
\pset pager off

\echo '=== ESTADO INICIAL ==='
SELECT count(*) AS marcacoes_antes FROM appointments;
SELECT count(*) AS pagamentos_antes FROM payments;

\echo ''
\echo '=== TRANSAÇÃO: marcação + pagamento válidos ==='
BEGIN;
INSERT INTO appointments (customer_id, barber_id, service_id, date, time, status)
VALUES (9, 4, 4, '2026-12-11', '11:00', 'confirmed')
RETURNING id AS marcacao_id \gset
\echo 'Marcação inserida, id = ' :marcacao_id
INSERT INTO payments (appointment_id, amount, method, status, paid_at)
VALUES (:marcacao_id, 10.00, 'cash', 'paid', now())
RETURNING id AS pagamento_id \gset
\echo 'Pagamento inserido, id = ' :pagamento_id
COMMIT;

\echo ''
\echo '=== ESTADO FINAL (os dois ficam gravados) ==='
SELECT count(*) AS marcacoes_depois FROM appointments;
SELECT count(*) AS pagamentos_depois FROM payments;
SELECT a.id, a.date, a.time, a.status, p.id AS pagamento_id, p.amount, p.status AS estado_pagamento
FROM appointments a JOIN payments p ON p.appointment_id = a.id
WHERE a.id = :marcacao_id;
