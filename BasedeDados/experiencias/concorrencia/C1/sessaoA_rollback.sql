-- C1 (variante) — Sessão A: marca o slot e desiste (ROLLBACK).
\timing on
\echo '[A] BEGIN'
BEGIN;
\echo '[A] INSERT marcacao barbeiro 2, 2026-12-15 10:00 (cliente 6)'
INSERT INTO appointments (customer_id, barber_id, service_id, date, time, status)
VALUES (6, 2, 1, '2026-12-15', '10:00', 'pending') RETURNING id, customer_id, barber_id, date, time;
\echo '[A] a segurar a transacao (pg_sleep 4s) antes de decidir'
SELECT pg_sleep(4);
\echo '[A] ROLLBACK (desiste da marcacao)'
ROLLBACK;
\echo '[A] fim'
