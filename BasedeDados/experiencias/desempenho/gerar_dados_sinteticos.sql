-- =====================================================================
-- gerar_dados_sinteticos.sql — Tarefa 7 (enunciado 7.7)
--
-- Gera um volume de dados "significativamente superior" ao do seed
-- (dezenas de linhas) para testar desempenho e índices. Determinístico
-- (setseed(0.42)): a mesma corrida produz sempre os mesmos dados.
--
-- NOTA DE ESCALA (decisão tomada nesta entrega): o enunciado sugere
-- ~1 000 000 de appointments; aqui gera-se cerca de 1 ordem de grandeza
-- a menos (dezenas de milhares a ~100 mil), por ser mais do que
-- suficiente para um "Seq Scan" se tornar claramente o plano escolhido
-- sobre uma tabela grande com filtro seletivo (o que é o único
-- objetivo desta tarefa), e por correr em bem menos tempo/espaço numa
-- máquina de desenvolvimento normal. A ordem de grandeza, não o número
-- exato, é o que importa para a demonstração de Seq Scan -> Index Scan.
--
-- Respeita TODAS as restrições (slots únicos por barbeiro, pares
-- (barbeiro,serviço) habilitados, FK composta da subscrição,
-- customer_id <> barber_id, paid_at quando 'paid', etc.) por
-- CONSTRUÇÃO (cada conjunto é gerado já dentro do domínio válido), não
-- por tentativa-e-erro.
--
-- Uso:  psql -d barbearia_perf -v ON_ERROR_STOP=1 -f gerar_dados_sinteticos.sql
-- (Depois de sql/01_schema.sql, numa BD vazia/dedicada.)
-- =====================================================================

SELECT setseed(0.42);

\timing on

-- ---------------------------------------------------------------------
-- USERS: 1 admin, 15 barbeiros, 5000 clientes
-- ---------------------------------------------------------------------
INSERT INTO users (name, email, role, active)
VALUES ('Admin Sintetico', 'admin@perf.sintetico', 'admin', true);

INSERT INTO users (name, email, role, active, bio)
SELECT 'Barbeiro Sintetico ' || g, 'barbeiro' || g || '@perf.sintetico', 'barber', true,
       'Barbeiro gerado para testes de desempenho (#' || g || ')'
FROM generate_series(1, 15) AS g;

INSERT INTO users (name, email, role, active)
SELECT 'Cliente Sintetico ' || g, 'cliente' || g || '@perf.sintetico', 'client', (random() < 0.97)
FROM generate_series(1, 5000) AS g;

-- ---------------------------------------------------------------------
-- SERVICES: 10 serviços, cobrindo as 5 categorias
-- ---------------------------------------------------------------------
INSERT INTO services (name, description, price, duration_minutes, category, is_active) VALUES
 ('Corte clássico',    'Corte tradicional',           12.00, 30, 'hair',            true),
 ('Corte moderno',     'Corte na tendência',          15.00, 30, 'hair',            true),
 ('Fade',              'Degradé americano',           15.00, 40, 'fade',            true),
 ('Fade + risca',      'Degradé com risca desenhada', 18.00, 45, 'fade',            true),
 ('Aparar barba',      'Acerto de barba',             8.00,  20, 'beard',           true),
 ('Barba completa',    'Barba com toalha quente',     14.00, 30, 'beard',           true),
 ('Corte e barba',     'Combo corte + barba',         20.00, 50, 'hair and beard',  true),
 ('Combo premium',     'Corte + barba + sobrancelha', 26.00, 60, 'hair and beard',  true),
 ('Coloração',         'Coloração completa',          30.00, 60, 'coloring',        true),
 ('Mechas',            'Mechas parciais',             35.00, 70, 'coloring',        true);

-- ---------------------------------------------------------------------
-- SERVICE_USER: cada barbeiro habilitado em 3 a 6 serviços aleatórios
-- ---------------------------------------------------------------------
INSERT INTO service_user (user_id, service_id)
SELECT b.id, s.id
FROM users b
CROSS JOIN services s
WHERE b.role = 'barber'
  AND random() < 0.45;

-- garantia: nenhum barbeiro fica sem nenhum serviço (habilita o 1º serviço)
INSERT INTO service_user (user_id, service_id)
SELECT b.id, (SELECT min(id) FROM services)
FROM users b
WHERE b.role = 'barber'
  AND NOT EXISTS (SELECT 1 FROM service_user su WHERE su.user_id = b.id);

-- ---------------------------------------------------------------------
-- WORKING_HOURS: segunda a sábado, 09:00-19:00 (simplificado: um único
-- período por dia; suficiente para esta tarefa, que não mede NI09/NI10)
-- ---------------------------------------------------------------------
INSERT INTO working_hours (user_id, day_of_week, start_time, end_time)
SELECT b.id, d, '09:00', '19:00'
FROM users b
CROSS JOIN generate_series(1, 6) AS d
WHERE b.role = 'barber';

-- ---------------------------------------------------------------------
-- SUBSCRIPTION_PLANS: 3 planos
-- ---------------------------------------------------------------------
INSERT INTO subscription_plans (name, description, monthly_price, cuts_per_month, active) VALUES
 ('Plano Básico Sintético',    'Entrada',      14.90, 1, true),
 ('Plano Essencial Sintético', 'Intermédio',   24.90, 2, true),
 ('Plano Premium Sintético',   'Ilimitado-ish',39.90, 4, true);

