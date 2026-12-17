<?php

declare(strict_types=1);

namespace App\Modules\Calendar;

use App\Core\Database;
use App\Core\Request;
use App\Modules\Life\LifeService;
use App\Modules\Permission\AuditLogger;
use App\Modules\Permission\AuthorizationService;
use App\Modules\Workspace\AuthorizationException;
use App\Modules\Workspace\ResourceSharingService;
use DateTimeImmutable;

/**
 * Lịch trung tâm tổng hợp sự kiện từ nhiều nguồn (Sinh nhật, Kỷ niệm, Sự kiện cá nhân/workspace)
 * tuân thủ phạm vi quyền truy cập và hỗ trợ xuất tệp ICS chuẩn RFC 5545.
 */
final class CalendarService
{
    public function __construct(
        private readonly Database $db,
        private readonly LifeService $life,
        private readonly AuthorizationService $authz,
        private readonly ResourceSharingService $sharing,
        private readonly AuditLogger $audit
    ) {
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $input
     * @return array{id: int, resource_id: int}
     */
    public function createEvent(array $actor, int $workspaceId, array $input, ?Request $request = null): array
    {
        if (!$this->authz->canWorkspace($actor, $workspaceId, 'create')) {
            throw new AuthorizationException('Bạn không có quyền tạo sự kiện trong không gian này.');
        }

        $actorId = (int) $actor['id'];
        $title = trim((string) $input['title']);
        $now = gmdate('Y-m-d H:i:s');

        $res = $this->db->transaction(function (Database $db) use ($workspaceId, $actorId, $title, $input, $now): array {
            $resourceId = $this->sharing->registerResource($workspaceId, $actorId, 'event', 'workspace', $title);
            $db->execute(
                'INSERT INTO calendar_events (resource_id, workspace_id, title, description, category, color, start_date, end_date, start_time, end_time, is_all_day, timezone, location_text, rrule, created_by, created_at, updated_at)
                 VALUES (:rid, :wid, :title, :desc, :cat, :color, :sdate, :edate, :stime, :etime, :allday, :tz, :loc, :rrule, :uid, :c, :u)',
                [
                    'rid' => $resourceId,
                    'wid' => $workspaceId,
                    'title' => $title,
                    'desc' => !empty($input['description']) ? trim((string) $input['description']) : null,
                    'cat' => !empty($input['category']) ? trim((string) $input['category']) : 'personal',
                    'color' => !empty($input['color']) ? trim((string) $input['color']) : '#2563EB',
                    'sdate' => (string) $input['start_date'],
                    'edate' => !empty($input['end_date']) ? (string) $input['end_date'] : (string) $input['start_date'],
                    'stime' => !empty($input['start_time']) ? (string) $input['start_time'] : null,
                    'etime' => !empty($input['end_time']) ? (string) $input['end_time'] : null,
                    'allday' => isset($input['is_all_day']) ? (int) (bool) $input['is_all_day'] : 1,
                    'tz' => !empty($input['timezone']) ? (string) $input['timezone'] : 'Asia/Ho_Chi_Minh',
                    'loc' => !empty($input['location_text']) ? trim((string) $input['location_text']) : null,
                    'rrule' => !empty($input['rrule']) ? trim((string) $input['rrule']) : null,
                    'uid' => $actorId,
                    'c' => $now,
                    'u' => $now,
                ]
            );
            return ['id' => $db->lastInsertId(), 'resource_id' => $resourceId];
        });

        $this->audit->log($actorId, 'calendar_event.created', 'event', $res['resource_id'], $workspaceId, 'success', $request);
        return $res;
    }

    /**
     * Tổng hợp sự kiện trong khoảng [fromYmd, toYmd] chỉ từ dữ liệu người dùng có quyền xem.
     *
     * @return list<array<string, mixed>>
     */
    public function aggregateEvents(int $userId, string $fromYmd, string $toYmd, ?int $workspaceId = null, string $timezone = 'Asia/Ho_Chi_Minh'): array
    {
        $events = [];
        $now = gmdate('Y-m-d H:i:s');

        // 1. Sự kiện tùy chỉnh từ calendar_events
        $where = [
            'e.deleted_at IS NULL',
            'r.deleted_at IS NULL',
            'w.deleted_at IS NULL',
            'e.start_date <= :to_date',
            'COALESCE(e.end_date, e.start_date) >= :from_date',
            '( (wm.id IS NOT NULL AND (r.visibility = \'workspace\' OR r.owner_id = :u1)) OR rp.id IS NOT NULL )',
        ];
        $params = [
            'to_date' => $toYmd,
            'from_date' => $fromYmd,
            'u1' => $userId,
            'u2' => $userId,
            'u3' => $userId,
            'now_rp' => $now,
        ];
        if ($workspaceId !== null) {
            $where[] = 'e.workspace_id = :wid';
            $params['wid'] = $workspaceId;
        }

        $customRows = $this->db->fetchAll(
            "SELECT DISTINCT e.*, r.public_id, w.name AS workspace_name
             FROM calendar_events e
             INNER JOIN resources r ON r.id = e.resource_id
             INNER JOIN workspaces w ON w.id = e.workspace_id
             LEFT JOIN workspace_members wm ON wm.workspace_id = e.workspace_id AND wm.user_id = :u2 AND wm.status = 'active'
             LEFT JOIN resource_permissions rp ON rp.resource_id = e.resource_id AND rp.user_id = :u3 AND rp.revoked_at IS NULL AND (rp.expires_at IS NULL OR rp.expires_at > :now_rp)
             WHERE " . implode(' AND ', $where),
            $params
        );

        foreach ($customRows as $row) {
            $events[] = [
                'uid' => 'evt-' . $row['public_id'],
                'source' => 'event',
                'title' => $row['title'],
                'date' => $row['start_date'],
                'end_date' => $row['end_date'] ?: $row['start_date'],
                'color' => $row['color'] ?: '#2563EB',
                'workspace_name' => $row['workspace_name'],
            ];
        }

        // 2. Sinh nhật sắp tới trong khoảng ngày
        foreach ($this->life->listBirthdays($userId, $workspaceId, $timezone) as $b) {
            if ($b['next_date'] >= $fromYmd && $b['next_date'] <= $toYmd) {
                $events[] = [
                    'uid' => 'bday-' . $b['public_id'],
                    'source' => 'birthday',
                    'title' => 'Sinh nhật ' . $b['person_name'],
                    'date' => $b['next_date'],
                    'end_date' => $b['next_date'],
                    'color' => '#2563EB',
                    'workspace_name' => $b['workspace_name'],
                ];
            }
        }

        // 3. Ngày kỷ niệm trong khoảng ngày (theo tháng/ngày hằng năm)
        $fromYear = (int) substr($fromYmd, 0, 4);
        $toYear = (int) substr($toYmd, 0, 4);
        foreach ($this->life->listAnniversaries($userId, $workspaceId, $timezone) as $a) {
            $md = substr((string) $a['start_date'], 5);
            for ($y = $fromYear; $y <= $toYear; $y++) {
                $occ = "{$y}-{$md}";
                if ($occ >= $fromYmd && $occ <= $toYmd) {
                    $events[] = [
                        'uid' => 'anniv-' . $a['public_id'] . '-' . $y,
                        'source' => 'anniversary',
                        'title' => 'Kỷ niệm: ' . $a['title'],
                        'date' => $occ,
                        'end_date' => $occ,
                        'color' => '#DB2777',
                        'workspace_name' => $a['workspace_name'],
                    ];
                }
            }
        }

        usort($events, static fn (array $x, array $y): int => strcmp((string) $x['date'], (string) $y['date']));
        return $events;
    }

    /**
     * Xuất danh sách sự kiện sang định dạng iCalendar (.ics) chuẩn RFC 5545.
     *
     * @param list<array<string, mixed>> $events
     */
    public function exportIcs(array $events, string $prodName = 'My Space'): string
    {
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//' . $this->escapeIcs($prodName) . '//VI',
            'CALSCALE:GREGORIAN',
        ];
        $dtstamp = gmdate('Ymd\THis\Z');

        foreach ($events as $ev) {
            $start = str_replace('-', '', (string) $ev['date']);
            $endObj = DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($ev['end_date'] ?? $ev['date']));
            $endNext = $endObj !== false ? $endObj->modify('+1 day')->format('Ymd') : $start;

            $lines[] = 'BEGIN:VEVENT';
            $lines[] = 'UID:' . $this->escapeIcs((string) $ev['uid']) . '@ourdays.local';
            $lines[] = 'DTSTAMP:' . $dtstamp;
            $lines[] = 'DTSTART;VALUE=DATE:' . $start;
            $lines[] = 'DTEND;VALUE=DATE:' . $endNext;
            $lines[] = 'SUMMARY:' . $this->escapeIcs((string) $ev['title']);
            $lines[] = 'END:VEVENT';
        }

        $lines[] = 'END:VCALENDAR';
        return implode("\r\n", $lines) . "\r\n";
    }

    private function escapeIcs(string $text): string
    {
        return str_replace(['\\', ';', ',', "\r\n", "\n", "\r"], ['\\\\', '\;', '\,', '\n', '\n', '\n'], $text);
    }
}
