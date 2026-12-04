\timing on
\echo '[B] BEGIN ISOLATION LEVEL SERIALIZABLE'
BEGIN ISOLATION LEVEL SERIALIZABLE;
\echo '[B] INSERT marcacao coberta pela subscricao 7 (barbeiro 3, 2026-12-20 10:00)'
INSERT INTO appointments (customer_id, barber_id, service_id, subscription_id, date, time, status)
VALUES (12, 3, 1, 7, '2026-12-20', '10:00', 'pending');
\echo '[B] a segurar a transacao (pg_sleep 3s) antes do COMMIT'
SELECT pg_sleep(3);
\echo '[B] COMMIT'
COMMIT;
\echo '[B] fim'
