-- C5 (opcional) — Sessão B: atualiza 8 depois 7 (ordem INVERSA de A).
\timing on
\echo '[B] BEGIN'
BEGIN;
\echo '[B] UPDATE marcacao 8'
UPDATE appointments SET status = 'confirmed' WHERE id = 8;
SELECT pg_sleep(2);
\echo '[B] UPDATE marcacao 7 (vai colidir com A, que já deve ter a 7 bloqueada)'
UPDATE appointments SET status = 'confirmed' WHERE id = 7;
\echo '[B] COMMIT (só chega aqui se nao for a vitima do deadlock)'
COMMIT;
\echo '[B] fim'
