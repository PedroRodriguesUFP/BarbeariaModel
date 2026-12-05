\set mes_transato_ini '2026-09-01'
\set mes_transato_fim '2026-10-01'
\timing on
\echo '--- Execucao 1 ---'
EXPLAIN (ANALYZE, BUFFERS)
SELECT CASE WHEN appointment_id IS NOT NULL THEN 'avulso' ELSE 'mensalidade' END AS origem, count(*), sum(amount)
FROM payments
WHERE status='paid' AND paid_at >= TIMESTAMP :'mes_transato_ini' AND paid_at < TIMESTAMP :'mes_transato_fim'
GROUP BY (appointment_id IS NOT NULL) ORDER BY origem;
\echo '--- Execucao 2 ---'
EXPLAIN (ANALYZE, BUFFERS)
SELECT CASE WHEN appointment_id IS NOT NULL THEN 'avulso' ELSE 'mensalidade' END AS origem, count(*), sum(amount)
FROM payments
WHERE status='paid' AND paid_at >= TIMESTAMP :'mes_transato_ini' AND paid_at < TIMESTAMP :'mes_transato_fim'
GROUP BY (appointment_id IS NOT NULL) ORDER BY origem;
\echo '--- Execucao 3 ---'
EXPLAIN (ANALYZE, BUFFERS)
SELECT CASE WHEN appointment_id IS NOT NULL THEN 'avulso' ELSE 'mensalidade' END AS origem, count(*), sum(amount)
FROM payments
WHERE status='paid' AND paid_at >= TIMESTAMP :'mes_transato_ini' AND paid_at < TIMESTAMP :'mes_transato_fim'
GROUP BY (appointment_id IS NOT NULL) ORDER BY origem;
