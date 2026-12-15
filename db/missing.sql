-- Stored enrolments whose person and course do not appear in the file.
-- If the file has no valid rows at all, nothing counts as missing (protects against empty or broken files).
SELECT e.email, e.course_code
FROM enrolments e
WHERE e.status <> 'suspended'
  AND EXISTS (SELECT 1 FROM staging WHERE error IS NULL)
  AND NOT EXISTS (SELECT 1 FROM staging s
                  WHERE s.error IS NULL AND s.email = e.email AND s.course_code = e.course_code)
