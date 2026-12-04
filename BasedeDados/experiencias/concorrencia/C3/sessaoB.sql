-- C3 — Sessão B: confirma uma marcação pendente de hoje, a meio da
-- experiência de A (marcação 26: barbeiro 2, hoje, pending -> confirmed).
\timing on
SELECT pg_sleep(1);
\echo '[B] BEGIN'
BEGIN;
\echo '[B] confirma a marcacao 26'
UPDATE appointments SET status = 'confirmed' WHERE id = 26 RETURNING id, status;
\echo '[B] COMMIT'
COMMIT;
\echo '[B] fim'
