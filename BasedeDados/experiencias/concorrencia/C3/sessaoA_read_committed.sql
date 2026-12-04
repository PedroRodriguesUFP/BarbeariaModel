-- C3 — Sessão A em READ COMMITTED (omissão do PostgreSQL): lê o nº de
-- marcações pendentes hoje, duas vezes, com o commit de B a meio.
\timing on
\echo '[A] BEGIN (READ COMMITTED)'
BEGIN;
\echo '[A] 1a leitura (Q07-like): pendentes hoje'
SELECT count(*) AS pendentes_1a_leitura FROM appointments WHERE status='pending' AND date='2026-10-31';
SELECT pg_sleep(2);
\echo '[A] 2a leitura, depois de B confirmar uma marcacao e dar commit'
SELECT count(*) AS pendentes_2a_leitura FROM appointments WHERE status='pending' AND date='2026-10-31';
COMMIT;
\echo '[A] fim'
