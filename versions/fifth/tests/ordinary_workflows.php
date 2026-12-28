<?php
declare(strict_types=1);

namespace STS\Tests;

require_once __DIR__ . '/tracking_and_security.php';

function runOrdinaryWorkflowsSuite(): array
{
    $suite = new SuiteRunner('ordinary_workflows');
    $suite->add('Transfer chronology rejects overlap and permits same-day handoff', static function (): void {
        $env = new TestEnv();
        try {
            $app = $env->app;
            $f = buildTrackingFixture($env);
            $student = $f['student_res']['student_id'];
            $transfer = [
                'workplace_id' => $app->school->createWorkplace($env->admin, $f['school_id'], [
                    'name' => 'Yeni işletme', 'department_id' => $f['department_id'], 'quota' => 1,
                ]),
                'ended_at' => '2026-10-12',
                'end_reason' => 'Nakil',
            ];
            $before = $app->schoolRepository->activeInternshipForStudent($student);
            Assert::problem(static fn() => $app->school->transferInternship($env->admin, $student,
                $transfer + ['start_date' => '2026-10-11']), 422);
            Assert::same($before, $app->schoolRepository->activeInternshipForStudent($student));
            Assert::same(1, count($app->school->studentDetail($env->admin, $student)['history']));
            $id = $app->school->transferInternship($env->admin, $student, $transfer);
            $after = $app->schoolRepository->activeInternshipForStudent($student);
            Assert::same($id, (int) $after['id']);
            Assert::same($transfer['ended_at'], $after['start_date']);
        } finally {
            $env->cleanup();
        }
    });
    $suite->add('Filtered report and CSV count only live, in-range absences in the review signal', static function (): void {
        $env = new TestEnv(strtotime('2026-11-10 UTC'));
        try {
            $app = $env->app;
            $f = buildTrackingFixture($env);
            $iid = $f['internship_id'];
            foreach ([25 => 'absent', 26 => 'absent', 27 => 'present', 28 => 'absent', 29 => 'absent'] as $day => $status) {
                $id = $app->tracking->saveAttendance($f['official'], $iid, ['date' => "2026-10-{$day}", 'status' => $status]);
                if ($day === 28) {
                    $app->tracking->archiveAttendance($f['official'], $iid, $id, 1, true);
                }
            }
            $filters = ['from' => '2026-10-26', 'to' => '2026-10-29', 'status' => 'present'];
            $row = $app->reports->rows($f['teacher'], $filters)[0];
            Assert::same(1, $row['days_present']);
            Assert::same(0, $row['days_absent']);
            Assert::contains('Kayıtlı devamsızlık: 2;', $row['risk_signal']);
            [$header, $record] = array_map(static fn($line) => str_getcsv($line, ',', '"', ''),
                explode("\r\n", trim($app->reports->csv($f['teacher'], $filters))));
            Assert::same(23, count($header));
            Assert::same(count($header), count($record));
            $cells = array_combine($header, $record);
            Assert::same('0', $cells['Gelmedi']);
            Assert::same($row['risk_signal'], $cells['İnceleme göstergesi']);
            $filters['from'] = '2026-10-27';
            $filters['to'] = '2026-10-28';
            Assert::same('Kayıtlı devamsızlık yok.', $app->reports->rows($f['teacher'], $filters)[0]['risk_signal']);
        } finally {
            $env->cleanup();
        }
    });
    return $suite->run();
}
