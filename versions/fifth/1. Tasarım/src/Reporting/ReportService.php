<?php
declare(strict_types=1);

namespace STS\Reporting;

use STS\Domain\{Problem, ScorePolicy, Validate};
use STS\Infrastructure\{Audit, Config, Database};
use STS\Shared\Clock;
use STS\School\{AccessPolicy, SchoolRepository};

final class ReportService
{
    private ReportRepository $repository;
    private SchoolRepository $schools;
    private AttendanceDays $days;

    public function __construct(
        private Database $db,
        private AccessPolicy $access,
        private Config $config,
        private Audit $audit,
        private Clock $clock,
    ) {
        $this->repository = new ReportRepository($db);
        $this->schools = new SchoolRepository($db);
        $this->days = new AttendanceDays($db);
    }

    public function rows(array $actor, array $filters = []): array
    {
        $this->access->requireRole($actor, ['admin', 'teacher']);
        $from = ($filters['from'] ?? '') !== '' ? Validate::date($filters['from']) : '0001-01-01';
        $to = ($filters['to'] ?? '') !== '' ? Validate::date($filters['to']) : '9999-12-31';
        if ($from > $to) {
            throw new Problem('Başlangıç tarihi bitişten sonra olamaz.');
        }
        $status = Validate::text($filters['status'] ?? '', 'Devam durumu', 20, false);
        if (!in_array($status, ['', 'present', 'absent', 'late', 'excused'], true)) {
            throw new Problem('Geçersiz devam filtresi.');
        }

        $result = [];
        foreach ($this->access->list($actor, $filters) as $placement) {
            $row = [];
            foreach ([
                'id', 'school_name', 'department_name', 'class_name', 'category_name',
                'student_no', 'student_name', 'workplace_name', 'teacher_name', 'term_name', 'status',
            ] as $key) {
                $row[$key] = $placement[$key] ?? '';
            }
            $m = $this->repository->metrics((int) $placement['id'], $from, $to);
            $row = array_merge($row, $m);
            foreach (['present', 'absent', 'late', 'excused'] as $attendanceStatus) {
                if ($status !== '' && $status !== $attendanceStatus) {
                    $row['days_' . $attendanceStatus] = 0;
                }
            }
            $row['risk_signal'] = $m['days_absent'] > 0
                ? 'Kayıtlı devamsızlık: ' . $m['days_absent'] . '; insan incelemesi önerilir.'
                : 'Kayıtlı devamsızlık yok.';
            foreach (['workplace_score' => 'İşletme puanı', 'teacher_score' => 'Okul puanı'] as $key => $label) {
                if ($m[$key] !== null && $m[$key] < 50) {
                    $row['risk_signal'] .= ' 50 altında değerlendirme (öneri eşiği): ' . $label . '.';
                }
            }
            $row['illustrative_grade'] = $this->config->showIllustrativeGrade
                && $m['workplace_score'] !== null
                && $m['teacher_score'] !== null
                ? ScorePolicy::illustrative($m['workplace_score'], $m['teacher_score'], $this->config->workplaceWeight, $this->config->schoolWeight)
                : null;
            $result[] = $row;
        }
        return $result;
    }

    public function filterOptions(array $actor, ?int $selectedClassId = null): array
    {
        $this->access->requireRole($actor, ['admin', 'teacher']);
        $options = [
            'schools' => [],
            'departments' => [],
            'classes' => [],
            'students' => [],
            'teachers' => [],
            'workplaces' => [],
            'terms' => [],
        ];
        foreach ($this->access->list($actor, ['archived' => 'all']) as $p) {
            $options['schools'][(int) $p['school_id']] = $p['school_name'];
            if ($p['class_id'] !== null) {
                $options['departments'][(int) $p['department_id']] = $p['department_name'];
                $options['classes'][(int) $p['class_id']] = $p['class_name'] . ' (' . $p['category_name'] . ')';
            }
            $options['students'][(int) $p['student_id']] = $p['student_name'] . (($p['student_no'] ?? '') !== '' ? ' · ' . $p['student_no'] : '');
            $options['teachers'][(int) $p['teacher_id']] = $p['teacher_name'];
            $options['workplaces'][(int) $p['workplace_id']] = $p['workplace_name'];
            $options['terms'][(int) $p['term_id']] = $p['term_name'] . (!empty($p['term_archived_at']) ? ' (Arşiv)' : '');
        }
        $teacherSchoolId = null;
        if (($actor['role'] ?? '') === 'teacher') {
            $teacherRow = $this->schools->teacherByUserId((int) $actor['id']);
            $teacherSchoolId = $teacherRow ? (int) $teacherRow['school_id'] : -1;
        }
        if ($selectedClassId !== null && !isset($options['classes'][$selectedClassId])) {
            $class = $this->schools->classById($selectedClassId);
            if ($class !== null && ($teacherSchoolId === null || (int) $class['school_id'] === $teacherSchoolId)) {
                $options['classes'][$selectedClassId] = $class['name'] . ' (' . $class['category_name'] . ')';
            }
        }
        if ($teacherSchoolId !== -1) {
            foreach ($this->schools->listSchools(true) as $school) {
                if ($teacherSchoolId === null || (int) $school['id'] === $teacherSchoolId) {
                    $options['schools'][(int) $school['id']] = $school['name'];
                }
            }
            foreach ($this->schools->listAllTerms($teacherSchoolId) as $tm) {
                $tid = (int) $tm['id'];
                if (!isset($options['terms'][$tid])) {
                    $options['terms'][$tid] = $tm['name'] . (!empty($tm['archived_at']) ? ' (Arşiv)' : '');
                }
            }
        }
        return $options;
    }

