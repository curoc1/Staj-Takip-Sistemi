<?php
declare(strict_types=1);

namespace STS\Tests;

require_once __DIR__ . '/tracking_and_security.php';

function runAccountLifecycleSuite(): array
{
    $suite = new SuiteRunner('FifthVersion account lifecycle');
    $suite->add('Teacher edit, separate teacher/guardian identity and child reassignment with an existing session', static function (): void {
        $env = new TestEnv();
        try {
            $app = $env->app;
            $a = $env->admin;
            $f = buildTrackingFixture($env);
            $first = $f['student_res'];
            $sibling = $app->school->createStudentWithGuardian($a, [
                'class_id' => $f['class_id'], 'full_name' => 'Örnek Kardeş', 'student_no' => '102',
                'email' => 'kardes@example.test', 'guardian_phone' => $first['guardian_phone'],
            ]);
            $phone = '5051112223';
            Assert::problem(fn() => $app->school->createTeacher($a, $f['school_id'], [
                'full_name' => 'Çakışan Hesap', 'username' => '0' . $first['guardian_phone'],
                'email' => 'cakisma@example.test',
            ]), 409);
            $teacher = $app->schoolRepository->teacherByUserId((int) $f['teacher']['id']);
            $app->school->updateTeacher($a, (int) $teacher['id'], ['full_name' => 'Örnek Kişi', 'phone' => $phone, 'email' => 'kisi@example.test']);
            $app->school->updateGuardian($a, $first['guardian_id'], ['full_name' => 'Örnek Kişi', 'phone' => $phone]);
            $oldGuardian = $app->auth->login($phone, 'GuardianPass12');
            Assert::same(2, count($app->schoolRepository->childrenOfGuardianUser((int) $oldGuardian['id'])));
            Assert::problem(fn() => $app->auth->login($first['guardian_phone'], 'GuardianPass12'), 401);
            Assert::same('teacher', $app->auth->login('kisi@example.test', 'TeacherPass12')['role']);
            $app->admin->setState($a, (int) $f['teacher']['id'], 'inactive');
            Assert::problem(fn() => $app->auth->login('kisi@example.test', 'TeacherPass12'), 401);
            Assert::same('guardian', $app->auth->login($phone, 'GuardianPass12')['role']);
            $change = ['guardian_phone' => '5051112224', 'guardian_full_name' => 'Yeni Veli', 'previous_guardian_id' => $first['guardian_id']];
            $new = $app->school->reassignGuardian($a, $first['student_id'], $change);
            Assert::problem(fn() => $app->school->reassignGuardian($a, $first['student_id'], $change), 409);
            Assert::problem(fn() => $app->school->studentDetail($oldGuardian, $first['student_id']), 403);
            Assert::problem(fn() => $app->access->internship($oldGuardian, $f['internship_id']), 403);
            Assert::same($sibling['student_id'], (int) $app->school->studentDetail($oldGuardian, $sibling['student_id'])['student']['id']);
            $newGuardian = $app->auth->login($new['guardian_phone'], $new['guardian_password']);
            Assert::same($first['student_id'], (int) $app->school->studentDetail($newGuardian, $first['student_id'])['student']['id']);
            Assert::problem(fn() => $app->school->studentDetail($newGuardian, $sibling['student_id']), 403);
            Assert::problem(fn() => $app->school->guardianProfile($newGuardian, $first['guardian_id']), 403);
            Assert::same(2, count($app->db->all('SELECT * FROM guardian_relationships WHERE student_id=?', [$first['student_id']])));
            $app->admin->setState($a, (int) $oldGuardian['id'], 'inactive');
            Assert::problem(fn() => $app->auth->login($phone, 'GuardianPass12'), 401);
            Assert::same($first['guardian_id'], (int) $app->schoolRepository->studentById($sibling['student_id'])['guardian_id']);
        } finally {
            $env->cleanup();
        }
    });
    $suite->add('Recovery proof, failure/retry, expiry, email change and single-use redemption', static function (): void {
        $env = new TestEnv();
        try {
            $app = $env->app;
            $f = buildTrackingFixture($env);
            $g = $f['guardian'];
            $uid = (int) $g['id'];
            $a = $env->admin;
            $id = $f['student_res']['guardian_id'];
            Assert::problem(fn() => $app->recovery->request($a, $uid), 422, 'kayıtlı değil');
            $contact = ['phone' => $g['phone_login'], 'full_name' => 'Örnek Veli', 'email' => 'veli@example.test'];
            $app->school->updateGuardian($a, $id, $contact);
            $dir = $env->runtime . '/recovery-mailbox';
            touch($dir);
            Assert::problem(fn() => $app->recovery->request($a, $uid), 503);
            unlink($dir);
            Assert::same(null, $app->db->one('SELECT user_id FROM recovery_requests WHERE user_id = ?', [$uid]));
            $app->recovery->request($a, $uid);
            $proof = $env->recoveryCode($contact['email']);
            Assert::problem(fn() => $app->recovery->complete('reset', $proof, 'NewPassForTest9'), 422);
            $app->recovery->complete('verify', $proof);
            Assert::problem(fn() => $app->recovery->complete('verify', $proof), 422);
            $app->recovery->request($a, $uid);
            $expired = $env->recoveryCode($contact['email']);
            $env->clock->advance(901);
            Assert::problem(fn() => $app->recovery->complete('reset', $expired, 'NewPassForTest9'), 422);
            $app->recovery->request($a, $uid);
            $oldAddress = $env->recoveryCode($contact['email']);
            $contact['email'] = 'yeniveli@example.test';
            $app->school->updateGuardian($a, $id, $contact);
            Assert::problem(fn() => $app->recovery->complete('reset', $oldAddress, 'NewPassForTest9'), 422);
            $reset = $env->verifiedResetCode($app->auth->user($uid));
            Assert::same($uid, (int) $app->auth->login($g['phone_login'], 'GuardianPass12')['id']);
            $app->recovery->complete('reset', $reset, 'NewPassForTest9');
            Assert::problem(fn() => $app->recovery->complete('reset', $reset, 'NextPassForTest9'), 422);
            Assert::same((int) $g['auth_version'] + 1, (int) $app->auth->login($g['phone_login'], 'NewPassForTest9')['auth_version']);
        } finally {
            $env->cleanup();
        }
    });
    return $suite->run();
}
