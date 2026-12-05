-- Tarefa 7, passo 2: EXPLAIN (ANALYZE, BUFFERS) a Q01-Q10 SEM nenhum
-- índice novo, para ver qual é realmente lenta (não à partida).
-- Uso: psql -d barbearia_perf -f 01_explain_sem_indices.sql
\set hoje            '2026-10-31'
\set min_avaliacoes   2
\set trimestre_ini   '2026-07-01'
\set trimestre_fim   '2026-10-01'
\set mes_transato_ini '2026-09-01'
\set mes_transato_fim '2026-10-01'
\set mes_corrente_ini '2026-10-01'
\set mes_corrente_fim '2026-11-01'
\set ano_ini          '2025-11-01'
\set ano_fim          '2026-10-31'
\set barbeiro_dia_id  2
\set barbeiro_dia     '2026-10-31'
\set semana_ini       '2026-10-26'
\set semana_fim       '2026-11-02'

\echo '================= Q01 (NI01) =================' 
EXPLAIN (ANALYZE, BUFFERS)
SELECT u.id, u.name AS barbeiro, round(avg(r.rating), 2) AS media, count(*) AS n_avaliacoes, count(r.comment) AS n_comentarios
FROM reviews r JOIN users u ON u.id = r.barber_id
WHERE r.barber_id IS NOT NULL
  AND r.created_at >= TIMESTAMP :'trimestre_ini' AND r.created_at < TIMESTAMP :'trimestre_fim'
GROUP BY u.id, u.name HAVING count(*) >= :min_avaliacoes
ORDER BY media DESC, n_avaliacoes DESC, u.name;

\echo '================= Q02 (NI02) ================='
EXPLAIN (ANALYZE, BUFFERS)
SELECT u.id, u.name AS barbeiro, count(*) AS servicos_concluidos, round(sum(s.duration_minutes)/60.0,2) AS horas_trabalhadas
FROM appointments a JOIN users u ON u.id=a.barber_id JOIN services s ON s.id=a.service_id
WHERE a.status='completed' AND a.date >= DATE :'mes_transato_ini' AND a.date < DATE :'mes_transato_fim'
GROUP BY u.id, u.name ORDER BY horas_trabalhadas DESC, u.name;

\echo '================= Q03 (NI03) ================='
EXPLAIN (ANALYZE, BUFFERS)
WITH adesoes AS (
    SELECT p.id, p.name, count(*) AS adesoes_ativas
    FROM subscriptions s JOIN subscription_plans p ON p.id=s.subscription_plan_id
    WHERE s.status='active' GROUP BY p.id, p.name
)
SELECT a.name, a.adesoes_ativas, (SELECT count(*) FROM subscriptions WHERE status='active') AS total,
       (a.adesoes_ativas = (SELECT max(adesoes_ativas) FROM adesoes)) AS e_o_mais_aderido
FROM adesoes a ORDER BY a.adesoes_ativas DESC, a.name;

\echo '================= Q04 (NI04) ================='
EXPLAIN (ANALYZE, BUFFERS)
SELECT c.id, c.name, p.name, p.cuts_per_month, count(a.id), p.cuts_per_month - count(a.id)
FROM subscriptions s JOIN users c ON c.id=s.user_id JOIN subscription_plans p ON p.id=s.subscription_plan_id
LEFT JOIN appointments a ON a.subscription_id=s.id AND a.status<>'cancelled'
                         AND a.date >= DATE :'mes_corrente_ini' AND a.date < DATE :'mes_corrente_fim'
WHERE s.status='active' GROUP BY c.id, c.name, p.name, p.cuts_per_month ORDER BY 6, c.name;

\echo '================= Q05 (NI05) ================='
EXPLAIN (ANALYZE, BUFFERS)
SELECT CASE WHEN appointment_id IS NOT NULL THEN 'avulso' ELSE 'mensalidade' END AS origem,
       count(*), sum(amount)
FROM payments
WHERE status='paid' AND paid_at >= TIMESTAMP :'mes_transato_ini' AND paid_at < TIMESTAMP :'mes_transato_fim'
GROUP BY (appointment_id IS NOT NULL) ORDER BY origem;

