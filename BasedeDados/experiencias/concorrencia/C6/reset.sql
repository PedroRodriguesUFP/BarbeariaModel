-- Repõe o estado inicial da experiência C6: subscrição 9 (utilizador 8,
-- plano Anual, cuts_per_month = 2) com EXATAMENTE 1 marcação coberta no
-- mês corrente -- ou seja, resta exatamente 1 corte de quota.
-- Datas relativas a CURRENT_DATE (nunca expiram), tal como pedido no
-- plano de implementação (secção 6.1) para os testes de janela/quota.
DELETE FROM appointments
WHERE subscription_id = 9
  AND date >= date_trunc('month', CURRENT_DATE)::date
  AND date <  (date_trunc('month', CURRENT_DATE) + interval '1 month')::date;

INSERT INTO appointments (customer_id, barber_id, service_id, subscription_id, date, time, status)
VALUES (8, 4, 4, 9, (date_trunc('month', CURRENT_DATE))::date + 3, '09:00', 'pending');

-- confirmação do estado de partida
SELECT count(*) AS usados_mes_corrente FROM appointments
WHERE subscription_id = 9 AND status <> 'cancelled'
  AND date >= date_trunc('month', CURRENT_DATE)::date
  AND date <  (date_trunc('month', CURRENT_DATE) + interval '1 month')::date;
