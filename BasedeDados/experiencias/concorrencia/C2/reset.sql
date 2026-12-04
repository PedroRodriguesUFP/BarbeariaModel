-- Repõe o estado inicial da experiência C2: subscrição 7 (utilizador 12,
-- plano com cuts_per_month = 2) com EXATAMENTE 1 marcação coberta em
-- dezembro de 2026 -- ou seja, resta exatamente 1 corte de quota.
DELETE FROM appointments
WHERE subscription_id = 7 AND date >= '2026-12-01' AND date < '2027-01-01';

INSERT INTO appointments (customer_id, barber_id, service_id, subscription_id, date, time, status)
VALUES (12, 4, 4, 7, '2026-12-18', '09:00', 'pending');

-- confirmação do estado de partida
SELECT count(*) AS usados_dezembro FROM appointments
WHERE subscription_id = 7 AND status <> 'cancelled'
  AND date >= '2026-12-01' AND date < '2027-01-01';
