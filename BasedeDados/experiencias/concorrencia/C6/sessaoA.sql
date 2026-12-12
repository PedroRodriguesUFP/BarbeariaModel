-- C6 — Sessão A: tenta marcar o ÚLTIMO corte da quota da subscrição 9
-- (plano Anual, cuts_per_month = 2), depois de D1/D2 terem estendido o
-- trigger RN05. Confirma que o PERFORM ... FOR UPDATE continua a
-- serializar a quota mesmo com as novas verificações (janela e bloco).
\timing on
\echo '[A] BEGIN'
BEGIN;
\echo '[A] INSERT marcacao coberta pela subscricao 9 (barbeiro 2, mes corrente, 09:30)'
INSERT INTO appointments (customer_id, barber_id, service_id, subscription_id, date, time, status)
VALUES (8, 2, 1, 9, (date_trunc('month', CURRENT_DATE))::date + 5, '09:30', 'pending');
\echo '[A] a segurar a transacao (pg_sleep 3s) antes do COMMIT'
SELECT pg_sleep(3);
\echo '[A] COMMIT'
COMMIT;
\echo '[A] fim'
