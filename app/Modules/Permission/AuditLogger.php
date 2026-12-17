<?php

declare(strict_types=1);

namespace App\Modules\Permission;

use App\Core\Config;
use App\Core\Database;
use App\Core\Request;

/**
 * Ghi nhật ký kiểm toán (Audit Log) và nhật ký sự kiện bảo mật (Security Log).
 * Tuyệt đối không ghi mật khẩu, session ID, token hay dữ liệu riêng tư nhạy cảm.
 */
final class AuditLogger
{
    public function __construct(
        private readonly Database $db,
        private readonly Config $config
    ) {
    }

    /**
     * @param array<string, mixed> $metadata
     */
    public function log(
        ?int $actorId,
        string $action,
        ?string $resourceType = null,
        ?int $resourceId = null,
        ?int $workspaceId = null,
        string $result = 'success',
        ?Request $request = null,
        array $metadata = []
    ): void {
        $trusted = (array) $this->config->get('security.trusted_proxies', []);
        $ip = $request?->ip($trusted);
        $reqId = $request !== null ? (string) ($request->attribute('request_id') ?? '') : null;

        // Lọc bỏ các khóa nhạy cảm nếu vô tình truyền vào
        unset($metadata['token'], $metadata['password'], $metadata['secret'], $metadata['session_id'], $metadata['code']);

        $this->db->execute(
            'INSERT INTO audit_logs (actor_id, action, resource_type, resource_id, workspace_id, result, request_id, ip_address, metadata_json, created_at)
             VALUES (:actor, :action, :rtype, :rid, :wid, :res, :req, :ip, :meta, :now)',
            [
                'actor' => $actorId,
                'action' => $action,
                'rtype' => $resourceType,
                'rid' => $resourceId,
                'wid' => $workspaceId,
                'res' => $result,
                'req' => $reqId,
                'ip' => $ip,
                'meta' => $metadata !== [] ? (string) json_encode($metadata, JSON_UNESCAPED_UNICODE) : null,
                'now' => gmdate('Y-m-d H:i:s'),
            ]
        );
    }

    /**
     * @param array<string, mixed> $metadata
     */
    public function security(
        ?int $actorId,
        string $eventType,
        string $severity = 'warning',
        ?Request $request = null,
        array $metadata = []
    ): void {
        $trusted = (array) $this->config->get('security.trusted_proxies', []);
        $this->db->execute(
            'INSERT INTO security_logs (actor_id, event_type, severity, ip_address, request_id, metadata_json, created_at)
             VALUES (:actor, :evt, :sev, :ip, :req, :meta, :now)',
            [
                'actor' => $actorId,
                'evt' => $eventType,
                'sev' => $severity,
                'ip' => $request?->ip($trusted),
                'req' => $request !== null ? (string) ($request->attribute('request_id') ?? '') : null,
                'meta' => $metadata !== [] ? (string) json_encode($metadata, JSON_UNESCAPED_UNICODE) : null,
                'now' => gmdate('Y-m-d H:i:s'),
            ]
        );
    }
}
