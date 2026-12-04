-- C3 — Sessão A em REPEATABLE READ: a mesma experiência, isolamento mais forte.
\timing on
\echo '[A] BEGIN ISOLATION LEVEL REPEATABLE READ'
BEGIN ISOLATION LEVEL REPEATABLE READ;
\echo '[A] 1a leitura (Q07-like): pendentes hoje'
SELECT count(*) AS pendentes_1a_leitura FROM appointments WHERE status='pending' AND date='2026-10-31';
SELECT pg_sleep(2);
\echo '[A] 2a leitura, depois de B confirmar uma marcacao e dar commit'
SELECT count(*) AS pendentes_2a_leitura FROM appointments WHERE status='pending' AND date='2026-10-31';
COMMIT;
\echo '[A] fim'
