CREATE TABLE IF NOT EXISTS enrolments (
    email             text        NOT NULL,
    course_code       text        NOT NULL,
    first_name        text        NOT NULL,
    last_name         text        NOT NULL,
    role              text        NOT NULL CHECK (role IN ('student', 'teacher', 'assistant')),
    status            text        NOT NULL CHECK (status IN ('active', 'suspended')),
    starts_at         timestamptz NOT NULL,
    ends_at           timestamptz NOT NULL,
    source_updated_at timestamptz NOT NULL,
    PRIMARY KEY (email, course_code),
    CHECK (ends_at >= starts_at)
);
