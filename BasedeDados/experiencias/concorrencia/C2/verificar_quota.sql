\echo '--- marcacoes cobertas pela subscricao 7 em dezembro de 2026 ---'
SELECT id, barber_id, date, time, status FROM appointments
WHERE subscription_id = 7 AND date >= '2026-12-01' AND date < '2027-01-01'
ORDER BY date, time;
SELECT count(*) AS usados, 2 AS quota,
       (count(*) > 2) AS QUOTA_ULTRAPASSADA
FROM appointments
WHERE subscription_id = 7 AND status <> 'cancelled'
  AND date >= '2026-12-01' AND date < '2027-01-01';
