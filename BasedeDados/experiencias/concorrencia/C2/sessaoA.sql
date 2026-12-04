-- C2 — Sessão A: tenta marcar o ÚLTIMO corte da quota da subscrição 7.
\timing on
\echo '[A] BEGIN'
BEGIN;
\echo '[A] INSERT marcacao coberta pela subscricao 7 (barbeiro 2, 2026-12-20 09:00)'
INSERT INTO appointments (customer_id, barber_id, service_id, subscription_id, date, time, status)
VALUES (12, 2, 1, 7, '2026-12-20', '09:00', 'pending');
\echo '[A] a segurar a transacao (pg_sleep 3s) antes do COMMIT'
SELECT pg_sleep(3);
\echo '[A] COMMIT'
COMMIT;
\echo '[A] fim'
