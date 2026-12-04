-- =====================================================================
-- T1 — Atomicidade: marcação avulsa + pagamento como UNIDADE
-- Tarefa 5 (enunciado 7.5). Ver docs/fase3/04-transacoes.md.
--
-- Objetivo: mostrar que, dentro de uma transação, um segundo passo que
-- falha desfaz também o primeiro (não fica marcação órfã sem
-- pagamento válido); e que, em autocommit (sem BEGIN), cada INSTRUÇÃO é
-- a sua própria transação, por isso o mesmo cenário deixa uma
-- marcação gravada mesmo com o pagamento a falhar — o sistema fica
-- inconsistente.
--
-- Estado inicial: cliente 6 (Rafael Ferreira), barbeiro 3, serviço 1
-- (par habilitado em service_user), sem marcação nenhuma em
-- 2026-12-10 às 09:00 para o barbeiro 3 nem às 09:30.
--
-- Uso:  psql -d barbearia_fase3_tx -f T1_atomicidade_marcacao_pagamento.sql
-- (ver docs/fase3/04-transacoes.md para como criar essa BD)
-- =====================================================================
\set ON_ERROR_STOP off
\pset pager off

\echo '=== ESTADO INICIAL ==='
SELECT count(*) AS marcacoes_antes FROM appointments;
SELECT count(*) AS pagamentos_antes FROM payments;

\echo ''
\echo '=== PARTE 1 — COM transação (BEGIN ... o 2o passo falha ... ROLLBACK) ==='
BEGIN;
INSERT INTO appointments (customer_id, barber_id, service_id, date, time, status)
VALUES (6, 3, 1, '2026-12-10', '09:00', 'pending')
RETURNING id AS marcacao_id \gset
\echo 'Marcação inserida nesta transação, id = ' :marcacao_id
-- "método" inválido de propósito (viola ck_payments_method) — simula um
-- erro de validação do lado da aplicação que só é apanhado pela BD.
INSERT INTO payments (appointment_id, amount, method, status)
VALUES (:marcacao_id, 15.00, 'bitcoin', 'pending');
-- a transação já está abortada; qualquer coisa aqui falha com
-- "current transaction is aborted, commands ignored until end of
-- transaction block" — é esperado, faz parte da demonstração.
SELECT 'esta linha não chega a correr' AS prova_de_abort;
ROLLBACK;

\echo ''
\echo '=== ESTADO DEPOIS DA PARTE 1 (tem de ser igual ao inicial: sem órfã) ==='
SELECT count(*) AS marcacoes_depois_rollback FROM appointments;
SELECT count(*) AS pagamentos_depois_rollback FROM payments;
SELECT count(*) AS marcacao_orfa_existe FROM appointments WHERE date = '2026-12-10' AND time = '09:00' AND barber_id = 3;

\echo ''
\echo '=== PARTE 2 — SEM transação (autocommit): mesmo cenário, outra hora ==='
INSERT INTO appointments (customer_id, barber_id, service_id, date, time, status)
VALUES (6, 3, 1, '2026-12-10', '09:30', 'pending')
RETURNING id AS marcacao_id_autocommit \gset
\echo 'Marcação inserida (autocommit), id = ' :marcacao_id_autocommit
INSERT INTO payments (appointment_id, amount, method, status)
VALUES (:marcacao_id_autocommit, 15.00, 'bitcoin', 'pending');

\echo ''
\echo '=== ESTADO DEPOIS DA PARTE 2 (a marcação FICA gravada, órfã, sem pagamento) ==='
SELECT count(*) AS marcacoes_total FROM appointments;
SELECT * FROM appointments WHERE id = :marcacao_id_autocommit;
SELECT count(*) AS pagamentos_para_esta_marcacao FROM payments WHERE appointment_id = :marcacao_id_autocommit;

-- limpeza do que a Parte 2 deixou (só para a BD de experiências ficar
-- arrumada para a próxima execução; não faz parte da demonstração)
DELETE FROM appointments WHERE id = :marcacao_id_autocommit;
