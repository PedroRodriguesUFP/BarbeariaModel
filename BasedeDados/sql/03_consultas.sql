-- =====================================================================
-- BarbeariaModel — BDAD 2026/27 (UFP) — Fase 3 (v3.0)
-- 03_consultas.sql — NI01..NI10 (Q01..Q10). NI01-NI08 vêm da Fase 2;
-- NI09-NI10 são acrescentadas na Fase 3 (ver docs/fase1.md §2.4 e
-- docs/fase3/01-consultas.md).
--
-- Datas parametrizadas com \set (psql), para a mesma consulta correr
-- tanto sobre os dados do seed (02_seed.sql, "hoje" = 2026-10-31) como
-- sobre os dados sintéticos da Tarefa 7 (basta mudar os \set).
-- Uso:  psql -d <bd> -f sql/03_consultas.sql
-- =====================================================================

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

-- ---------------------------------------------------------------------
-- Q01 (NI01) — Barbeiros mais bem avaliados no último trimestre:
-- média, nº de avaliações e nº de comentários.
-- HAVING COUNT(*) >= :min_avaliacoes: um barbeiro com uma única
-- avaliação de 5 estrelas não deve liderar o ranking frente a quem tem
-- dezenas de avaliações — exige um mínimo de avaliações para entrar.
-- ---------------------------------------------------------------------
SELECT u.id,
       u.name                          AS barbeiro,
       round(avg(r.rating), 2)         AS media,
       count(*)                        AS n_avaliacoes,
       count(r.comment)                AS n_comentarios
FROM reviews r
JOIN users u ON u.id = r.barber_id
WHERE r.barber_id IS NOT NULL
  AND r.created_at >= TIMESTAMP :'trimestre_ini' AND r.created_at < TIMESTAMP :'trimestre_fim'
GROUP BY u.id, u.name
HAVING count(*) >= :min_avaliacoes
ORDER BY media DESC, n_avaliacoes DESC, u.name;

-- ---------------------------------------------------------------------
-- Q02 (NI02) — Serviços concluídos e horas trabalhadas por barbeiro no
-- mês transato. Horas = soma das durações dos serviços concluídos.
-- ---------------------------------------------------------------------
SELECT u.id,
       u.name                                   AS barbeiro,
       count(*)                                 AS servicos_concluidos,
       round(sum(s.duration_minutes) / 60.0, 2) AS horas_trabalhadas
FROM appointments a
JOIN users    u ON u.id = a.barber_id
JOIN services s ON s.id = a.service_id
WHERE a.status = 'completed'
  AND a.date >= DATE :'mes_transato_ini' AND a.date < DATE :'mes_transato_fim'
GROUP BY u.id, u.name
ORDER BY horas_trabalhadas DESC, u.name;

-- ---------------------------------------------------------------------
-- Q03 (NI03) — Clientes com subscrição ativa e plano(s) com mais adesões.
-- CTE + subconsulta "= (SELECT MAX(...))" em vez de ORDER BY ... LIMIT 1:
-- se dois planos empatarem no topo, os dois aparecem (um LIMIT 1
-- esconderia o empate, que é informação relevante para o gestor).
-- ---------------------------------------------------------------------
WITH adesoes AS (
    SELECT p.id, p.name, count(*) AS adesoes_ativas
    FROM subscriptions s
    JOIN subscription_plans p ON p.id = s.subscription_plan_id
    WHERE s.status = 'active'
    GROUP BY p.id, p.name
)
SELECT a.name                                                      AS plano,
       a.adesoes_ativas,
       (SELECT count(*) FROM subscriptions WHERE status = 'active') AS total_subscricoes_ativas,
       (a.adesoes_ativas = (SELECT max(adesoes_ativas) FROM adesoes)) AS e_o_mais_aderido
FROM adesoes a
ORDER BY a.adesoes_ativas DESC, a.name;

-- ---------------------------------------------------------------------
-- Q04 (NI04) — Saldo de cortes no mês corrente por cliente com
-- subscrição ativa (RN05). Marcações canceladas não consomem quota.
-- O LEFT JOIN mantém clientes sem marcações no mês (saldo = quota inteira).
-- ---------------------------------------------------------------------
SELECT c.id,
       c.name                              AS cliente,
       p.name                              AS plano,
       p.cuts_per_month                    AS quota,
       count(a.id)                         AS cortes_usados,
       p.cuts_per_month - count(a.id)      AS cortes_disponiveis
