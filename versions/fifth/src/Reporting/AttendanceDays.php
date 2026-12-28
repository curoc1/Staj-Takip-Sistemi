<?php
declare(strict_types=1);

namespace STS\Reporting;

use STS\Infrastructure\Database;

/** One decision per student and calendar day, with the original workplace entries preserved. */
final class AttendanceDays
{
    public function __construct(private Database $db) {}

    public function inScope(array $placementIds, string $from, string $to): array
    {
        if (!$placementIds) {
            return [];
        }
        // Only disclose days evidenced by the selected placements. A transfer on such a
        // day can affect its final status even if another coordinator owns the other entry.
        $rows = $this->db->all(
            'WITH visible AS (
                SELECT DISTINCT i.student_id, a.date FROM attendance a
                JOIN internships i ON i.id = a.internship_id
                WHERE a.archived_at IS NULL AND a.date BETWEEN ? AND ?
                AND i.id IN (SELECT value FROM json_each(?))
            )
            SELECT i.student_id, a.id, a.date, a.status, a.version, a.internship_id,
                   r.status AS reviewed_status, r.evidence
            FROM visible v JOIN internships i ON i.student_id = v.student_id
            JOIN attendance a ON a.internship_id = i.id AND a.date = v.date AND a.archived_at IS NULL
            LEFT JOIN attendance_day_reviews r ON r.student_id = i.student_id AND r.date = a.date
            ORDER BY i.student_id, a.date, a.id',
            [$from, $to, json_encode(array_values($placementIds), JSON_THROW_ON_ERROR)]
        );
        $groups = [];
        foreach ($rows as $row) {
            $groups[$row['student_id']][$row['date']][] = $row;
        }
        $days = [];
        $visible = array_fill_keys($placementIds, true);
        foreach ($groups as $student => $dates) {
            foreach ($dates as $date => $entries) {
                $first = $entries[0];
                $fingerprint = hash('sha256', json_encode(array_map(
                    static fn(array $a): array => [$a['id'], $a['version'], $a['status']], $entries
                ), JSON_THROW_ON_ERROR));
                $status = $first['status'];
                if (count(array_unique(array_column($entries, 'status'))) > 1) {
                    $status = $first['evidence'] === $fingerprint ? $first['reviewed_status'] : 'review';
                }
                $sources = [];
                foreach ($entries as $entry) {
                    if (isset($visible[$entry['internship_id']])) {
                        $sources[$entry['internship_id']] = $entry['status'];
                    }
                }
                $days[$student][$date] = ['status' => $status, 'evidence' => $fingerprint, 'sources' => $sources,
                    'complete' => count($sources) === count($entries)];
            }
        }
        return $days;
    }
}
