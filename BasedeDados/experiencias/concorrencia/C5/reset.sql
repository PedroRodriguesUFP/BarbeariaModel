UPDATE appointments SET status = 'completed' WHERE id IN (7,8);
SELECT id, status FROM appointments WHERE id IN (7,8) ORDER BY id;
