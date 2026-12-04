-- C1 — Sessão C (observador): tira uma fotografia de pg_locks /
-- pg_stat_activity a meio da experiência (quando B já deve estar bloqueada).
\timing off
SELECT pg_sleep(2);
\echo '--- pg_stat_activity (sessoes A e B) ---'
SELECT pid, state, wait_event_type, wait_event, left(query, 70) AS query
FROM pg_stat_activity
WHERE application_name = 'psql' AND pid <> pg_backend_pid()
ORDER BY pid;
\echo '--- pg_locks nao concedidos (granted=false) ---'
SELECT l.pid, l.locktype, l.mode, l.granted, c.relname
FROM pg_locks l LEFT JOIN pg_class c ON c.oid = l.relation
WHERE NOT l.granted;