FROM subscriptions s
JOIN users c               ON c.id = s.user_id
JOIN subscription_plans p  ON p.id = s.subscription_plan_id
LEFT JOIN appointments a   ON a.subscription_id = s.id
                          AND a.status <> 'cancelled'
                          AND a.date >= DATE :'mes_corrente_ini' AND a.date < DATE :'mes_corrente_fim'
WHERE s.status = 'active'
GROUP BY c.id, c.name, p.name, p.cuts_per_month
ORDER BY cortes_disponiveis, c.name;

-- ---------------------------------------------------------------------
-- Q05 (NI05) — Receita de serviços avulsos vs mensalidades no mês
-- transato. Só pagamentos com estado 'paid' contam como receita.
-- ---------------------------------------------------------------------
SELECT CASE WHEN appointment_id IS NOT NULL THEN 'avulso' ELSE 'mensalidade' END AS origem,
       count(*)      AS n_pagamentos,
       sum(amount)   AS receita
FROM payments
WHERE status = 'paid'
  AND paid_at >= TIMESTAMP :'mes_transato_ini' AND paid_at < TIMESTAMP :'mes_transato_fim'
GROUP BY (appointment_id IS NOT NULL)
ORDER BY origem;

-- ---------------------------------------------------------------------
-- Q06 (NI06) — Serviços mais requisitados por categoria no último ano
-- (marcações não canceladas).
-- ---------------------------------------------------------------------
SELECT s.category                AS categoria,
       s.name                    AS servico,
       count(*)                  AS n_requisicoes
FROM appointments a
JOIN services s ON s.id = a.service_id
WHERE a.status <> 'cancelled'
  AND a.date >= DATE :'ano_ini' AND a.date <= DATE :'ano_fim'
GROUP BY s.category, s.id, s.name
ORDER BY s.category, n_requisicoes DESC, s.name;

-- ---------------------------------------------------------------------
-- Q07 (NI07) — Agenda pendente de confirmação para hoje, por barbeiro e
-- hora. Clientes walk-in aparecem com o nome indicado.
-- ---------------------------------------------------------------------
SELECT b.name                                        AS barbeiro,
       a.time                                        AS hora,
       COALESCE(c.name, a.walk_in_name || ' (sem conta)') AS cliente,
       s.name                                        AS servico
FROM appointments a
JOIN users    b ON b.id = a.barber_id
JOIN services s ON s.id = a.service_id
LEFT JOIN users c ON c.id = a.customer_id
WHERE a.status = 'pending'
  AND a.date = DATE :'hoje'
ORDER BY b.name, a.time;

-- ---------------------------------------------------------------------
-- Q08 (NI08) — Taxa de cancelamento por mês: nº absoluto e percentagem.
-- ---------------------------------------------------------------------
SELECT to_char(date_trunc('month', date), 'YYYY-MM')              AS mes,
       count(*)                                                    AS total_marcacoes,
       count(*) FILTER (WHERE status = 'cancelled')                AS canceladas,
       round(100.0 * count(*) FILTER (WHERE status = 'cancelled')
                   / count(*), 1)                                  AS taxa_cancelamento_pct
FROM appointments
GROUP BY date_trunc('month', date)
ORDER BY mes;

-- ---------------------------------------------------------------------
-- Q09 (NI09, nova na v3.0) — Horários livres de um barbeiro num dia.
-- "O cliente consulta a disponibilidade" (ator Cliente, §2.3 da fase1.md):
-- é a consulta central de qualquer sistema de marcações, mas a Fase 2
-- nunca a implementou.
-- Gera os slots a partir de working_hours (passo de 30 min — o grão das
-- marcações no seed), exclui os ocupados por marcações não canceladas
-- e os cobertos por bloqueios de agenda, ambos com NOT EXISTS (não há
-- contagem a fazer, só "não existe conflito").
-- generate_series não aceita "time" diretamente (só timestamp/numeric),
-- por isso ancora-se start_time/end_time num dia fixo só para gerar os
-- slots de 30 em 30 min; o ::time no fim descarta essa data e fica só
-- a hora. O último slot é sempre "end_time - 30min", para nunca gerar um
-- horário que passe do fim do turno.
-- ---------------------------------------------------------------------
WITH slots AS (
    SELECT gs::time AS hora
    FROM working_hours wh
    CROSS JOIN LATERAL generate_series(
        ('2000-01-01 ' || wh.start_time)::timestamp,
        ('2000-01-01 ' || wh.end_time)::timestamp - interval '30 minutes',
        interval '30 minutes'
    ) AS gs
    WHERE wh.user_id = :barbeiro_dia_id
      AND wh.day_of_week = extract(isodow FROM DATE :'barbeiro_dia')
)
SELECT DATE :'barbeiro_dia'   AS dia,
       :barbeiro_dia_id       AS barbeiro_id,
       sl.hora