    public function calendar(array $actor, int $studentId, string $month): array
    {
        $from = Validate::date($month . '-01');
        $to = (new \DateTimeImmutable($from))->format('Y-m-t');
        $placements = $this->access->list($actor, ['student_id' => $studentId, 'archived' => 'all']);
        $days = $this->days->inScope(array_column($placements, 'id'), $from, $to);
        return array_map(static fn(array $day): string => $day['status'], $days[$studentId] ?? []);
    }

    public function monthly(array $actor, string $month, array $filters = []): array
    {
        $this->access->requireRole($actor, ['admin', 'teacher']);
        $from = Validate::date($month . '-01');
        $to = (new \DateTimeImmutable($from))->format('Y-m-t');
        $placements = $this->access->list($actor, $filters + ['archived' => 'all']);
        $selected = [];
        $result = [];
        foreach ($placements as $p) {
            if ($p['start_date'] > $to || ($p['ended_at'] ?? $p['end_date']) < $from) {
                continue;
            }
            $selected[$p['id']] = $p;
            $result[$p['student_id']] ??= [
                'student_id' => $p['student_id'], 'student_name' => $p['student_name'],
                'student_no' => $p['student_no'], 'absent' => 0, 'review' => 0, 'recorded' => 0, 'conflicts' => [],
            ];
        }
        foreach ($this->days->inScope(array_keys($selected), $from, $to) as $student => $dates) {
            foreach ($dates as $date => $day) {
                $result[$student]['recorded']++;
                if ($day['status'] === 'absent') {
                    $result[$student]['absent']++;
                }
                if ($day['status'] === 'review') {
                    $result[$student]['review']++;
                    $sources = [];
                    foreach ($day['sources'] as $placement => $status) {
                        $sources[] = ['name' => $selected[$placement]['workplace_name'], 'status' => $status];
                    }
                    $result[$student]['conflicts'][$date] = ['sources' => $sources, 'evidence' => $day['evidence'],
                        'complete' => $day['complete']];
                }
            }
        }
        usort($result, static fn(array $a, array $b): int =>
            ($b['absent'] <=> $a['absent']) ?: strcmp($a['student_name'], $b['student_name']) ?: ($a['student_id'] <=> $b['student_id']));
        return $result;
    }

    public function reviewDay(array $actor, int $studentId, string $date, string $status, string $evidence): void
    {
        $this->access->requireRole($actor, ['admin']);
        $date = Validate::date($date);
        if (!in_array($status, ['present', 'absent', 'late', 'excused'], true)) {
            throw new Problem('Gün sonucunu seçin.');
        }
        $this->db->transaction(function () use ($actor, $studentId, $date, $status, $evidence): void {
            $placements = $this->access->list($actor, ['student_id' => $studentId, 'archived' => 'all']);
            $day = $this->days->inScope(array_column($placements, 'id'), $date, $date)[$studentId][$date] ?? null;
            if (!$day || $day['status'] !== 'review' || !hash_equals($day['evidence'], $evidence)) {
                throw new Problem('İnceleme kayıtları değişti. Güncel raporu açın.', 409);
            }
            $this->db->execute('INSERT INTO attendance_day_reviews(student_id,date,status,evidence,reviewed_by,reviewed_at)
                VALUES(?,?,?,?,?,?) ON CONFLICT(student_id,date) DO UPDATE SET status=excluded.status,
                evidence=excluded.evidence, reviewed_by=excluded.reviewed_by, reviewed_at=excluded.reviewed_at',
                [$studentId, $date, $status, $evidence, $actor['id'], $this->clock->now()]);
            $this->audit->record((int) $actor['id'], 'attendance_day_reviewed', 'student', $studentId,
                ['date' => $date, 'sources' => $day['sources']], ['date' => $date, 'status' => $status]);
        });
    }

    public function monthlyCsv(array $actor, string $month, array $filters): string
    {
        $rows = [];
        foreach ($this->monthly($actor, $month, $filters) as $r) {
            $rows[] = [$month, $r['student_no'], $r['student_name'], $r['recorded'], $r['absent'], $r['review'], implode(', ', array_keys($r['conflicts']))];
        }
        return Csv::encode(['Ay', 'Öğrenci No', 'Öğrenci', 'Kayıtlı gün', 'Kesin devamsız gün', 'İncelemedeki gün', 'İnceleme tarihleri'], $rows);
    }

    public function csv(array $actor, array $filters = []): string
    {
        $rows = $this->rows($actor, $filters);
        $headers = [
            'Staj', 'Okul', 'Alan', 'Sınıf', 'Kategori', 'Öğrenci No', 'Öğrenci',
            'İşletme', 'Öğretmen', 'Dönem', 'Staj Durumu',
            'Geldi', 'Gelmedi', 'İzinli', 'Geç',
            'Sunulan rapor', 'Onaylı rapor', 'Ziyaret',
            'İşletme puanı', 'Öğrenci puanı', 'Okul puanı',
            'İnceleme göstergesi', 'Örnek ağırlıklı puan (resmî değil)',
        ];
        return Csv::encode($headers, array_map('array_values', $rows));
    }
}
