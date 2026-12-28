<?php
declare(strict_types=1);

namespace STS\School;

use PDOException;
use STS\Application;
use STS\Domain\{Problem, Validate};

final class InterviewService
{
    private const STATUSES = [
        'pending' => 'Bekliyor',
        'positive' => 'Olumlu',
        'negative' => 'Olumsuz',
        'withdrawn' => 'Vazgeçildi',
    ];
    private const NOTE_LIMIT = 300;

    public function __construct(private readonly Application $app) {}

    public function panel(array $actor, int $studentId): array
    {
        try {
            $this->requireAdmin($actor);
            return $this->loadPanel($studentId);
        } catch (PDOException) {
            throw new Problem('Görüşme kayıtları görüntülenemedi. Daha sonra yeniden deneyin.', 500);
        }
    }

    private function loadPanel(int $studentId): array
    {
        $student = $this->studentContext($studentId);
        $canPlan = $student['can_plan'];
        $today = (new \DateTimeImmutable('@' . $this->app->clock->now()))
            ->setTimezone(new \DateTimeZone('Europe/Istanbul'))->format('Y-m-d');
        $workplaces = $canPlan ? $this->workplaces($student) : [];
        $eligible = array_fill_keys(array_column($workplaces, 'id'), true);
        $canAssign = $canPlan && $this->app->schoolRepository->activeInternshipForStudent($studentId) === null;
        $upcoming = [];
        $history = [];
        $rows = $this->app->db->all(
            'SELECT id, workplace_id, workplace_name, date, status, note, version, archived_at
             FROM workplace_interviews WHERE student_id = ? ORDER BY date DESC, id DESC',
            [$studentId]
        );
        foreach ($rows as $row) {
            $currentWorkplace = isset($eligible[$row['workplace_id']]);
            $row['can_archive'] = $canPlan && $row['archived_at'] === null;
            $row['can_record_result'] = $row['can_archive'] && $currentWorkplace;
            $row['can_assign'] = $canAssign && $row['can_record_result'] && $row['status'] === 'positive';
            if ($row['can_record_result'] && $row['date'] >= $today && $row['status'] === 'pending') {
                $upcoming[] = $row;
            } else {
                $history[] = $row;
            }
        }

        return [
            'can_plan' => $canPlan,
            'today' => $today,
            'workplaces' => $workplaces,
            'status_labels' => self::STATUSES,
            'note_limit' => self::NOTE_LIMIT,
            'upcoming' => array_reverse($upcoming),
            'history' => $history,
        ];
    }

    public function save(array $actor, int $studentId, array $data): string
    {
        try {
            return $this->app->db->transaction(function () use ($actor, $studentId, $data): string {
                $actorId = $this->requireAdmin($actor);
                $student = $this->studentContext($studentId);
                if (!$student['can_plan']) {
                    throw new Problem('Öğrencinin hesabı veya okul kaydı etkin olmadığı için görüşme kaydedilemez.', 409);
                }
                return match ($data['action'] ?? 'plan') {
                    'plan' => $this->plan($actorId, $studentId, $student, $data),
                    'result' => $this->change($actorId, $studentId, $student, $data, false),
                    'archive' => $this->change($actorId, $studentId, $student, $data, true),
                    default => throw new Problem('Geçerli bir görüşme işlemi seçin.'),
                };
            });
        } catch (PDOException) {
            throw new Problem('Görüşme işlemi kaydedilemedi. Daha sonra yeniden deneyin.', 500);
        }
    }

    private function requireAdmin(array $actor): int
    {
        $this->app->access->requireRole($actor, ['admin']);
        $id = $actor['id'] ?? null;
        $id = is_int($id) || is_string($id) ? filter_var($id, FILTER_VALIDATE_INT) : false;
        if ($id === false || $id < 1) {
            throw new Problem('Bu işlem için yetkiniz yok.', 403);
        }
        $this->app->access->requireRole($this->app->auth->user($id) ?? [], ['admin']);
        return $id;
    }

    private function studentContext(int $studentId): array
    {
        $repo = $this->app->schoolRepository;
        $student = $repo->studentById($studentId) ?? throw new Problem('Öğrenci bulunamadı.', 404);
        $class = $repo->classById((int) $student['class_id']);
        return [
            'school_id' => (int) $student['school_id'],
            'department_id' => (int) $student['department_id'],
            'can_plan' => !empty($student['active']) && $student['archived_at'] === null
                && $class !== null && SchoolService::classAcceptsEnrollment($class)
                && $class['category_archived_at'] === null
                && (int) $class['school_id'] === (int) $student['school_id']
                && (int) $class['department_id'] === (int) $student['department_id'],
        ];
    }

    private function workplaces(array $student, ?int $workplaceId = null): array
    {
        $sql = 'SELECT id, name FROM workplaces
                WHERE school_id = ? AND (department_id = ? OR department_id IS NULL) AND archived_at IS NULL';
        $args = [$student['school_id'], $student['department_id']];
        if ($workplaceId !== null) {
            $sql .= ' AND id = ?';
            $args[] = $workplaceId;
        }
        return $this->app->db->all($sql . ' ORDER BY name, id', $args);
    }

