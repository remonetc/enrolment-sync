INSERT INTO enrolments (email, course_code, first_name, last_name, role, status,
                        starts_at, ends_at, source_updated_at)
SELECT s.email, s.course_code, s.first_name, s.last_name, s.role, s.status,
       s.starts_at, s.ends_at, s.source_updated_at
FROM staging s JOIN decisions d ON d.line = s.line
WHERE d.action = 'create';

UPDATE enrolments e
SET first_name = s.first_name, last_name = s.last_name, role = s.role, status = s.status,
    starts_at = s.starts_at, ends_at = s.ends_at, source_updated_at = s.source_updated_at
FROM staging s JOIN decisions d ON d.line = s.line
WHERE d.action = 'update' AND e.email = s.email AND e.course_code = s.course_code;

UPDATE enrolments e
SET status = 'suspended'
FROM missing m
WHERE e.email = m.email AND e.course_code = m.course_code;