FROM slots sl
WHERE NOT EXISTS (
        SELECT 1 FROM appointments a
        WHERE a.barber_id = :barbeiro_dia_id
          AND a.date = DATE :'barbeiro_dia'
          AND a.time = sl.hora
          AND a.status <> 'cancelled'
      )
  AND NOT EXISTS (
        SELECT 1 FROM schedule_blocks b
        WHERE b.user_id = :barbeiro_dia_id
          AND b.date = DATE :'barbeiro_dia'
          AND (b.all_day OR (sl.hora >= b.start_time AND sl.hora < b.end_time))
      )
ORDER BY sl.hora;

-- ---------------------------------------------------------------------
-- Q10 (NI10, nova na v3.0) — Taxa de ocupação por barbeiro na semana.
-- "Relatórios de... taxas de ocupação" (ator Gestor/Admin, §2.3).
-- CTE para separar as horas de horário semanal das horas marcadas, e
-- LEFT JOIN a partir de "users" (não de "appointments") para incluir
-- barbeiros sem nenhuma marcação na semana (taxa = 0, não desaparecem).
-- ---------------------------------------------------------------------
WITH dias_semana AS (
    SELECT d::date AS dia, extract(isodow FROM d)::smallint AS dow
    FROM generate_series(DATE :'semana_ini', DATE :'semana_fim' - 1, interval '1 day') AS d
),
horas_horario AS (
    SELECT wh.user_id AS barbeiro_id,
           sum(extract(epoch FROM (wh.end_time - wh.start_time)) / 3600.0) AS horas_horario
    FROM working_hours wh
    JOIN dias_semana ds ON ds.dow = wh.day_of_week
    GROUP BY wh.user_id
),
horas_marcadas AS (
    SELECT a.barber_id AS barbeiro_id,
           sum(s.duration_minutes) / 60.0 AS horas_marcadas
    FROM appointments a
    JOIN services s ON s.id = a.service_id
    WHERE a.status <> 'cancelled'
      AND a.date >= DATE :'semana_ini' AND a.date < DATE :'semana_fim'
    GROUP BY a.barber_id
)
SELECT b.id,
       b.name                                                       AS barbeiro,
       round(coalesce(hh.horas_horario, 0), 2)                      AS horas_horario,
       round(coalesce(hm.horas_marcadas, 0), 2)                     AS horas_marcadas,
       round(100.0 * coalesce(hm.horas_marcadas, 0)
                   / NULLIF(hh.horas_horario, 0), 1)                AS taxa_ocupacao_pct
FROM users b
LEFT JOIN horas_horario  hh ON hh.barbeiro_id = b.id
LEFT JOIN horas_marcadas hm ON hm.barbeiro_id = b.id
WHERE b.role = 'barber'
ORDER BY taxa_ocupacao_pct DESC NULLS LAST, b.name;

-- ---------------------------------------------------------------------
-- Q11 (RN-S02/RN-S03, nova nas subscrições) — Utilização mensal por
-- subscritor, com destaque para os meses em que ainda há quota por usar
-- (restantes > 0). Mesma lógica de v_subscription_usage (05_vistas.sql),
-- repetida aqui porque este ficheiro corre antes das vistas em run_all.sh.
-- ---------------------------------------------------------------------
SELECT c.name                             AS cliente,
       p.name                             AS plano,
       to_char(date_trunc('month', a.date), 'YYYY-MM') AS mes,
       p.cuts_per_month                   AS quota,
       count(a.id)                        AS usadas,
       p.cuts_per_month - count(a.id)     AS restantes,
       (p.cuts_per_month - count(a.id)) > 0 AS tem_quota_por_usar
FROM subscriptions s
JOIN users c               ON c.id = s.user_id
JOIN subscription_plans p  ON p.id = s.subscription_plan_id
JOIN appointments a        ON a.subscription_id = s.id
                           AND a.status <> 'cancelled'
GROUP BY c.name, p.name, date_trunc('month', a.date), p.cuts_per_month
ORDER BY mes DESC, restantes DESC, cliente;
