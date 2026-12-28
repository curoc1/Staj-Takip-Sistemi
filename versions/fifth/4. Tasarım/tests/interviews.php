<?php
declare(strict_types=1);

namespace STS\Tests;

require_once __DIR__ . '/fixtures.php';

use STS\Http\Session;
use STS\School\InterviewService;

function interviewFixture(TestEnv $env): array
{
    $school = $env->app->school;
    $admin = $env->admin;
    $schoolId = $school->createSchool($admin, ['name' => 'Örnek Meslek Lisesi']);
    $departmentId = $school->createDepartment($admin, $schoolId, ['name' => 'Bilişim']);
    $categoryId = $school->createCategory($admin, $schoolId, ['name' => 'ATP']);
    $classId = $school->createClass($admin, $departmentId, ['name' => '12/A', 'category_id' => $categoryId]);
    $student = $school->createStudentWithGuardian($admin, [
        'class_id' => $classId,
        'full_name' => 'Örnek Öğrenci',
        'student_no' => '101',
        'email' => 'student@example.test',
        'guardian_full_name' => 'Örnek Veli',
        'guardian_phone' => '5301112277',
    ]);
    $workplaceId = $school->createWorkplace($admin, $schoolId, [
        'name' => 'Örnek İşletme', 'department_id' => $departmentId,
    ]);

    return compact('schoolId', 'departmentId', 'categoryId', 'classId', 'student', 'workplaceId');
}

function interviewForm(array $fixture, string $date = '2026-10-28'): array
{
    return ['action' => 'plan', 'workplace_id' => $fixture['workplaceId'], 'date' => $date];
}

