<?php

declare(strict_types=1);

namespace App\Modules\Automation;

use App\Core\Database;
use App\Modules\Email\EmailQueueService;
use App\Modules\User\UserRepository;
use App\Support\Ulid;
use RuntimeException;

/**
 * Email Automation Engine theo kiến trúc Transactional Outbox:
 * Domain Event (trong cùng DB Transaction) -> Outbox -> Automation Rule -> Condition (AND/OR an toàn) -> EmailQueue.
 * - Nếu DB Transaction rollback -> Outbox message cũng rollback, KHÔNG BAO GIỜ gửi email sai.
 * - Chống đệ quy (automation recursion) và không cho phép thực thi mã nguồn tùy ý trong điều kiện.
 */
final class AutomationService
{
    private const MAX_CONDITION_DEPTH = 3;
    private const ALLOWED_OPERATORS = ['eq', 'neq', 'gt', 'gte', 'lt', 'lte', 'contains', 'in'];

    /** @var array<string, bool> Chống đệ quy trong cùng vòng xử lý */
    private array $activeExecutionKeys = [];

    public function __construct(
        private readonly Database $db,
        private readonly EmailQueueService $emailQueue,
        private readonly UserRepository $users
    ) {
    }

    /**
     * Ghi sự kiện vào Transactional Outbox (gọi bên trong DB Transaction của Service nghiệp vụ).
     *
     * @param array<string, mixed> $payload
     */
    public function publishEvent(
        string $eventType,
        string $module,
        ?int $workspaceId,
        ?int $resourceId,
        ?int $actorId,
        array $payload = []
    ): string {
        $eventId = Ulid::generate();
        $this->db->execute(
            'INSERT INTO outbox_messages (event_id, event_type, module, workspace_id, resource_id, actor_id, payload_json, status, created_at)
             VALUES (:eid, :etype, :mod, :wid, :rid, :aid, :payload, :st, :now)',
            [
                'eid' => $eventId,
                'etype' => $eventType,
                'mod' => $module,
                'wid' => $workspaceId,
                'rid' => $resourceId,
                'aid' => $actorId,
                'payload' => (string) json_encode($payload, JSON_UNESCAPED_UNICODE),
                'st' => 'pending',
                'now' => gmdate('Y-m-d H:i:s'),
            ]
        );
        return $eventId;
    }

    /**
     * Tạo Automation Rule mới với kiểm tra an toàn điều kiện (chặn code injection & giới hạn độ sâu).
     *
     * @param array<string, mixed> $input
     * @return array{id: int, public_id: string}
     */
    public function createRule(int $ownerId, ?int $workspaceId, array $input): array
    {
        $conditions = $input['conditions'] ?? null;
        if ($conditions !== null) {
            $this->validateConditionTree($conditions, 1);
        }

        $publicId = Ulid::generate();
        $now = gmdate('Y-m-d H:i:s');
        $this->db->execute(
            'INSERT INTO automation_rules (public_id, workspace_id, owner_id, name, description, module, event_type, conditions_json, action_type, template_key, channel, cooldown_minutes, is_active, created_at, updated_at)
             VALUES (:pub, :wid, :own, :name, :desc, :mod, :evt, :cond, :act, :tkey, :ch, :cd, 1, :c, :u)',
            [
                'pub' => $publicId,
                'wid' => $workspaceId,
                'own' => $ownerId,
                'name' => trim((string) $input['name']),
                'desc' => !empty($input['description']) ? trim((string) $input['description']) : null,
                'mod' => trim((string) $input['module']),
                'evt' => trim((string) $input['event_type']),
                'cond' => $conditions !== null ? (string) json_encode($conditions, JSON_UNESCAPED_UNICODE) : null,
                'act' => 'send_email',
                'tkey' => trim((string) $input['template_key']),
                'ch' => 'email',
                'cd' => max(0, (int) ($input['cooldown_minutes'] ?? 0)),
                'c' => $now,
                'u' => $now,
            ]
        );

        return ['id' => $this->db->lastInsertId(), 'public_id' => $publicId];
    }

