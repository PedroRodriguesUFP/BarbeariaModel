-- =====================================================================
-- T2 — Contratar subscrição + mensalidade, violando RN08
-- Tarefa 5 (enunciado 7.5). Ver docs/fase3/04-transacoes.md.
--
-- Objetivo: RN08 (no máximo uma subscrição ativa por utilizador) é
-- declarativa (índice único parcial uq_one_active_subscription_per_user
-- em sql/01_schema.sql), mas a "unidade de negócio" aqui é
-- "subscrição + primeira mensalidade": se a subscrição não pode nascer
-- porque já há uma ativa, o pagamento associado também não pode ficar
-- por si só. Uma transação garante que nenhum dos dois fica gravado.
--
-- Estado inicial: utilizador 5 (João Silva) já tem a subscrição 1,
-- 'active' (ver sql/02_seed.sql) — RN08 impede uma segunda.
--
-- Uso:  psql -d barbearia_fase3_tx -f T2_contratar_subscricao_mensalidade.sql
-- =====================================================================
\set ON_ERROR_STOP off
\pset pager off

\echo '=== ESTADO INICIAL ==='
SELECT id, user_id, status FROM subscriptions WHERE user_id = 5;
SELECT count(*) AS subscricoes_totais_antes FROM subscriptions;
SELECT count(*) AS pagamentos_antes FROM payments;

\echo ''
\echo '=== TRANSAÇÃO: nova subscrição para o utilizador 5 (já tem uma ativa) + mensalidade ==='
BEGIN;
-- Falha logo aqui: RN08 (uq_one_active_subscription_per_user) já não
-- deixa nascer uma segunda subscrição 'active' para o utilizador 5.
INSERT INTO subscriptions (user_id, subscription_plan_id, start_date, status)
VALUES (5, 2, '2026-12-01', 'active');
-- Esta linha nunca chega a ser avaliada com sucesso: a transação já
-- está abortada pelo erro anterior ("current transaction is aborted,
-- commands ignored until end of transaction block") — é esperado e é
-- a prova de que o segundo passo não "salva" o primeiro.
INSERT INTO payments (subscription_id, amount, method, status, paid_at)
VALUES ((SELECT id FROM subscriptions WHERE user_id = 5 AND status = 'active' ORDER BY id DESC LIMIT 1),
        29.90, 'card', 'paid', now());
ROLLBACK;

\echo ''
\echo '=== ESTADO FINAL (tem de ser igual ao inicial: nada ficou) ==='
SELECT id, user_id, status FROM subscriptions WHERE user_id = 5;
SELECT count(*) AS subscricoes_totais_depois FROM subscriptions;
SELECT count(*) AS pagamentos_depois FROM payments;
