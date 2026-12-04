-- C4 — Sessão A: atualiza a marcação 25 e demora a dar COMMIT.
\timing on
\echo '[A] BEGIN'
BEGIN;
\echo '[A] UPDATE marcacao 25 -> confirmed'
UPDATE appointments SET status = 'confirmed' WHERE id = 25;
\echo '[A] a segurar a transacao (pg_sleep 3s)'
SELECT pg_sleep(3);
\echo '[A] COMMIT'
COMMIT;
\echo '[A] fim'