    /**
     * Xử lý các sự kiện đang chờ trong Outbox và khớp với Automation Rules đang hoạt động.
     */
    public function processOutbox(int $limit = 50): int
    {
        $messages = $this->db->fetchAll(
            "SELECT * FROM outbox_messages WHERE status = 'pending' ORDER BY id ASC LIMIT " . max(1, min(200, $limit))
        );

        $processed = 0;
        $now = gmdate('Y-m-d H:i:s');

        foreach ($messages as $msg) {
            $eventId = (string) $msg['event_id'];
            $eventType = (string) $msg['event_type'];
            $payload = json_decode((string) $msg['payload_json'], true) ?: [];

            // Chống automation tự kích hoạt lại chính nó (recursion guard)
            if (str_starts_with($eventType, 'automation.')) {
                $this->db->execute("UPDATE outbox_messages SET status = 'ignored', processed_at = :now WHERE id = :id", ['now' => $now, 'id' => (int) $msg['id']]);
                continue;
            }

            $rules = $this->db->fetchAll(
                'SELECT * FROM automation_rules
                 WHERE is_active = 1 AND event_type = :evt
                   AND (workspace_id IS NULL OR workspace_id = :wid)',
                ['evt' => $eventType, 'wid' => (int) ($msg['workspace_id'] ?? 0)]
            );

            foreach ($rules as $rule) {
                $ruleId = (int) $rule['id'];
                $guardKey = "{$ruleId}:{$eventId}";
                if (isset($this->activeExecutionKeys[$guardKey])) {
                    continue;
                }
                $this->activeExecutionKeys[$guardKey] = true;

                try {
                    // Kiểm tra idempotency execution
                    $already = $this->db->fetchOne('SELECT id FROM automation_executions WHERE rule_id = :r AND event_id = :e', ['r' => $ruleId, 'e' => $eventId]);
                    if ($already !== null) {
                        continue;
                    }

                    // Kiểm tra cooldown
                    if ((int) $rule['cooldown_minutes'] > 0 && !empty($rule['last_executed_at'])) {
                        $lastTs = strtotime((string) $rule['last_executed_at'] . ' UTC');
                        if ($lastTs !== false && (time() - $lastTs) < ((int) $rule['cooldown_minutes'] * 60)) {
                            continue;
                        }
                    }

                    // Đánh giá điều kiện AND/OR
                    $condTree = !empty($rule['conditions_json']) ? json_decode((string) $rule['conditions_json'], true) : null;
                    if (is_array($condTree) && !$this->evaluateCondition($condTree, $payload, 1)) {
                        continue;
                    }

                    // Xác định người nhận hợp lệ (chủ sở hữu rule có email đã xác minh)
                    $owner = $this->users->findActiveById((int) $rule['owner_id']);
                    $recipientEmail = $owner !== null ? $this->emailQueue->resolveVerifiedRecipientEmail($owner) : null;
                    if ($owner === null || $recipientEmail === null) {
                        continue;
                    }

                    $this->emailQueue->enqueue(
                        idempotencyKey: "auto:{$ruleId}:{$eventId}",
                        recipientEmail: $recipientEmail,
                        templateKey: (string) $rule['template_key'],
                        variables: array_merge(['user.name' => $owner['display_name']], $payload),
                        recipientUserId: (int) $owner['id'],
                        resourceId: $msg['resource_id'] !== null ? (int) $msg['resource_id'] : null,
                        module: (string) $msg['module'],
                        category: 'reminder',
                        eventId: $eventId,
                        automationRuleId: $ruleId
                    );

                    $this->db->execute(
                        "INSERT INTO automation_executions (rule_id, event_id, status, message, executed_at) VALUES (:r, :e, 'success', 'Enqueued email', :now)",
                        ['r' => $ruleId, 'e' => $eventId, 'now' => $now]
                    );
                    $this->db->execute(
                        'UPDATE automation_rules SET last_executed_at = :now, success_count = success_count + 1, updated_at = :now2 WHERE id = :id',
                        ['now' => $now, 'now2' => $now, 'id' => $ruleId]
                    );
                } finally {
                    unset($this->activeExecutionKeys[$guardKey]);
                }
            }

            $this->db->execute("UPDATE outbox_messages SET status = 'processed', processed_at = :now WHERE id = :id", ['now' => $now, 'id' => (int) $msg['id']]);
            $processed++;
        }

        return $processed;
    }

    /**
     * @param array<string, mixed> $node
     */
    private function validateConditionTree(mixed $node, int $depth): void
    {
        if ($depth > self::MAX_CONDITION_DEPTH || !is_array($node)) {
            throw new RuntimeException('Điều kiện Automation vượt quá độ sâu cho phép (tối đa 3 cấp).');
        }
        if (isset($node['logic'])) {
            if (!in_array(strtoupper((string) $node['logic']), ['AND', 'OR'], true) || !is_array($node['rules'] ?? null)) {
                throw new RuntimeException('Cấu trúc logic AND/OR không hợp lệ.');
            }
            foreach ($node['rules'] as $child) {
                $this->validateConditionTree($child, $depth + 1);
            }
            return;
        }
        $op = (string) ($node['op'] ?? '');
        if (!in_array($op, self::ALLOWED_OPERATORS, true) || empty($node['field']) || !is_string($node['field'])) {
            throw new RuntimeException('Toán tử hoặc trường điều kiện Automation không được phép.');
        }
    }

    /**
     * @param array<string, mixed> $node
     * @param array<string, mixed> $payload
     */
    private function evaluateCondition(array $node, array $payload, int $depth): bool
    {
        if ($depth > self::MAX_CONDITION_DEPTH) {
            return false;
        }
        if (isset($node['logic']) && is_array($node['rules'] ?? null)) {
            $isAnd = strtoupper((string) $node['logic']) === 'AND';
            foreach ($node['rules'] as $child) {
                if (!is_array($child)) {
                    continue;
                }
                $res = $this->evaluateCondition($child, $payload, $depth + 1);
                if ($isAnd && !$res) {
                    return false;
                }
                if (!$isAnd && $res) {
                    return true;
                }
            }
            return $isAnd;
        }

        $field = (string) ($node['field'] ?? '');
        $op = (string) ($node['op'] ?? '');
        $expected = $node['value'] ?? null;
        $actual = $payload[$field] ?? null;

        return match ($op) {
            'eq' => $actual == $expected,
            'neq' => $actual != $expected,
            'gt' => is_numeric($actual) && is_numeric($expected) && $actual > $expected,
            'gte' => is_numeric($actual) && is_numeric($expected) && $actual >= $expected,
            'lt' => is_numeric($actual) && is_numeric($expected) && $actual < $expected,
            'lte' => is_numeric($actual) && is_numeric($expected) && $actual <= $expected,
            'contains' => is_string($actual) && is_string($expected) && str_contains(mb_strtolower($actual, 'UTF-8'), mb_strtolower($expected, 'UTF-8')),
            'in' => is_array($expected) && in_array($actual, $expected, false),
            default => false,
        };
    }
}
