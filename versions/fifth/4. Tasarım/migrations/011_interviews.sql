CREATE TABLE workplace_interviews (
    id INTEGER PRIMARY KEY,
    student_id INTEGER NOT NULL REFERENCES students(id),
    workplace_id INTEGER NOT NULL REFERENCES workplaces(id),
    workplace_name TEXT NOT NULL,
    date TEXT NOT NULL CHECK(
        date GLOB '[0-9][0-9][0-9][0-9]-[0-9][0-9]-[0-9][0-9]'
        AND date >= '0001-01-01'
        AND date(date, '+0 days') IS date
    ),
    status TEXT NOT NULL DEFAULT 'pending' CHECK(status IN ('pending', 'positive', 'negative', 'withdrawn')),
    note TEXT NOT NULL DEFAULT '' CHECK(length(note) <= 300),
    version INTEGER NOT NULL DEFAULT 1 CHECK(version >= 1),
    archived_at INTEGER,
    UNIQUE(student_id, workplace_id, date)
);

CREATE INDEX workplace_interviews_student_date ON workplace_interviews(student_id, date DESC, id DESC);