function runInterviewsSuite(): array
{
    $suite = new SuiteRunner('interviews');
    $suite->add('Planning and a positive result leave placement to the normal assignment workflow', static function (): void {
        $env = new TestEnv(strtotime('2026-10-27 21:00:00 UTC'));
        try {
            $f = interviewFixture($env);
            $app = $env->app;
            $admin = $env->admin;
            $studentId = $f['student']['student_id'];
            Assert::true(class_exists(InterviewService::class), 'The interview module is available');
            $service = new InterviewService($app);
            Assert::same('2026-10-28', $service->panel($admin, $studentId)['today']);
            Assert::same('Görüşme kaydedildi.', $service->save($admin, $studentId, interviewForm($f)));
            $row = $service->panel($admin, $studentId)['upcoming'][0];
            Assert::same('pending', $row['status']);
            Assert::same(null, $app->schoolRepository->activeInternshipForStudent($studentId));
            Assert::same('Görüşme sonucu kaydedildi.', $service->save($admin, $studentId, [
                'action' => 'result', 'interview_id' => $row['id'], 'version' => $row['version'], 'status' => 'positive',
            ]));

            $panel = $service->panel($admin, $studentId);
            Assert::same([], $panel['upcoming']);
            Assert::same('positive', $panel['history'][0]['status']);
            Assert::true($panel['history'][0]['can_assign']);
            Assert::same([], $app->school->studentDetail($admin, $studentId)['history']);

            $teacher = $app->school->createTeacher($admin, $f['schoolId'], [
                'full_name' => 'Örnek Koordinatör', 'email' => 'teacher@example.test',
            ]);
            $termId = $app->school->createTerm($admin, $f['schoolId'], [
                'name' => '2026-2027', 'start_date' => '2026-09-01', 'end_date' => '2027-06-30',
            ]);
            $assignment = $app->school->assignInternship($admin, [
                'student_id' => $studentId, 'teacher_id' => $teacher['teacher_id'],
                'workplace_id' => $f['workplaceId'], 'term_id' => $termId,
                'start_date' => '2026-10-29', 'end_date' => '2027-06-30',
            ]);
            Assert::same($assignment, $app->schoolRepository->activeInternshipForStudent($studentId)['id']);
            Assert::false($service->panel($admin, $studentId)['history'][0]['can_assign']);
        } finally {
            $env->cleanup();
        }
    });

    $suite->add('Permissions and archive checks protect the student and workplace scope', static function (): void {
        $env = new TestEnv();
        try {
            $f = interviewFixture($env);
            $app = $env->app;
            $admin = $env->admin;
            $studentId = $f['student']['student_id'];
            $service = new InterviewService($app);
            $otherDepartment = $app->school->createDepartment($admin, $f['schoolId'], ['name' => 'Elektrik']);
            $otherSchool = $app->school->createSchool($admin, ['name' => 'Diğer Okul']);
            $outside = $app->school->createWorkplace($admin, $otherSchool, ['name' => 'Başka okul']);
            $different = $app->school->createWorkplace($admin, $f['schoolId'], [
                'name' => 'Başka alan', 'department_id' => $otherDepartment,
            ]);
            $shared = $app->school->createWorkplace($admin, $f['schoolId'], ['name' => 'Okul geneli']);
            $archived = $app->school->createWorkplace($admin, $f['schoolId'], ['name' => 'Arşivdeki işletme']);
            $app->db->execute('UPDATE workplaces SET archived_at = ? WHERE id = ?', [$env->clock->now(), $archived]);
            $roles = ['teacher', 'student', 'guardian', 'workplace'];
            foreach ($roles as $role) {
                $actor = array_replace($admin, ['role' => $role]);
                Assert::problem(fn() => $service->panel($actor, $studentId), 403);
                Assert::problem(fn() => $service->save($actor, $studentId, interviewForm($f)), 403);
            }
            $wrongAccount = array_replace($admin, ['id' => $f['student']['student_user_id']]);
            Assert::problem(fn() => $service->panel($wrongAccount, $studentId), 403);
            Assert::same([$shared, $f['workplaceId']], array_column($service->panel($admin, $studentId)['workplaces'], 'id'));
            foreach ([$outside, $different, $archived, PHP_INT_MAX] as $workplaceId) {
                Assert::problem(fn() => $service->save($admin, $studentId, ['workplace_id' => $workplaceId] + interviewForm($f)));
            }
            Assert::problem(fn() => $service->panel($admin, PHP_INT_MAX), 404);
            $service->save($admin, $studentId, interviewForm($f));
            $otherStudent = $app->school->createStudentWithGuardian($admin, [
                'class_id' => $f['classId'], 'full_name' => 'İkinci Öğrenci', 'student_no' => '102',
                'email' => 'other-student@example.test', 'guardian_phone' => '5301112277',
            ]);
            $row = $service->panel($admin, $studentId)['upcoming'][0];
            $result = ['action' => 'result', 'interview_id' => $row['id'], 'version' => 1, 'status' => 'positive'];
            Assert::same([], $service->panel($admin, $otherStudent['student_id'])['upcoming']);
            Assert::problem(fn() => $service->save($admin, $otherStudent['student_id'], $result), 404);
            $app->db->execute('UPDATE workplaces SET archived_at = ? WHERE id = ?', [$env->clock->now(), $f['workplaceId']]);
            Assert::false($service->panel($admin, $studentId)['history'][0]['can_record_result']);
            Assert::problem(fn() => $service->save($admin, $studentId, $result), 409);

            $scopes = [
                'school_classes' => $f['classId'], 'departments' => $f['departmentId'],
                'schools' => $f['schoolId'], 'class_categories' => $f['categoryId'],
                'users' => $f['student']['student_user_id'],
            ];
            foreach ($scopes as $table => $id) {
                $app->db->execute("UPDATE {$table} SET archived_at = ? WHERE id = ?", [$env->clock->now(), $id]);
                Assert::false($service->panel($admin, $studentId)['can_plan']);
                Assert::problem(fn() => $service->save($admin, $studentId, ['workplace_id' => $shared] + interviewForm($f)), 409);
                $app->db->execute("UPDATE {$table} SET archived_at = NULL WHERE id = ?", [$id]);
            }
            $app->db->execute('UPDATE users SET active = 0 WHERE id = ?', [$f['student']['student_user_id']]);
            Assert::false($service->panel($admin, $studentId)['can_plan']);
            Assert::problem(fn() => $service->save($admin, $studentId, interviewForm($f)), 409);

            $app->db->execute('UPDATE users SET active = 0 WHERE id = ?', [$admin['id']]);
            Assert::problem(fn() => $service->panel($admin, $studentId), 403);
            Assert::problem(fn() => $service->save($admin, $studentId, interviewForm($f)), 403);
        } finally {
            $env->cleanup();
        }
    });

    $suite->add('Validation, duplicate submissions and stale versions preserve history and keep notes private', static function (): void {
        $env = new TestEnv();
        try {
            $f = interviewFixture($env);
            $app = $env->app;
            $admin = $env->admin;
            $service = new InterviewService($app);
            $studentId = $f['student']['student_id'];
            $plan = interviewForm($f);
            foreach ([
                ['date' => '2026-02-29'], ['date' => '2026-10-2'], ['date' => '0000-01-01'],
                ['date' => []], ['workplace_id' => []], ['status' => 'assigned'],
                ['note' => str_repeat('ş', 301)], ['note' => []], ['action' => ['archive']],
            ] as $invalid) {
                Assert::problem(fn() => $service->save($admin, $studentId, $invalid + $plan), 422);
            }
            $note = str_repeat('ş', 280) . ' Özel görüşme notu';
            $plan['note'] = $note;
            $service->save($admin, $studentId, $plan);
            Assert::problem(fn() => $service->save($admin, $studentId, ['note' => 'Üzerine yazma'] + $plan), 409);
            $row = $service->panel($admin, $studentId)['upcoming'][0];
            $result = ['action' => 'result', 'interview_id' => $row['id'], 'version' => $row['version'], 'status' => 'negative'];
            $archive = ['action' => 'archive', 'interview_id' => $row['id'], 'version' => $row['version']];
            Assert::problem(fn() => $service->save($admin, $studentId, array_diff_key($result, ['version' => 1])), 422);
            $service->save($admin, $studentId, $result);
            Assert::problem(fn() => $service->save($admin, $studentId, ['status' => 'withdrawn'] + $result), 409);
            Assert::problem(fn() => $service->save($admin, $studentId, $archive), 409);
            $saved = $service->panel($admin, $studentId)['history'][0];
            Assert::same('negative', $saved['status']);
            Assert::same($note, $saved['note']);
            $archive['version'] = $saved['version'];
            $service->save($admin, $studentId, $archive);
            Assert::problem(fn() => $service->save($admin, $studentId, $archive), 409);
            Assert::problem(fn() => $service->save($admin, $studentId, $plan), 409);
            $saved = $service->panel($admin, $studentId)['history'][0];
            Assert::same($env->clock->now(), $saved['archived_at']);
            Assert::false($saved['can_record_result']);
            Assert::same($note, $saved['note']);
            Assert::same([], $app->db->all('PRAGMA foreign_key_check'));
            $audit = $app->db->all("SELECT * FROM audit_logs WHERE entity = 'interview' ORDER BY id");
            Assert::same(['interview_planned', 'interview_result_saved', 'interview_archived'], array_column($audit, 'action'));
            foreach ($audit as $event) {
                Assert::same($admin['id'], $event['actor_id']);
                Assert::same($row['id'], $event['entity_id']);
                Assert::notContains('note', $event['before_json'] . $event['after_json']);
                Assert::notContains('Özel görüşme notu', $event['before_json'] . $event['after_json']);
            }
            Assert::contains('"status":"pending"', $audit[1]['before_json']);
            Assert::contains('"status":"negative"', $audit[1]['after_json']);

            $service->save($admin, $studentId, ['status' => 'withdrawn'] + interviewForm($f, '2026-10-29'));
            $service->save($admin, $studentId, interviewForm($f, '2026-10-30'));
            $service->save($admin, $studentId, interviewForm($f, '2026-10-21'));
            $service->save($admin, $studentId, interviewForm($f, '2026-10-27'));
            $panel = $service->panel($admin, $studentId);
            Assert::same(['2026-10-27', '2026-10-30'], array_column($panel['upcoming'], 'date'));
            Assert::same(['2026-10-29', '2026-10-28', '2026-10-21'], array_column($panel['history'], 'date'));
            Assert::same(['withdrawn', 'negative', 'pending'], array_column($panel['history'], 'status'));
        } finally {
            $env->cleanup();
        }
    });

    $suite->add('An audit storage failure rolls back the interview and returns a Problem', static function (): void {
        $env = new TestEnv();
        try {
            $f = interviewFixture($env);
            $db = $env->app->db;
            $studentId = $f['student']['student_id'];
            $service = new InterviewService($env->app);
            $db->pdo->exec(
                "CREATE TEMP TRIGGER fail_interview_audit BEFORE INSERT ON audit_logs
                 WHEN NEW.entity = 'interview' BEGIN SELECT RAISE(ABORT, 'test audit fault'); END"
            );
            $problem = Assert::problem(fn() => $service->save($env->admin, $studentId, interviewForm($f)), 500);
            Assert::notContains('test audit fault', $problem->getMessage());
            Assert::same([], $service->panel($env->admin, $studentId)['upcoming']);
            Assert::same([], $service->panel($env->admin, $studentId)['history']);
        } finally {
            $env->cleanup();
        }
    });

    $suite->add('The standalone template renders labeled no-JS forms with CSRF and safe values', static function (): void {
        $env = new TestEnv();
        try {
            $f = interviewFixture($env);
            $studentId = $f['student']['student_id'];
            $service = new InterviewService($env->app);
            $service->save($env->admin, $studentId, ['note' => '<b>Özel</b>'] + interviewForm($f));
            $session = new Session($env->app->config, $env->clock);
            $token = $session->csrf();
            $csrfField = '<input type="hidden" name="_csrf" value="' . $token . '">';
            $render = static function (array $interviewPanel, array $interviewOld) use ($studentId, $csrfField): string {
                $e = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                ob_start();
                try {
                    require dirname(__DIR__) . '/templates/interviews.php';
                    return (string) ob_get_contents();
                } finally {
                    ob_end_clean();
                }
            };
            $panel = $service->panel($env->admin, $studentId);
            $html = $render($panel, ['note' => '</textarea><script>'] + interviewForm($f, '2026-11-02'));
            Assert::contains('id="interviews"', $html);
            Assert::same(3, substr_count($html, 'action="/students/' . $studentId . '/interviews"'));
            Assert::same(3, substr_count($html, $csrfField));
            $session->verifyCsrf($token);
            Assert::problem(fn() => $session->verifyCsrf(null), 403);
            Assert::problem(fn() => $session->verifyCsrf('wrong'), 403);
            Assert::contains('for="iv-plan-workplace"', $html);
            Assert::contains('for="iv-plan-date"', $html);
            Assert::contains('for="iv-plan-note"', $html);
            Assert::contains('value="2026-11-02"', $html);
            Assert::contains('name="version" value="1"', $html);
            Assert::contains('&lt;b&gt;Özel&lt;/b&gt;', $html);
            Assert::contains('&lt;/textarea&gt;&lt;script&gt;', $html);
            Assert::notContains('<script>', $html);
            Assert::notContains('href="#assign"', $html);

            $oldResult = [
                'action' => 'result', 'interview_id' => $panel['upcoming'][0]['id'],
                'version' => 1, 'status' => 'negative',
            ];
            $service->save($env->admin, $studentId, ['status' => 'positive'] + $oldResult);
            $html = $render($service->panel($env->admin, $studentId), $oldResult);
            Assert::contains('href="#assign"', $html);
            Assert::contains('name="version" value="2"', $html);
            Assert::contains('value="positive" selected', $html);
            Assert::notContains('value="negative" selected', $html);
        } finally {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_destroy();
            }
            $env->cleanup();
        }
    });

    return $suite->run();
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    // Keep CLI output buffered while the template case exercises the real session.
    ob_start();
    $interviewsResult = runInterviewsSuite();
    ob_end_flush();
    exit($interviewsResult['failed'] === 0 ? 0 : 1);
}
