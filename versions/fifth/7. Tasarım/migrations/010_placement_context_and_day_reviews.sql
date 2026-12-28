-- Only placements recorded from this release onward carry a recorded class and guardian.
CREATE TABLE internship_context (
    internship_id INTEGER PRIMARY KEY REFERENCES internships(id),
    department_id INTEGER NOT NULL REFERENCES departments(id),
    department_name TEXT NOT NULL,
    class_id INTEGER NOT NULL REFERENCES school_classes(id),
    class_name TEXT NOT NULL,
    category_name TEXT NOT NULL,
    guardian_name TEXT NOT NULL
);
CREATE TRIGGER capture_internship_context AFTER INSERT ON internships
BEGIN
    INSERT INTO internship_context
    SELECT NEW.id, d.id, d.name, c.id, c.name, cat.name, g.full_name
    FROM students s JOIN departments d ON d.id = s.department_id
    JOIN school_classes c ON c.id = s.class_id JOIN class_categories cat ON cat.id = c.category_id
    JOIN guardians g ON g.id = s.guardian_id WHERE s.id = NEW.student_id;
END;

CREATE TABLE attendance_day_reviews (
    student_id INTEGER NOT NULL REFERENCES students(id),
    date TEXT NOT NULL,
    status TEXT NOT NULL CHECK(status IN ('present','absent','excused','late')),
    evidence TEXT NOT NULL,
    reviewed_by INTEGER NOT NULL REFERENCES users(id),
    reviewed_at INTEGER NOT NULL,
    PRIMARY KEY (student_id, date)
);
CREATE INDEX attendance_live_date ON attendance(date, internship_id) WHERE archived_at IS NULL;
