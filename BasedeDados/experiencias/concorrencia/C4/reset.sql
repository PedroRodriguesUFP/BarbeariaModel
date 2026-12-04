-- Repõe o estado inicial de C4: a marcação 25 volta a 'completed'.
UPDATE appointments SET status = 'completed' WHERE id = 25;
SELECT id, status FROM appointments WHERE id = 25;
