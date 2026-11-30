SET @phone_migration = IF(
 EXISTS (SELECT 1 FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'students' AND COLUMN_NAME = 'phone'),
 'SELECT 1',
 'ALTER TABLE students ADD COLUMN phone VARCHAR(80) NULL'
);
PREPARE phone_statement FROM @phone_migration;
EXECUTE phone_statement;
DEALLOCATE PREPARE phone_statement;
UPDATE students s JOIN telegram_registrations r ON r.student_id = s.id AND r.stage = 'done'
SET s.phone = r.phone WHERE s.phone IS NULL AND r.phone IS NOT NULL;
