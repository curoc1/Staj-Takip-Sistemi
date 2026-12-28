<?php
declare(strict_types=1);

namespace STS\Tests;

require_once __DIR__ . '/tracking_and_security.php';

use STS\Http\{Kernel, Session};

function runClassRosterSuite(): array
{
    // Buffer the suite output so CLI requests can send headers and start sessions.
    ob_start();
    $env = new TestEnv();
    try {
        $app = $env->app;
        $f = buildTrackingFixture($env);
        $admin = $env->admin;
        $class = $f['class_id'];
        $school = $f['school_id'];
        $dept = $f['department_id'];
        $otherDept = $app->school->createDepartment($admin, $school, ['name' => 'Elektrik']);
        $empty = $app->school->createClass($admin, $otherDept, [
            'category_id' => $app->schoolRepository->classById($class)['category_id'], 'name' => '12/B',
        ]);
        $kernel = new Kernel($app);
        $session = new Session($app->config, $env->clock);
        $session->login($admin);
        $request = static function (string $url, array $post = [], int $expected = 200) use ($kernel): string {
            $_SERVER['REQUEST_METHOD'] = $post ? 'POST' : 'GET';
            $_SERVER['REQUEST_URI'] = $url;
            parse_str(parse_url($url, PHP_URL_QUERY) ?? '', $_GET);
            $_POST = $post;
            ob_start();
            try {
                $kernel->handle();
                Assert::same($expected, http_response_code(), $url);
                return (string) ob_get_contents();
            } finally {
                ob_end_clean();
            }
        };

        $suite = new SuiteRunner('class_roster');
        $suite->add('Empty class stays selected on filter and exports only the CSV header', static function () use (
            $request, $empty, $session, $admin, $f, $app
        ): void {
            foreach ([$admin, $f['teacher']] as $actor) {
                $session->login($actor);
                $report = $request("/reports?class_id=$empty&archived=all");
                preg_match('/<select[^>]+name="class_id"[^>]*>(.*?)<\/select>/s', $report, $select);
                Assert::true(preg_match('/<option value="(\d+)" selected>12\/B/', $select[1], $option) === 1,
                    'Empty class missing from selected report options');
                Assert::same((string) $empty, $option[1]);
                Assert::true(preg_match('/name="archived" value="(all)"/', $report, $archive) === 1);
                $query = http_build_query(['class_id' => $option[1], 'archived' => $archive[1]]);
                $filtered = $request('/reports?' . $query);
                Assert::contains('0 Staj Kaydı', $filtered);
                preg_match('/href="([^"]+)" download/', $filtered, $export);
                $csvUrl = html_entity_decode($export[1]);
                Assert::same('/reports.csv?' . $query, $csvUrl);
                Assert::same(1, count(explode("\n", trim($request($csvUrl)))));
            }
            $foreignSchool = $app->school->createSchool($admin, ['name' => 'Başka Okul']);
            $foreignDept = $app->school->createDepartment($admin, $foreignSchool, ['name' => 'Alan']);
            $foreign = $app->school->createClass($admin, $foreignDept, [
                'category_id' => $app->school->createCategory($admin, $foreignSchool, ['name' => 'ATP']),
                'name' => 'Başka Okul Sınıfı',
            ]);
            Assert::notContains('Başka Okul Sınıfı', $request("/reports?class_id=$foreign"));
            $session->login($admin);
        });

        $suite->add('Archive navigation preserves list context down to the roster and back', static function () use (
            $request, $school, $dept, $class
        ): void {
            foreach ([['/schools', "/schools/$school"], ["/schools/$school", "/departments/$dept"],
                ["/departments/$dept", "/classes/$class"]] as [$parent, $child]) {
                $page = $request($parent . '?archived=1');
                $main = substr($page, strpos($page, '<main '));
                Assert::same(2, substr_count($main, 'href="' . $child . '?archived=1"'), 'Both entry links retain context');
                $html = $request($child . '?archived=1');
                Assert::contains('aria-label="Bir üst sayfaya dön" href="' . $parent . '?archived=1"', $html);
                Assert::contains('class="breadcrumbs__link" href="' . $parent . '?archived=1"', $html);
            }
            $roster = $request("/classes/$class?archived=1");
            Assert::contains("href=\"/schools/$school?archived=1\" data-ancestor", $roster);
            Assert::contains("href=\"/departments/$dept?archived=1\" data-ancestor", $roster);
            Assert::contains("aria-label=\"Bir üst sayfaya dön\" href=\"/departments/$dept\"", $request("/classes/$class"));
        });

        $suite->add('School actions, edit and archive controls preserve role access', static function () use (
            $request, $session, $admin, $app, $school, $dept, $class, $f
        ): void {
            $session->login($admin);
            $request("/schools/$school?tab=placements", [], 303);
            $page = $request("/schools/$school");
            Assert::notContains('tab=placements', $page);
            Assert::notContains('tab=placements', $request('/schools'));
            Assert::contains('Alanlar / Bölümler', $page);
            Assert::contains('Staja yerleştirilen', $page);
            $page = $request("/departments/$dept?tab=teachers");
            Assert::contains('data-open-create="edit-teacher-', $page);
            Assert::contains('action="/teachers/', $page);
            Assert::notContains('gönderim</span>', $page);
            Assert::contains('data-confirm-target="Ayşe Öğretmen"', $page);
            $page = $request("/departments/$dept");
            Assert::contains('action="/classes/' . $class . '/update"', $page);
            Assert::contains('type="submit" disabled aria-haspopup="dialog" data-confirm-target="12/A"', $page);
            Assert::contains('type="submit" disabled aria-haspopup="dialog" data-confirm-target="admin"', $page);
            $page = $request("/classes/$class");
            Assert::contains('data-confirm-target="Efe Yılmaz"', $page);
            Assert::contains('href="/guardians/' . $f['student_res']['guardian_id'] . '"', $page);
            $session->login($f['teacher']);
            Assert::notContains('data-open-create="edit-teacher-', $request("/departments/$dept?tab=teachers"));
            Assert::notContains('tab=placements', $request("/schools/$school"));
            $session->login($admin);
        });

        $rosterRow = static function (bool $archived = false) use ($request, $class): array {
            $html = $request("/classes/$class" . ($archived ? "?archived=1" : ""));
            Assert::true(preg_match('/<tr[^>]+data-filter-text="([^"]*)"[^>]*>(.*?)<\/tr>/s', $html, $row) === 1);
            return $row;
        };
        $studentState = static fn(string $state) => $app->admin->setState($admin, $f['student']['id'], $state);
        $suite->add('Roster search indexes the visible student status', static function () use ($rosterRow, $studentState): void {
            foreach (['inactive' => 'Pasif', 'archived' => 'Arşivli'] as $state => $label) {
                $studentState($state);
                [, $search, $row] = $rosterRow($state === 'archived');
                Assert::contains(">$label<", $row);
                Assert::contains($label, $search);
            }
        });
        $suite->add('Roster search accepts the displayed guardian phone and its digits', static function () use ($rosterRow): void {
            [, $search, $row] = $rosterRow(true);
            Assert::contains('>506 123 45 67<', $row);
            Assert::contains('506 123 45 67', $search);
            Assert::contains('5061234567', $search);
        });
        $suite->add('Assignment shortcut follows student eligibility', static function () use (
            $app, $admin, $f, $studentState, $rosterRow
        ): void {
            $studentState('active');
            Assert::notContains('#assign"', $rosterRow()[2]);
            $app->school->archiveInternship($admin, $f['internship_id'], true);
            foreach (['active' => true, 'inactive' => false, 'archived' => false] as $state => $eligible) {
                $studentState($state);
                Assert::same($eligible, str_contains($rosterRow($state === 'archived')[2], '#assign"'), $state);
            }
        });
        $suite->add('Enrollment checks opening hierarchy independently of selected class', static function () use (
            $request, $session, $admin, $app, $class, $dept, $school, $empty
        ): void {
            $session->login($admin);
            $payload = ['_csrf' => $session->csrf(), 'class_id' => $empty, 'full_name' => 'Test Öğrenci',
                'student_no' => '205', 'email' => 'new@example.test', 'guardian_phone' => '5061234567'];
            $enrolled = static fn() => $app->db->one('SELECT class_id FROM students WHERE student_no = ?', ['205']);
            $app->school->archiveDepartment($admin, $dept, true);
            $request("/classes/$class/students/create", $payload, 303);
            Assert::same(null, $enrolled(), 'Archived origin allowed enrollment in a different department');
            Assert::notContains('data-open-create="create-class-student"', $request("/classes/$class"));
            Assert::notContains('id="create-class-student"', $request("/classes/$class"));
            $app->school->archiveDepartment($admin, $dept, false);
            $app->school->archiveSchool($admin, $school, true);
            Assert::notContains('id="create-class-student"', $request("/classes/$class"));
            Assert::notContains('id="create-dept-student"', $request("/departments/$dept"));
            $request("/departments/$dept/students/create", ['class_id' => $class] + $payload, 303);
            Assert::same(null, $enrolled());
            $app->school->archiveSchool($admin, $school, false);
            Assert::contains('id="create-class-student"', $request("/classes/$class"));
            $request("/classes/$class/students/create", $payload, 303);
            Assert::same($empty, $enrolled()['class_id']);
        });
        $suite->add('Department enrollment retry, student list, archive filter and role scope', static function () use (
            $request, $session, $admin, $app, $class, $dept, $otherDept, $f
        ): void {
            $session->login($admin);
            $payload = ['_csrf' => $session->csrf(), 'class_id' => $class, 'full_name' => 'Alan Liste Deneme',
                'student_no' => '101', 'email' => 'alan-liste@example.test', 'guardian_phone' => '5061234567'];
            $request("/departments/$dept/students/create", $payload, 303);
            $retry = $request("/departments/$dept?tab=classes");
            Assert::true((bool) preg_match('/<dialog id="create-dept-student"[^>]+data-reopen-create/', $retry));
            Assert::contains('value="alan-liste@example.test"', $retry);
            $payload['student_no'] = '206';
            $request("/departments/$dept/students/create", $payload, 303);
            $list = "/departments/$dept?tab=students";
            $nameLink = '>Alan Liste Deneme</a>';
            Assert::same(1, substr_count($request($list), $nameLink));
            Assert::same(1, substr_count($request("/classes/$class"), $nameLink));
            Assert::notContains($nameLink, $request("/departments/$otherDept?tab=students"));
            $session->login($f['teacher']);
            Assert::contains($nameLink, $request($list));
            Assert::notContains('data-open-create="create-dept-student"', $request($list));
            $app->admin->setState($admin, (int) $f['student']['id'], 'active');
            foreach (['student', 'guardian', 'official'] as $role) {
                $session->login($app->auth->user((int) $f[$role]['id']));
                Assert::notContains($nameLink, $request($list, [], 403));
            }
            $session->login($admin);
            $id = $app->db->one('SELECT user_id FROM students WHERE class_id = ? AND student_no = ?', [$class, '206'])['user_id'];
            $app->admin->setState($admin, (int) $id, 'archived');
            Assert::notContains($nameLink, $request($list));
            Assert::same(1, substr_count($request($list . '&archived=1'), $nameLink));
        });
        return $suite->run();
    } finally {
        session_write_close();
        $env->cleanup();
        ob_end_flush();
    }
}
