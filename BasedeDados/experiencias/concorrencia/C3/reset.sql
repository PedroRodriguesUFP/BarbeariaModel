-- Repõe o estado inicial de C3: a marcação 26 volta a 'pending'.
UPDATE appointments SET status = 'pending' WHERE id = 26;
SELECT count(*) AS pendentes_hoje FROM appointments WHERE status='pending' AND date='2026-10-31';
