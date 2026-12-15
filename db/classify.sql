WITH ranked AS (
    -- Compare rows that have the same person and course. Invalid rows are excluded.
    SELECT s.*,
           min(role) OVER same_key <> max(role) OVER same_key AS role_conflict,
           row_number() OVER in_order AS occurrence,
           first_value(source_updated_at) OVER in_order AS first_updated_at
    FROM staging s
    WHERE error IS NULL
    WINDOW same_key AS (PARTITION BY email, course_code),
           in_order AS (PARTITION BY email, course_code ORDER BY line)
),
decided AS (
    SELECT r.line,
        CASE
            WHEN r.role_conflict THEN 'conflict'
            WHEN r.occurrence > 1 THEN 'skip'
            WHEN e.email IS NULL THEN 'create'
            WHEN r.source_updated_at < e.source_updated_at THEN 'skip'
            WHEN (r.first_name, r.last_name, r.role, r.status, r.starts_at, r.ends_at, r.source_updated_at)
               = (e.first_name, e.last_name, e.role, e.status, e.starts_at, e.ends_at, e.source_updated_at)
                THEN 'unchanged'
            ELSE 'update'
        END AS action,
        CASE
            WHEN r.role_conflict THEN 'role_conflict_in_file'
            WHEN r.occurrence > 1 AND r.source_updated_at < r.first_updated_at THEN 'stale_source'
            WHEN r.occurrence > 1 THEN 'duplicate_in_file'
            WHEN r.source_updated_at < e.source_updated_at THEN 'stale_source'
            ELSE 'ok'
        END AS reason
    FROM ranked r
    LEFT JOIN enrolments e ON e.email = r.email AND e.course_code = r.course_code
)
SELECT line, action, reason FROM decided
UNION ALL
SELECT line, 'skip', error FROM staging WHERE error IS NOT NULL
ORDER BY line
