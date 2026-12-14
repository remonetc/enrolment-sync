# Decisions

## 1. One role per person per course
- **Unclear:** the brief does not say what identifies an enrolment.
- **Decision:** the primary key is `(email, course_code)`.
- **Why:** rows in one file with the same email and course but different roles are a
  conflict, so one person is expected to hold one role in a course.
- **Effect:** a new role in a later file is an update. Two roles in the same file are
  a conflict.
- **Trade-off:** a person cannot be both student and assistant in the same course.

## 2. Invalid role, status or broken row
- **Unclear:** there is no reason code for these.
- **Decision:** report `missing_field`, meaning no usable value was supplied.
- **Trade-off:** the message is less precise. A new code would break the required list.

## 3. Names are stored on each enrolment
- **Unclear:** one email can appear with different names.
- **Decision:** keep a single `enrolments` table, with names on each row.
- **Trade-off:** the same person can have different names in different courses.

## 4. Blank lines
- **Decision:** blank lines are ignored and do not count towards the row number.