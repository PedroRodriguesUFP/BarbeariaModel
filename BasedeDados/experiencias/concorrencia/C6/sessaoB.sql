-- C6 — Sessão B: tenta, ao MESMO TEMPO, marcar o mesmo último corte
-- (barbeiro/hora diferentes de A, para isolar a corrida da QUOTA da
-- corrida do SLOT já testada em C1).
\timing on
\echo '[B] BEGIN'
BEGIN;
\echo '[B] INSERT marcacao coberta pela subscricao 9 (barbeiro 3, mes corrente, 10:30)'
INSERT INTO appointments (customer_id, barber_id, service_id, subscription_id, date, time, status)
VALUES (8, 3, 1, 9, (date_trunc('month', CURRENT_DATE))::date + 12, '10:30', 'pending');
\echo '[B] a segurar a transacao (pg_sleep 3s) antes do COMMIT'
SELECT pg_sleep(3);
\echo '[B] COMMIT'
COMMIT;
\echo '[B] fim'
