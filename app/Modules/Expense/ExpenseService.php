<?php

declare(strict_types=1);

namespace App\Modules\Expense;

use App\Core\Database;
use App\Core\Request;
use App\Modules\Permission\AuditLogger;
use App\Modules\Permission\AuthorizationService;
use App\Modules\Workspace\AuthorizationException;
use App\Modules\Workspace\ResourceSharingService;
use App\Support\Money;

/**
 * Ghi chép chi phí và chia tiền chính xác (không tự động giao dịch tài chính).
 * Sử dụng hoàn toàn Money minor units (số nguyên) + DECIMAL(15,2) trong CSDL.
 */
final class ExpenseService
{
    public const CATEGORIES = [
        'food' => 'Ăn uống',
        'transport' => 'Di chuyển',
        'lodging' => 'Lưu trú',
        'tickets' => 'Vé tham quan / Vui chơi',
        'shopping' => 'Mua sắm chung',
        'other' => 'Chi phí khác',
    ];

    public function __construct(
        private readonly Database $db,
        private readonly AuthorizationService $authz,
        private readonly ResourceSharingService $sharing,
        private readonly AuditLogger $audit
    ) {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listExpenses(int $userId, ?int $workspaceId = null, ?int $planId = null): array
    {
        $now = gmdate('Y-m-d H:i:s');
        $where = [
            'e.deleted_at IS NULL',
            'r.deleted_at IS NULL',
            'w.deleted_at IS NULL',
            '( (wm.id IS NOT NULL AND (r.visibility = \'workspace\' OR r.owner_id = :u1)) OR rp.id IS NOT NULL )',
        ];
        $params = ['u1' => $userId, 'u2' => $userId, 'u3' => $userId, 'now_rp' => $now];
        if ($workspaceId !== null) {
            $where[] = 'e.workspace_id = :wid';
            $params['wid'] = $workspaceId;
        }
        if ($planId !== null) {
            $where[] = 'e.plan_id = :plid';
            $params['plid'] = $planId;
        }

        return $this->db->fetchAll(
            "SELECT DISTINCT e.*, r.public_id, w.name AS workspace_name, u.display_name AS paid_by_name, p.title AS plan_title
             FROM expenses e
             INNER JOIN resources r ON r.id = e.resource_id
             INNER JOIN workspaces w ON w.id = e.workspace_id
             INNER JOIN users u ON u.id = e.paid_by_user_id
             LEFT JOIN plans p ON p.id = e.plan_id
             LEFT JOIN workspace_members wm ON wm.workspace_id = e.workspace_id AND wm.user_id = :u2 AND wm.status = 'active'
             LEFT JOIN resource_permissions rp ON rp.resource_id = e.resource_id AND rp.user_id = :u3 AND rp.revoked_at IS NULL AND (rp.expires_at IS NULL OR rp.expires_at > :now_rp)
             WHERE " . implode(' AND ', $where) . '
             ORDER BY e.spent_at DESC, e.id DESC',
            $params
        );
    }

    /**
     * Tạo khoản chi và tự động chia đều/chính xác/tỷ lệ/số phần sao cho tổng phần chia == tổng khoản chi.
     *
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $input
     * @return array{id: int, resource_id: int, splits: array<int, string>}
     */
    public function createExpense(array $actor, int $workspaceId, array $input, ?Request $request = null): array
    {
        if (!$this->authz->canWorkspace($actor, $workspaceId, 'create')) {
            throw new AuthorizationException('Bạn không có quyền ghi nhận chi phí trong không gian này.');
        }

        $actorId = (int) $actor['id'];
        $title = trim((string) $input['title']);
        $totalMinor = Money::toMinorUnits((string) $input['amount']);
        if ($totalMinor <= 0) {
            throw new \InvalidArgumentException('Số tiền chi phí phải lớn hơn 0.');
        }

        $paidBy = !empty($input['paid_by_user_id']) ? (int) $input['paid_by_user_id'] : $actorId;
        $method = (string) ($input['split_method'] ?? 'equal');
        $rawCat = (string) ($input['category'] ?? 'food');
        $category = isset(self::CATEGORIES[$rawCat]) ? $rawCat : 'food';

        $splitsMinor = match ($method) {
            'exact' => Money::splitExact($totalMinor, (array) ($input['exact_amounts'] ?? [$paidBy => (string) $input['amount']])),
            'percentage', 'shares' => Money::splitByWeights($totalMinor, (array) ($input['weights'] ?? [$paidBy => 1])),
            default => Money::splitEqual($totalMinor, array_values(array_map('intval', (array) ($input['participant_ids'] ?? [$paidBy])))),
        };

        $now = gmdate('Y-m-d H:i:s');
        $spentAt = !empty($input['spent_at']) ? (string) $input['spent_at'] : $now;

        $res = $this->db->transaction(function (Database $db) use ($workspaceId, $actorId, $title, $category, $totalMinor, $paidBy, $method, $spentAt, $input, $splitsMinor, $now): array {
            $resourceId = $this->sharing->registerResource($workspaceId, $actorId, 'expense', 'workspace', $title);
            $db->execute(
                'INSERT INTO expenses (resource_id, workspace_id, plan_id, title, category, amount, currency, paid_by_user_id, split_method, spent_at, notes, created_by, created_at, updated_at)
                 VALUES (:rid, :wid, :plid, :title, :cat, :amt, :curr, :payer, :method, :spent, :notes, :uid, :c, :u)',
                [
                    'rid' => $resourceId,
                    'wid' => $workspaceId,
                    'plid' => !empty($input['plan_id']) ? (int) $input['plan_id'] : null,
                    'title' => $title,
                    'cat' => $category,
                    'amt' => Money::fromMinorUnits($totalMinor),
                    'curr' => 'VND',
                    'payer' => $paidBy,
                    'method' => $method,
                    'spent' => $spentAt,
                    'notes' => !empty($input['notes']) ? trim((string) $input['notes']) : null,
                    'uid' => $actorId,
                    'c' => $now,
                    'u' => $now,
                ]
            );
            $expenseId = $db->lastInsertId();

            $formattedSplits = [];
            foreach ($splitsMinor as $uid => $minor) {
                $dec = Money::fromMinorUnits($minor);
                $db->execute(
                    'INSERT INTO expense_splits (expense_id, user_id, owed_amount) VALUES (:eid, :uid, :owed)',
                    ['eid' => $expenseId, 'uid' => (int) $uid, 'owed' => $dec]
                );
                $formattedSplits[(int) $uid] = $dec;
            }

            return ['id' => $expenseId, 'resource_id' => $resourceId, 'splits' => $formattedSplits];
        });

        $this->audit->log($actorId, 'expense.created', 'expense', $res['resource_id'], $workspaceId, 'success', $request, [
            'amount' => Money::fromMinorUnits($totalMinor),
            'split_method' => $method,
        ]);

        return $res;
    }

    /**
     * Tổng hợp số dư ròng từng thành viên trong workspace (hoặc kế hoạch):
     * Dương (+) = người khác cần hoàn lại cho người này; Âm (-) = người này cần hoàn trả.
     *
     * @param array<string, mixed> $actor
     * @return array<int, array{user_id: int, display_name: string, paid: string, owed: string, net: string}>
     */
    public function summarizeBalances(array $actor, int $workspaceId, ?int $planId = null): array
    {
        if (!$this->authz->canWorkspace($actor, $workspaceId, 'view')) {
            throw new AuthorizationException('Bạn không có quyền xem tổng hợp chi phí của không gian này.');
        }

        $planSql = $planId !== null ? ' AND e.plan_id = :plid' : '';
        $params = ['wid' => $workspaceId];
        if ($planId !== null) {
            $params['plid'] = $planId;
        }

        $paidRows = $this->db->fetchAll(
            "SELECT e.paid_by_user_id AS uid, u.display_name, e.amount
             FROM expenses e
             INNER JOIN users u ON u.id = e.paid_by_user_id
             WHERE e.workspace_id = :wid AND e.deleted_at IS NULL{$planSql}",
            $params
        );

        $owedRows = $this->db->fetchAll(
            "SELECT es.user_id AS uid, u.display_name, es.owed_amount
             FROM expense_splits es
             INNER JOIN expenses e ON e.id = es.expense_id
             INNER JOIN users u ON u.id = es.user_id
             WHERE e.workspace_id = :wid AND e.deleted_at IS NULL{$planSql}",
            $params
        );

        $balances = [];
        foreach ($paidRows as $r) {
            $uid = (int) $r['uid'];
            $balances[$uid] ??= ['user_id' => $uid, 'display_name' => (string) $r['display_name'], 'paid_minor' => 0, 'owed_minor' => 0];
            $balances[$uid]['paid_minor'] += Money::toMinorUnits((string) $r['amount']);
        }
        foreach ($owedRows as $r) {
            $uid = (int) $r['uid'];
            $balances[$uid] ??= ['user_id' => $uid, 'display_name' => (string) $r['display_name'], 'paid_minor' => 0, 'owed_minor' => 0];
            $balances[$uid]['owed_minor'] += Money::toMinorUnits((string) $r['owed_amount']);
        }

        $out = [];
        foreach ($balances as $uid => $b) {
            $net = $b['paid_minor'] - $b['owed_minor'];
            $out[$uid] = [
                'user_id' => $uid,
                'display_name' => $b['display_name'],
                'paid' => Money::fromMinorUnits($b['paid_minor']),
                'owed' => Money::fromMinorUnits($b['owed_minor']),
                'net' => Money::fromMinorUnits($net),
            ];
        }
        return $out;
    }
}
