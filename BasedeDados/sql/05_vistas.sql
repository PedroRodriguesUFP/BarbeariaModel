-- =====================================================================
-- BarbeariaModel — BDAD 2026/27 (UFP) — Fase 3 (v3.0)
-- 05_vistas.sql — vistas de consulta (enunciado 7.1), uma por
-- necessidade de acesso concreta (ver docs/fase1.md §2.3 e
-- docs/fase3/02-vistas-e-roles.md). Nenhuma vista usa datas parametrizadas
-- por psql porque são para ser usadas por "06_roles.sql" como objeto
-- com GRANT; usam CURRENT_DATE em vez de \set.
--
-- Corre sempre depois de 01_schema.sql (precisa das tabelas) e antes de
-- 06_roles.sql (que dá GRANT SELECT nestas vistas).
-- Uso:  psql -d <bd> -v ON_ERROR_STOP=1 -f sql/05_vistas.sql
-- =====================================================================

-- ---------------------------------------------------------------------
-- v_barbeiros_publico — para o Cliente e o visitante (sem conta):
-- "consultar o catálogo de serviços, preços, duração e biografia dos
-- barbeiros" (docs/fase1.md §2.3). Propositadamente SEM email, telefone
-- nem password: é a vista que fica acessível a quem não está autenticado
-- como o próprio barbeiro ou como gestor.
-- ---------------------------------------------------------------------
CREATE OR REPLACE VIEW v_barbeiros_publico AS
SELECT b.id,
       b.name                                       AS nome,
       b.bio                                        AS biografia,
       s.id                                         AS servico_id,
       s.name                                       AS servico,
       s.price                                      AS preco,
       s.duration_minutes                           AS duracao_minutos,
       s.category                                   AS categoria
FROM users b
JOIN service_user su ON su.user_id = b.id
JOIN services s      ON s.id = su.service_id
WHERE b.role = 'barber'
  AND b.active = TRUE
  AND s.is_active = TRUE;

COMMENT ON VIEW v_barbeiros_publico IS
  'Necessidade de acesso do Cliente/visitante: ver barbeiros e o que fazem sem expor dados pessoais (email, telefone, password).';

-- ---------------------------------------------------------------------
-- v_agenda_barbeiro — para o Barbeiro: "consultar a sua agenda diária e
-- semanal de marcações e serviços previstos" (docs/fase1.md §2.3), sem
-- aceder a "payments" (o barbeiro não vê como o cliente pagou).
-- ---------------------------------------------------------------------
CREATE OR REPLACE VIEW v_agenda_barbeiro AS
SELECT a.id                                          AS marcacao_id,
       a.barber_id                                   AS barbeiro_id,
       a.date                                        AS data,
       a.time                                         AS hora,
       s.name                                        AS servico,
       COALESCE(c.name, a.walk_in_name || ' (sem conta)') AS cliente,
       a.status                                      AS estado
FROM appointments a
JOIN services s    ON s.id = a.service_id
LEFT JOIN users c  ON c.id = a.customer_id;

COMMENT ON VIEW v_agenda_barbeiro IS
  'Necessidade de acesso do Barbeiro: ver a sua agenda (marcações, clientes, estado) sem aceder a payments.';

-- ---------------------------------------------------------------------
-- v_saldo_cortes — baseada em Q04 (NI04): "consultar... o seu saldo de
-- cortes" (Cliente) e "relatórios operacionais" (Gestor). Usa o mês
-- corrente (CURRENT_DATE), porque uma vista não aceita \set e tem de
-- estar sempre correta, não apenas no dia do seed.
-- ---------------------------------------------------------------------
CREATE OR REPLACE VIEW v_saldo_cortes AS
SELECT c.id                                 AS cliente_id,
       c.name                               AS cliente,
       p.name                               AS plano,
       p.cuts_per_month                     AS quota,
       count(a.id)                          AS cortes_usados,
       p.cuts_per_month - count(a.id)       AS cortes_disponiveis
FROM subscriptions s
JOIN users c               ON c.id = s.user_id
JOIN subscription_plans p  ON p.id = s.subscription_plan_id
LEFT JOIN appointments a   ON a.subscription_id = s.id
                          AND a.status <> 'cancelled'
                          AND a.date >= date_trunc('month', CURRENT_DATE)::date
                          AND a.date <  (date_trunc('month', CURRENT_DATE) + interval '1 month')::date
WHERE s.status = 'active'
GROUP BY c.id, c.name, p.name, p.cuts_per_month;

COMMENT ON VIEW v_saldo_cortes IS
  'Necessidade de acesso do Cliente (ver o seu saldo) e do Gestor (auditar quotas); baseada em Q04/NI04.';

-- ---------------------------------------------------------------------
-- v_subscription_usage — histórico mensal de utilização por subscrição
-- (RN-S02, RN-S03: quota por mês, não acumula). Diferente de
-- v_saldo_cortes (que só mostra o mês corrente): esta mostra TODOS os
-- meses em que houve pelo menos uma marcação da subscrição, para apoiar
-- Q11 e a página "subscriptions/show" do Laravel (histórico mensal).
-- Um cliente só vê as suas próprias linhas (mesmo padrão de 06_roles.sql:
-- RLS/GRANT restringe por user_id = current_user_id(), ver secção 4.4b).
-- ---------------------------------------------------------------------
CREATE OR REPLACE VIEW v_subscription_usage AS
SELECT s.id                               AS subscription_id,
       s.user_id                          AS cliente_id,
       c.name                             AS cliente,
       p.name                             AS plano,
       date_trunc('month', a.date)::date  AS mes,
       p.cuts_per_month                   AS quota,
       count(a.id)                        AS usadas,
       p.cuts_per_month - count(a.id)     AS restantes
FROM subscriptions s
JOIN users c               ON c.id = s.user_id
JOIN subscription_plans p  ON p.id = s.subscription_plan_id
JOIN appointments a        ON a.subscription_id = s.id
                           AND a.status <> 'cancelled'
GROUP BY s.id, s.user_id, c.name, p.name, date_trunc('month', a.date), p.cuts_per_month;

COMMENT ON VIEW v_subscription_usage IS
  'RN-S02/RN-S03: utilizacao mensal por subscricao (todos os meses com marcacoes); base de Q11.';

-- ---------------------------------------------------------------------
-- v_receitas_mensais — baseada em Q05 (NI05): "relatórios... receitas
-- financeiras" (Gestor) e auditoria (Auditor, se existir esse papel).
-- Ao contrário de Q05, que fixa um mês, esta vista agrega TODOS os
-- meses: é o relatório geral de onde o gestor escolhe o período.
-- ---------------------------------------------------------------------
CREATE OR REPLACE VIEW v_receitas_mensais AS
SELECT to_char(date_trunc('month', paid_at), 'YYYY-MM')                       AS mes,
       CASE WHEN appointment_id IS NOT NULL THEN 'avulso' ELSE 'mensalidade' END AS origem,
       count(*)                                                               AS n_pagamentos,
       sum(amount)                                                            AS receita
FROM payments
WHERE status = 'paid'
GROUP BY date_trunc('month', paid_at), (appointment_id IS NOT NULL)
ORDER BY mes, origem;

COMMENT ON VIEW v_receitas_mensais IS
  'Necessidade de acesso do Gestor/Auditor: receita avulso vs mensalidade por mês; baseada em Q05/NI05.';
