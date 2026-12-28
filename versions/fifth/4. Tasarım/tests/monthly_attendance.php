<?php
declare(strict_types=1);

namespace STS\Tests;

require_once __DIR__ . '/tracking_and_security.php';

function runMonthlyAttendanceSuite(): array
{
    $suite = new SuiteRunner('monthly_attendance');
    $suite->add('Nakil günü, yetkili inceleme, tarih değişikliği ve kapsamlı CSV', static function (): void {
        $env = new TestEnv(strtotime('2026-11-10 UTC'));
        try {
            $app = $env->app;
            $f = buildTrackingFixture($env);
            $student = $f['student_res']['student_id'];
            $old = $f['internship_id'];
            $date = '2026-10-22';
            $app->tracking->saveAttendance($f['official'], $old, ['date' => $date, 'status' => 'present']);
            $app->tracking->saveAttendance($f['official'], $old, ['date' => '2026-10-20', 'status' => 'absent']);
            $site = $app->school->createWorkplace($env->admin, $f['school_id'], ['name' => 'Yeni yer', 'quota' => 3]);
            $other = $app->school->createTeacher($env->admin, $f['school_id'], [
                'department_id' => $f['department_id'], 'full_name' => 'İkinci öğretmen',
                'email' => 'ikinci@example.test', 'username' => 'ikinci.hoca',
            ]);
            $new = $app->school->transferInternship($env->admin, $student, [
                'ended_at' => $date, 'workplace_id' => $site, 'teacher_id' => $other['teacher_id'],
                'end_reason' => 'Örnek nakil',
            ]);
            Assert::problem(fn() => $app->school->transferInternship($env->admin, $student, [
                'source_internship_id' => $old, 'workplace_id' => $f['workplace_id'],
                'ended_at' => $date, 'end_reason' => 'Eski form',
            ]), 409);
            $app->tracking->saveAttendance($env->admin, $new, ['date' => '2026-10-23', 'status' => 'absent']);
            $id = $app->tracking->saveAttendance($env->admin, $new, ['date' => $date, 'status' => 'absent']);
            Assert::problem(fn() => $app->tracking->saveAttendance($f['official'], $new, ['date' => $date, 'status' => 'absent']), 403);
            Assert::problem(fn() => $app->tracking->saveAttendance($f['official'], $old, ['date' => '2026-10-23', 'status' => 'absent']), 409);
            $month = '2026-10';
            $get = fn(array $actor) => $app->reports->monthly($actor, $month)[0];
            $row = $get($env->admin);
            Assert::same(3, $row['recorded']);
            Assert::same(2, $row['absent']);
            Assert::same(1, $row['review']);
            Assert::same('review', $app->reports->calendar($f['student'], $student, $month)[$date]);
            $teacher = $get($f['teacher']);
            Assert::same(2, $teacher['recorded']);
            Assert::same(1, count($teacher['conflicts'][$date]['sources']));
            Assert::same(1, count($app->school->studentDetail($f['teacher'], $student)['history']));
            Assert::same(null, $app->school->studentDetail($f['teacher'], $student)['active_internship']);
            Assert::notContains('Yeni yer', $app->reports->csv($f['teacher']));
            Assert::same([], $app->reports->monthly($f['teacher'], $month, ['workplace_id' => $site]));
            Assert::contains($date, $app->reports->monthlyCsv($f['teacher'], $month, []));
            $evidence = $row['conflicts'][$date]['evidence'];
            foreach (['student', 'teacher', 'guardian', 'official'] as $role) {
                Assert::problem(fn() => $app->reports->reviewDay($f[$role], $student, $date, 'absent', $evidence), 403);
            }
            Assert::problem(fn() => $app->reports->monthlyCsv($f['guardian'], $month, []), 403);
            Assert::problem(fn() => $app->reports->reviewDay($env->admin, $student, $date, 'absent', 'outdated'), 409);
            $app->reports->reviewDay($env->admin, $student, $date, 'absent', $evidence);
            Assert::problem(fn() => $app->reports->reviewDay($env->admin, $student, $date, 'present', $evidence), 409);
            Assert::same(3, $get($env->admin)['absent']);
            Assert::same(0, $get($env->admin)['review']);
            Assert::same('absent', $app->reports->calendar($f['guardian'], $student, $month)[$date]);
            $app->tracking->saveAttendance($env->admin, $new, ['id' => $id, 'version' => 1, 'date' => $date, 'status' => 'late']);
            Assert::same(1, $get($env->admin)['review']);
            $app->tracking->saveAttendance($env->admin, $new, ['id' => $id, 'version' => 2, 'date' => $date, 'status' => 'present']);
            Assert::same(0, $get($env->admin)['review']);
            Assert::same(3, $get($env->admin)['recorded']);
            Assert::same(2, $get($env->admin)['absent']);
            Assert::true((bool) $app->db->one("SELECT id FROM audit_logs WHERE action = 'attendance_day_reviewed'"));
            $app->db->execute("UPDATE school_classes SET name='12/B' WHERE id=?", [$f['class_id']]);
            $app->db->execute("UPDATE guardians SET full_name='Güncel veli' WHERE id=?", [$f['student_res']['guardian_id']]);
            $app->db->execute("UPDATE terms SET archived_at=? WHERE id=?", [$env->clock->now(), $f['term_id']]);
            $saved = $app->schoolRepository->internship($old);
            Assert::same('12/A', $saved['class_name']);
            Assert::same('Ahmet Yılmaz', $saved['recorded_guardian_name']);
            // Emulate pre-migration placements, which deliberately have no snapshot.
            $app->db->execute('DELETE FROM internship_context WHERE internship_id=?', [$old]);
            $legacy = $app->schoolRepository->internship($old);
            Assert::same('Bu dönem için sınıf bilgisi saklanmamış', $legacy['class_name']);
            Assert::same(null, $legacy['recorded_guardian_name']);
            Assert::contains('Bu dönem için sınıf bilgisi saklanmamış', $app->reports->csv($env->admin, ['term_id' => $f['term_id']]));
        } finally {
            $env->cleanup();
        }
    });
    return $suite->run();
}
