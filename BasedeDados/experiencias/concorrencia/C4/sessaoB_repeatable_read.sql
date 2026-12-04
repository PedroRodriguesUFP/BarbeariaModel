-- C4 — Sessão B em REPEATABLE READ: mesma tentativa; espera-se
-- "could not serialize access due to concurrent update" (40001).
\timing on
SELECT pg_sleep(1);
\echo '[B] BEGIN ISOLATION LEVEL REPEATABLE READ'
BEGIN ISOLATION LEVEL REPEATABLE READ;
\echo '[B] UPDATE marcacao 25 -> cancelled (bloqueia ate A terminar)'
UPDATE appointments SET status = 'cancelled' WHERE id = 25 RETURNING id, status;
\echo '[B] COMMIT'
COMMIT;
\echo '[B] fim'
