-- C1 — Sessão B: tenta o MESMO slot ~1s depois de A (fica bloqueada).
\timing on
SELECT pg_sleep(1);
\echo '[B] BEGIN'
BEGIN;
\echo '[B] INSERT no MESMO slot (cliente 7) -- bloqueia aqui ate A terminar'
INSERT INTO appointments (customer_id, barber_id, service_id, date, time, status)
VALUES (7, 2, 1, '2026-12-15', '10:00', 'pending');
\echo '[B] o INSERT acima so devolve controlo depois de A terminar (COMMIT/ROLLBACK)'
ROLLBACK;
\echo '[B] fim'
