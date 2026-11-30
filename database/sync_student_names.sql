-- students is the source of the current student name. Attempt snapshots are preserved.
UPDATE telegram_registrations r
JOIN students s ON s.id = r.student_id
SET r.surname = SUBSTRING_INDEX(TRIM(s.full_name), ' ', 1),
    r.first_name = CASE WHEN LOCATE(' ', TRIM(s.full_name)) = 0 THEN ''
        ELSE TRIM(SUBSTRING(TRIM(s.full_name), LOCATE(' ', TRIM(s.full_name)) + 1)) END
WHERE r.stage = 'done'
    AND CHAR_LENGTH(SUBSTRING_INDEX(TRIM(s.full_name), ' ', 1)) <= 75
    AND CHAR_LENGTH(CASE WHEN LOCATE(' ', TRIM(s.full_name)) = 0 THEN ''
        ELSE TRIM(SUBSTRING(TRIM(s.full_name), LOCATE(' ', TRIM(s.full_name)) + 1)) END) <= 75;