\echo '================= Q06 (NI06) ================='
EXPLAIN (ANALYZE, BUFFERS)
SELECT s.category, s.name, count(*)
FROM appointments a JOIN services s ON s.id=a.service_id
WHERE a.status<>'cancelled' AND a.date >= DATE :'ano_ini' AND a.date <= DATE :'ano_fim'
GROUP BY s.category, s.id, s.name ORDER BY s.category, 3 DESC, s.name;

\echo '================= Q07 (NI07) ================='
EXPLAIN (ANALYZE, BUFFERS)
SELECT b.name, a.time, COALESCE(c.name, a.walk_in_name || ' (sem conta)'), s.name
FROM appointments a JOIN users b ON b.id=a.barber_id JOIN services s ON s.id=a.service_id
LEFT JOIN users c ON c.id=a.customer_id
WHERE a.status='pending' AND a.date = DATE :'hoje'
ORDER BY b.name, a.time;

\echo '================= Q08 (NI08) ================='
EXPLAIN (ANALYZE, BUFFERS)
SELECT to_char(date_trunc('month', date), 'YYYY-MM'), count(*),
       count(*) FILTER (WHERE status='cancelled'),
       round(100.0*count(*) FILTER (WHERE status='cancelled')/count(*),1)
FROM appointments GROUP BY date_trunc('month', date) ORDER BY 1;

\echo '================= Q09 (NI09) ================='
EXPLAIN (ANALYZE, BUFFERS)
WITH slots AS (
    SELECT (wh.start_time + (p.n * interval '30 minutes'))::time AS hora
    FROM working_hours wh
    CROSS JOIN LATERAL generate_series(0, floor(extract(epoch FROM (wh.end_time-wh.start_time))/1800)::int - 1) AS p(n)
    WHERE wh.user_id = :barbeiro_dia_id AND wh.day_of_week = extract(isodow FROM DATE :'barbeiro_dia')
)
SELECT DATE :'barbeiro_dia', :barbeiro_dia_id, sl.hora
FROM slots sl
WHERE NOT EXISTS (SELECT 1 FROM appointments a WHERE a.barber_id=:barbeiro_dia_id AND a.date=DATE :'barbeiro_dia' AND a.time=sl.hora AND a.status<>'cancelled')
  AND NOT EXISTS (SELECT 1 FROM schedule_blocks b WHERE b.user_id=:barbeiro_dia_id AND b.date=DATE :'barbeiro_dia' AND (b.all_day OR (sl.hora>=b.start_time AND sl.hora<b.end_time)))
ORDER BY sl.hora;

\echo '================= Q10 (NI10) ================='
EXPLAIN (ANALYZE, BUFFERS)
WITH dias_semana AS (
    SELECT d::date AS dia, extract(isodow FROM d)::smallint AS dow
    FROM generate_series(DATE :'semana_ini', DATE :'semana_fim' - 1, interval '1 day') AS d
),
horas_horario AS (
    SELECT wh.user_id AS barbeiro_id, sum(extract(epoch FROM (wh.end_time-wh.start_time))/3600.0) AS horas_horario
    FROM working_hours wh JOIN dias_semana ds ON ds.dow=wh.day_of_week GROUP BY wh.user_id
),
horas_marcadas AS (
    SELECT a.barber_id AS barbeiro_id, sum(s.duration_minutes)/60.0 AS horas_marcadas
    FROM appointments a JOIN services s ON s.id=a.service_id
    WHERE a.status<>'cancelled' AND a.date>=DATE :'semana_ini' AND a.date<DATE :'semana_fim'
    GROUP BY a.barber_id
)
SELECT b.id, b.name, round(coalesce(hh.horas_horario,0),2), round(coalesce(hm.horas_marcadas,0),2),
       round(100.0*coalesce(hm.horas_marcadas,0)/NULLIF(hh.horas_horario,0),1)
FROM users b LEFT JOIN horas_horario hh ON hh.barbeiro_id=b.id LEFT JOIN horas_marcadas hm ON hm.barbeiro_id=b.id
WHERE b.role='barber' ORDER BY 5 DESC NULLS LAST, b.name;
