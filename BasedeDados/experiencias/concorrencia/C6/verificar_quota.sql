\echo '--- marcacoes cobertas pela subscricao 9 no mes corrente ---'
SELECT id, barber_id, date, time, status FROM appointments
WHERE subscription_id = 9
  AND date >= date_trunc('month', CURRENT_DATE)::date
  AND date <  (date_trunc('month', CURRENT_DATE) + interval '1 month')::date
ORDER BY date, time;

SELECT count(*) AS usados, 2 AS quota,
       (count(*) > 2) AS QUOTA_ULTRAPASSADA
FROM appointments
WHERE subscription_id = 9 AND status <> 'cancelled'
  AND date >= date_trunc('month', CURRENT_DATE)::date
  AND date <  (date_trunc('month', CURRENT_DATE) + interval '1 month')::date;
