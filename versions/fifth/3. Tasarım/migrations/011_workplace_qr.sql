-- Each site has its own print code. Rotation leaves past observations intact.
CREATE TABLE qr_stations (
    workplace_id INTEGER PRIMARY KEY REFERENCES workplaces(id),
    code TEXT UNIQUE CHECK(code IS NULL OR length(code)=40),
    revision INTEGER NOT NULL DEFAULT 1,
    updated_at INTEGER NOT NULL
);
CREATE TABLE qr_days (
    id INTEGER PRIMARY KEY,
    internship_id INTEGER NOT NULL REFERENCES internships(id),
    workplace_id INTEGER NOT NULL REFERENCES workplaces(id),
    day TEXT NOT NULL,
    entered_at INTEGER NOT NULL,
    exited_at INTEGER CHECK(exited_at IS NULL OR exited_at>=entered_at),
    decision TEXT NOT NULL DEFAULT 'pending' CHECK(decision IN ('pending','approved','rejected')),
    reviewed_by INTEGER REFERENCES users(id),
    reviewed_at INTEGER,
    attendance_id INTEGER UNIQUE REFERENCES attendance(id),
    UNIQUE(internship_id,day),
    CHECK((decision='pending')=(reviewed_by IS NULL)),
    CHECK((decision='pending')=(reviewed_at IS NULL)),
    CHECK((decision='approved')=(attendance_id IS NOT NULL)),
    CHECK(decision<>'approved' OR exited_at IS NOT NULL)
);
CREATE INDEX idx_qr_days_review ON qr_days(workplace_id, decision, day);
