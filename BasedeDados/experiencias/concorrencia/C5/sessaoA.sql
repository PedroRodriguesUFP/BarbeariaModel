-- C5 (opcional) — Sessão A: atualiza 7 depois 8 (ordem direta).
\timing on
\echo '[A] BEGIN'
BEGIN;
\echo '[A] UPDATE marcacao 7'
UPDATE appointments SET status = 'confirmed' WHERE id = 7;
SELECT pg_sleep(2);
\echo '[A] UPDATE marcacao 8 (vai colidir com B, que já deve ter a 8 bloqueada)'
UPDATE appointments SET status = 'confirmed' WHERE id = 8;
\echo '[A] COMMIT (só chega aqui se nao for a vitima do deadlock)'
COMMIT;
\echo '[A] fim'
