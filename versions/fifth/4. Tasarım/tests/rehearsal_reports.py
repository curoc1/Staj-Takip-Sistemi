#!/usr/bin/env python3
"""Exercise the synthetic rehearsal's monthly review and historical report via PHP routes."""

import csv
import io
import json
import os
import re
import subprocess
import tempfile
from pathlib import Path

from http_smoke import HttpClient, PHP_BIN, ROOT, extract_csrf


def check_reports(runtime: Path) -> None:
    env = dict(os.environ, STS_RUNTIME=str(runtime))
    env.pop("STS_SMTP_APP_PASSWORD_FILE", None)
    subprocess.run([PHP_BIN, str(ROOT / "bin/console.php"), "seed-rehearsal"],
                   env=env, check=True, stdout=subprocess.DEVNULL)
    accounts = json.loads((runtime / "demo-credentials.json").read_text())

    def login(role):
        client = HttpClient("kernel:" + str(runtime))
        account = accounts[role]
        token = extract_csrf(client.get("/login")[2])
        status, _, _ = client.post("/login", {"identifier": account.get("username") or account["phone_login"],
                                               "password": account["password"], "_csrf": token})
        assert status == 303, f"Synthetic {role} login"
        return client

    admin = login("admin")
    teacher = login("teacher_bilisim")
    other = login("teacher_elektrik")
    guardian = login("guardian_yilmaz_siblings")
    student = login("student_efe")
    workplace = login("official_salih")
    report = "/reports/monthly?month=2026-10&student_id=1"

    def csv_rows(client):
        status, headers, body = client.get(report.replace("monthly?", "monthly.csv?"))
        assert status == 200 and "text/csv" in headers["content-type"]
        return list(csv.DictReader(io.StringIO(body)))

    for client in (admin, teacher):
        status, _, body = client.get(report)
        assert status == 200 and "19.10.2026 · İncelemede" in body
        assert "Salih Bilişim" in body and "Kuzey Yazılım" in body
        [row] = csv_rows(client)
        assert row["Öğrenci"] == "Efe Yılmaz" and row["Kayıtlı gün"] == "3"
        assert row["Kesin devamsız gün"] == "1" and row["İncelemedeki gün"] == "1"
    assert csv_rows(other) == []
    for client in (teacher, other):
        assert 'action="/reports/monthly/review"' not in client.get(report)[2]
    assert other.get("/internships/2")[0] == 403
    assert "Kuzey Yazılım" not in other.get("/students/1?month=2026-10")[2]
    assert "Kuzey Yazılım" not in other.get("/")[2]
    for client in (guardian, student, workplace):
        assert client.get(report)[0] == 403
        assert client.get(report.replace("monthly?", "monthly.csv?"))[0] == 403
    assert "Efe Yılmaz" in guardian.get("/")[2]
    assert guardian.get("/students/3")[0] == 403
    assert guardian.get("/internships/4")[0] == 403
    assert workplace.get("/internships/2")[0] == 403

    status, _, archive = admin.get("/reports?school_id=1&term_id=2&archived=all")
    assert status == 200 and "SBİST MTAL" in archive and "2025–2026" in archive
    assert "Bu dönem için sınıf bilgisi saklanmamış" in archive
    detail = admin.get("/internships/5")[2]
    assert "Bu dönem için sınıf bilgisi saklanmamış" in detail
    assert "Bu dönem için veli bilgisi saklanmamış" in detail

    form_html = admin.get(report)[2]
    evidence = re.search(r'name="evidence" value="([a-f0-9]{64})"', form_html)
    assert evidence
    fields = {"student_id": "1", "date": "2026-10-19", "status": "absent", "evidence": evidence.group(1)}
    action = "/reports/monthly/review"
    assert admin.post(action, fields)[0] == 403
    assert teacher.post(action, dict(fields, _csrf=extract_csrf(teacher.get(report)[2])))[0] == 403
    assert admin.post(action, dict(fields, _csrf=extract_csrf(form_html)))[0] == 303
    [reviewed] = csv_rows(teacher)
    assert reviewed["Kesin devamsız gün"] == "2" and reviewed["İncelemedeki gün"] == "0"
    assert "19.10.2026 · İncelemede" not in admin.get(report)[2]
    print("PASS monthly HTML/CSV, authorized conflict review, archived facts and five role scopes (PHP kernel)")


if __name__ == "__main__":
    with tempfile.TemporaryDirectory(prefix="rehearsal-check-", dir=ROOT) as folder:
        check_reports(Path(folder))
