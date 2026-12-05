\timing on
\echo '--- Q08 ANTES (sem indice em appointments.date) ---'
EXPLAIN (ANALYZE, BUFFERS)
SELECT to_char(date_trunc('month', date), 'YYYY-MM') AS mes, count(*),
       count(*) FILTER (WHERE status='cancelled'),
       round(100.0*count(*) FILTER (WHERE status='cancelled')/count(*),1)
FROM appointments GROUP BY date_trunc('month', date) ORDER BY 1;
