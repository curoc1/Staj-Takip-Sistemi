CREATE TABLE guardian_relationships (
    id INTEGER PRIMARY KEY,
    student_id INTEGER NOT NULL REFERENCES students(id),
    guardian_id INTEGER NOT NULL REFERENCES guardians(id),
    started_at INTEGER,
    ended_at INTEGER,
    CHECK (started_at IS NULL OR ended_at IS NULL OR ended_at >= started_at)
);
CREATE UNIQUE INDEX guardian_relationship_current ON guardian_relationships(student_id) WHERE ended_at IS NULL;
INSERT INTO guardian_relationships(student_id, guardian_id) SELECT id, guardian_id FROM students;

CREATE TABLE recovery_channels (
    user_id INTEGER PRIMARY KEY REFERENCES users(id),
    email TEXT NOT NULL COLLATE NOCASE,
    verified_at INTEGER NOT NULL
);
CREATE TABLE recovery_requests (
    user_id INTEGER PRIMARY KEY REFERENCES users(id),
    email TEXT NOT NULL COLLATE NOCASE,
    purpose TEXT NOT NULL CHECK (purpose IN ('verify','reset')),
    digest TEXT NOT NULL UNIQUE,
    auth_version INTEGER NOT NULL,
    issued_at INTEGER NOT NULL,
    expires_at INTEGER NOT NULL
);
CREATE TRIGGER invalidate_recovery_on_email AFTER UPDATE OF email ON users
WHEN OLD.email IS NOT NEW.email
BEGIN
    DELETE FROM recovery_channels WHERE user_id = NEW.id;
    DELETE FROM recovery_requests WHERE user_id = NEW.id;
END;