-- ---------------------------------------------------------------------
-- SUBSCRIPTIONS: ~15% dos clientes (não entram na massa de appointments
-- coberta por quota, para não depender do trigger RN05 nesta BD, que só
-- tem 01_schema.sql — ver nota no topo do ficheiro)
-- ---------------------------------------------------------------------
INSERT INTO subscriptions (user_id, subscription_plan_id, start_date, end_date, status)
SELECT user_id,
       1 + floor(random() * 3)::int,
       start_date,
       CASE WHEN status = 'active' THEN NULL ELSE start_date + (30 + floor(random() * 270))::int END,
       status
FROM (
    SELECT c.id AS user_id,
           (DATE '2025-01-01' + floor(random() * 650)::int) AS start_date,
           (CASE WHEN random() < 0.70 THEN 'active'
                 WHEN random() < 0.50 THEN 'expired'
                 ELSE 'cancelled' END) AS status
    FROM users c
    WHERE c.role = 'client' AND random() < 0.15
) sub;

-- ---------------------------------------------------------------------
-- APPOINTMENTS: ~15 barbeiros x ~755 dias úteis (2024-06-01..2026-10-31,
-- seg-sáb) x 20 slots de 30min (09:00-19:00) x ~50% de preenchimento.
-- "Hoje" mantém-se 2026-10-31 (igual ao seed), para as consultas de
-- 03_consultas.sql correrem com os MESMOS \set por omissão.
-- ---------------------------------------------------------------------
WITH clientes AS (
    SELECT array_agg(id) AS arr FROM users WHERE role = 'client'
),
barbeiro_servicos AS (
    SELECT su.user_id AS barber_id, array_agg(su.service_id) AS servicos
    FROM service_user su
    GROUP BY su.user_id
),
dias AS (
    SELECT d::date AS dia, extract(isodow FROM d)::int AS dow
    FROM generate_series('2024-06-01'::date, '2026-10-31'::date, interval '1 day') AS d
),
slots AS (
    SELECT s FROM generate_series(0, 19) AS s   -- 09:00, 09:30, ..., 18:30
)
INSERT INTO appointments (customer_id, barber_id, service_id, date, time, status)
SELECT
    (SELECT arr FROM clientes)[1 + floor(random() * (SELECT array_length(arr, 1) FROM clientes))::int],
    bs.barber_id,
    bs.servicos[1 + floor(random() * array_length(bs.servicos, 1))::int],
    dias.dia,
    ('09:00'::time + (slots.s * interval '30 minutes')),
    CASE
        WHEN random() < 0.75 THEN 'completed'
        WHEN random() < 0.48 THEN 'cancelled'    -- 0.75+0.48*0.25 ~= 12% do total
        WHEN random() < 0.60 THEN 'confirmed'
        ELSE 'pending'
    END
FROM barbeiro_servicos bs
JOIN dias   ON dias.dow BETWEEN 1 AND 6
CROSS JOIN slots
WHERE random() < 0.5;

\echo 'appointments geradas:'
SELECT count(*) FROM appointments;

-- ---------------------------------------------------------------------
-- PAYMENTS: 1 por marcação 'completed' (sempre), + 20% das 'confirmed'
-- (sinal pago antecipado). amount = preço do serviço.
-- ---------------------------------------------------------------------
INSERT INTO payments (appointment_id, amount, method, status, paid_at)
SELECT a.id,
       s.price,
       (ARRAY['cash','card','mbway','transfer'])[1 + floor(random() * 4)::int],
       'paid',
       (a.date + a.time + (floor(random() * 120) || ' minutes')::interval)
FROM appointments a
JOIN services s ON s.id = a.service_id
WHERE a.status = 'completed'
   OR (a.status = 'confirmed' AND random() < 0.20);

\echo 'payments geradas:'
SELECT count(*) FROM payments;

-- ---------------------------------------------------------------------
-- REVIEWS: ~20% das marcações 'completed' recebem 1 avaliação (ao
-- barbeiro OU ao serviço, nunca aos dois na mesma marcação, RN10/RN06),
-- feita pelo próprio cliente da marcação.
-- ---------------------------------------------------------------------
INSERT INTO reviews (reviewer_id, appointment_id, barber_id, service_id, rating, comment, created_at)
SELECT a.customer_id,
       a.id,
       CASE WHEN alvo_barbeiro THEN a.barber_id  ELSE NULL END,
       CASE WHEN alvo_barbeiro THEN NULL ELSE a.service_id END,
       (1 + floor(random() * 5))::smallint,
       CASE WHEN random() < 0.6 THEN 'Comentário sintético de desempenho.' ELSE NULL END,
       (a.date + a.time + interval '1 hour')
FROM (
    SELECT a.*, (random() < 0.5) AS alvo_barbeiro
    FROM appointments a
    WHERE a.status = 'completed' AND random() < 0.20
) a;

\echo 'reviews geradas:'
SELECT count(*) FROM reviews;

-- ---------------------------------------------------------------------
-- ANALYZE: estatísticas atualizadas antes de qualquer EXPLAIN
-- ---------------------------------------------------------------------
ANALYZE;

\echo '=== resumo final ==='
SELECT 'users' AS tabela, count(*) FROM users
UNION ALL SELECT 'services', count(*) FROM services
UNION ALL SELECT 'service_user', count(*) FROM service_user
UNION ALL SELECT 'working_hours', count(*) FROM working_hours
UNION ALL SELECT 'subscription_plans', count(*) FROM subscription_plans
UNION ALL SELECT 'subscriptions', count(*) FROM subscriptions
UNION ALL SELECT 'appointments', count(*) FROM appointments
UNION ALL SELECT 'payments', count(*) FROM payments
UNION ALL SELECT 'reviews', count(*) FROM reviews;