    private function plan(int $actorId, int $studentId, array $student, array $data): string
    {
        $workplaceId = $this->id($data['workplace_id'] ?? null, 'Bir işletme seçin.');
        $workplace = $this->workplaces($student, $workplaceId)[0]
            ?? throw new Problem('Öğrencinin okuluna ve alanına uygun, arşivlenmemiş bir işletme seçin.');
        $date = Validate::date($data['date'] ?? '');
        if ($date < '0001-01-01') {
            throw new Problem('Geçerli bir görüşme tarihi girin.');
        }
        $status = $this->status($data['status'] ?? 'pending');
        $rawNote = $data['note'] ?? '';
        $note = is_string($rawNote) ? trim(str_replace(["\r\n", "\r"], "\n", $rawNote), " \t\n\v\r") : null;
        if ($note === null || strlen($note) > self::NOTE_LIMIT * 4 || str_contains($note, "\0")
            || preg_match('/\A.{0,' . self::NOTE_LIMIT . '}\z/su', $note) !== 1) {
            throw new Problem('Görüşme notu en fazla ' . self::NOTE_LIMIT . ' karakter olabilir.');
        }

        $db = $this->app->db;
        $added = $db->execute(
            'INSERT INTO workplace_interviews(student_id, workplace_id, workplace_name, date, status, note)
             VALUES(?, ?, ?, ?, ?, ?) ON CONFLICT(student_id, workplace_id, date) DO NOTHING',
            [$studentId, $workplaceId, $workplace['name'], $date, $status, $note]
        );
        if ($added !== 1) {
            throw new Problem('Bu öğrenci için aynı gün ve işletmede bir görüşme kaydı zaten var.', 409);
        }
        $this->app->audit->record($actorId, 'interview_planned', 'interview', (int) $db->pdo->lastInsertId(), [], [
            'student_id' => $studentId, 'workplace_id' => $workplaceId, 'school_id' => $student['school_id'],
            'department_id' => $student['department_id'], 'date' => $date, 'status' => $status, 'version' => 1,
        ]);
        return 'Görüşme kaydedildi.';
    }

    private function change(int $actorId, int $studentId, array $student, array $data, bool $archive): string
    {
        $id = $this->id($data['interview_id'] ?? null, 'Geçerli bir görüşme seçin.');
        $version = $this->id($data['version'] ?? null, 'Sayfayı yenileyip işlemi yeniden deneyin.');
        $db = $this->app->db;
        // Select only the metadata that may appear in the audit event.
        $before = $db->one(
            'SELECT student_id, workplace_id, date, status, archived_at, version
             FROM workplace_interviews WHERE id = ? AND student_id = ?',
            [$id, $studentId]
        ) ?? throw new Problem('Görüşme kaydı bulunamadı.', 404);
        if ($before['archived_at'] !== null || (int) $before['version'] !== $version) {
            throw new Problem('Görüşme kaydı değişti. Güncel kaydı kontrol edip işlemi yeniden deneyin.', 409);
        }
        if (!$archive && $this->workplaces($student, (int) $before['workplace_id']) === []) {
            throw new Problem('İşletme artık bu öğrenci için seçilemiyor. Görüşme sonucu değiştirilemez.', 409);
        }

        $status = $archive ? $before['status'] : $this->status($data['status'] ?? null);
        if (!$archive && $status === $before['status']) {
            return 'Görüşme sonucu zaten kayıtlı.';
        }
        $archivedAt = $archive ? $this->app->clock->now() : null;
        $updated = $db->execute(
            'UPDATE workplace_interviews SET status = ?, archived_at = ?, version = version + 1
             WHERE id = ? AND student_id = ? AND version = ? AND archived_at IS NULL',
            [$status, $archivedAt, $id, $studentId, $version]
        );
        if ($updated !== 1) {
            throw new Problem('Görüşme kaydı değişti. Güncel kaydı kontrol edip işlemi yeniden deneyin.', 409);
        }
        $this->app->audit->record(
            $actorId, $archive ? 'interview_archived' : 'interview_result_saved', 'interview', $id, $before,
            array_replace($before, ['status' => $status, 'archived_at' => $archivedAt, 'version' => $version + 1])
        );
        return $archive ? 'Görüşme arşivlendi.' : 'Görüşme sonucu kaydedildi.';
    }

    private function id(mixed $value, string $message): int
    {
        $id = is_int($value) || is_string($value) ? filter_var($value, FILTER_VALIDATE_INT) : false;
        if ($id === false || $id < 1) {
            throw new Problem($message);
        }
        return $id;
    }

    private function status(mixed $value): string
    {
        if (!is_string($value) || !isset(self::STATUSES[$value])) {
            throw new Problem('Geçerli bir görüşme sonucu seçin.');
        }
        return $value;
    }
}
