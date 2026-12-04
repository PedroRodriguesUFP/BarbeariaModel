-- C4 — Sessão B em READ COMMITTED: tenta atualizar a MESMA linha ~1s
-- depois de A (fica bloqueada; depois aplica sobre o valor já committed de A).
\timing on
SELECT pg_sleep(1);
\echo '[B] BEGIN (READ COMMITTED)'
BEGIN;
\echo '[B] UPDATE marcacao 25 -> cancelled (bloqueia ate A terminar)'
UPDATE appointments SET status = 'cancelled' WHERE id = 25 RETURNING id, status;
\echo '[B] COMMIT'
COMMIT;
\echo '[B] fim'
