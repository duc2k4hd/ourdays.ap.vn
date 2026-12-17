<?php

declare(strict_types=1);

use App\Core\Database;

return [
    'up' => static function (Database $db): void {
        $isSqlite = $db->driver() === 'sqlite';
        $pk = $isSqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY';
        $fkInt = $isSqlite ? 'INTEGER' : 'BIGINT UNSIGNED';
        $suffix = $isSqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

        $db->execute("
            CREATE TABLE permissions (
                id {$pk},
                code VARCHAR(64) NOT NULL UNIQUE,
                scope VARCHAR(24) NOT NULL,
                description VARCHAR(255) NOT NULL
            ){$suffix}
        ");

        $db->execute("
            CREATE TABLE workspaces (
                id {$pk},
                public_id CHAR(26) NOT NULL UNIQUE,
                type VARCHAR(16) NOT NULL DEFAULT 'shared',
                name VARCHAR(120) NOT NULL,
                description TEXT NULL,
                icon VARCHAR(32) NULL,
                color VARCHAR(16) NOT NULL DEFAULT '#2563EB',
                owner_id {$fkInt} NOT NULL,
                status VARCHAR(24) NOT NULL DEFAULT 'active',
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                deleted_at DATETIME NULL,
                FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE RESTRICT
            ){$suffix}
        ");
        $db->execute('CREATE INDEX idx_workspaces_owner ON workspaces (owner_id, type, deleted_at)');

        $db->execute("
            CREATE TABLE workspace_roles (
                id {$pk},
                workspace_id {$fkInt} NULL,
                code VARCHAR(48) NOT NULL,
                name VARCHAR(80) NOT NULL,
                priority_level SMALLINT UNSIGNED NOT NULL,
                is_system TINYINT(1) NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL,
                UNIQUE (workspace_id, code),
                FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
            ){$suffix}
        ");

        $db->execute("
            CREATE TABLE workspace_role_permissions (
                role_id {$fkInt} NOT NULL,
                permission_id {$fkInt} NOT NULL,
                PRIMARY KEY (role_id, permission_id),
                FOREIGN KEY (role_id) REFERENCES workspace_roles(id) ON DELETE CASCADE,
                FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE
            ){$suffix}
        ");

        $db->execute("
            CREATE TABLE workspace_members (
                id {$pk},
                workspace_id {$fkInt} NOT NULL,
                user_id {$fkInt} NOT NULL,
                role_id {$fkInt} NOT NULL,
                custom_permissions_json TEXT NULL,
                invited_by {$fkInt} NULL,
                status VARCHAR(24) NOT NULL DEFAULT 'active',
                joined_at DATETIME NOT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                UNIQUE (workspace_id, user_id),
                FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                FOREIGN KEY (role_id) REFERENCES workspace_roles(id) ON DELETE RESTRICT,
                FOREIGN KEY (invited_by) REFERENCES users(id) ON DELETE SET NULL
            ){$suffix}
        ");
        $db->execute('CREATE INDEX idx_ws_members_user ON workspace_members (user_id, status, workspace_id)');

        $db->execute("
            CREATE TABLE resources (
                id {$pk},
                public_id CHAR(26) NOT NULL UNIQUE,
                workspace_id {$fkInt} NOT NULL,
                resource_type VARCHAR(32) NOT NULL,
                owner_id {$fkInt} NOT NULL,
                visibility VARCHAR(16) NOT NULL DEFAULT 'workspace',
                title_snapshot VARCHAR(180) NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                deleted_at DATETIME NULL,
                UNIQUE (id, workspace_id),
                FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE,
                FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE RESTRICT
            ){$suffix}
        ");
        $db->execute('CREATE INDEX idx_resources_ws_type ON resources (workspace_id, resource_type, deleted_at)');
        $db->execute('CREATE INDEX idx_resources_owner ON resources (owner_id, deleted_at)');

        $db->execute("
            CREATE TABLE resource_permissions (
                id {$pk},
                resource_id {$fkInt} NOT NULL,
                user_id {$fkInt} NOT NULL,
                permissions_json TEXT NOT NULL,
                granted_by {$fkInt} NOT NULL,
                expires_at DATETIME NULL,
                revoked_at DATETIME NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                FOREIGN KEY (resource_id) REFERENCES resources(id) ON DELETE CASCADE,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                FOREIGN KEY (granted_by) REFERENCES users(id) ON DELETE RESTRICT
            ){$suffix}
        ");
        $db->execute('CREATE INDEX idx_res_perm_user ON resource_permissions (user_id, revoked_at, resource_id)');
        $db->execute('CREATE INDEX idx_res_perm_res ON resource_permissions (resource_id, revoked_at)');

        $db->execute("
            CREATE TABLE workspace_invitations (
                id {$pk},
                public_id CHAR(26) NOT NULL UNIQUE,
                workspace_id {$fkInt} NULL,
                resource_id {$fkInt} NULL,
                inviter_id {$fkInt} NOT NULL,
                invitee_email VARCHAR(191) NOT NULL,
                invitee_user_id {$fkInt} NULL,
                role_id {$fkInt} NULL,
                permissions_json TEXT NULL,
                token_hash CHAR(64) NOT NULL UNIQUE,
                status VARCHAR(24) NOT NULL DEFAULT 'pending',
                expires_at DATETIME NOT NULL,
                responded_at DATETIME NULL,
                created_at DATETIME NOT NULL,
                FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE,
                FOREIGN KEY (resource_id) REFERENCES resources(id) ON DELETE CASCADE,
                FOREIGN KEY (inviter_id) REFERENCES users(id) ON DELETE CASCADE,
                FOREIGN KEY (invitee_user_id) REFERENCES users(id) ON DELETE SET NULL,
                FOREIGN KEY (role_id) REFERENCES workspace_roles(id) ON DELETE SET NULL
            ){$suffix}
        ");
        $db->execute('CREATE INDEX idx_invitations_email_status ON workspace_invitations (invitee_email, status, expires_at)');

        $db->execute("
            CREATE TABLE audit_logs (
                id {$pk},
                actor_id {$fkInt} NULL,
                action VARCHAR(80) NOT NULL,
                resource_type VARCHAR(32) NULL,
                resource_id {$fkInt} NULL,
                workspace_id {$fkInt} NULL,
                result VARCHAR(24) NOT NULL DEFAULT 'success',
                request_id VARCHAR(64) NULL,
                ip_address VARCHAR(45) NULL,
                metadata_json TEXT NULL,
                created_at DATETIME NOT NULL,
                FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE SET NULL
            ){$suffix}
        ");
        $db->execute('CREATE INDEX idx_audit_ws_created ON audit_logs (workspace_id, created_at)');
        $db->execute('CREATE INDEX idx_audit_actor ON audit_logs (actor_id, created_at)');

        $db->execute("
            CREATE TABLE security_logs (
                id {$pk},
                actor_id {$fkInt} NULL,
                event_type VARCHAR(64) NOT NULL,
                severity VARCHAR(16) NOT NULL DEFAULT 'info',
                ip_address VARCHAR(45) NULL,
                request_id VARCHAR(64) NULL,
                metadata_json TEXT NULL,
                created_at DATETIME NOT NULL
            ){$suffix}
        ");
        $db->execute('CREATE INDEX idx_security_logs_created ON security_logs (severity, created_at)');

        // Seed danh mục quyền chuẩn và 5 vai trò mặc định hệ thống
        $now = gmdate('Y-m-d H:i:s');
        $permDefs = [
            ['view', 'workspace', 'Xem dữ liệu được cấp quyền'],
            ['create', 'workspace', 'Tạo dữ liệu mới'],
            ['update', 'workspace', 'Chỉnh sửa dữ liệu'],
            ['delete', 'workspace', 'Xóa mềm dữ liệu vào thùng rác'],
            ['restore', 'workspace', 'Khôi phục dữ liệu từ thùng rác'],
            ['force_delete', 'workspace', 'Xóa vĩnh viễn dữ liệu'],
            ['comment', 'workspace', 'Bình luận trên tài nguyên'],
            ['share', 'workspace', 'Chia sẻ tài nguyên'],
            ['export', 'workspace', 'Xuất dữ liệu'],
            ['manage_members', 'workspace', 'Mời và quản lý thành viên'],
            ['manage_roles', 'workspace', 'Phân quyền thành viên'],
            ['manage_settings', 'workspace', 'Quản lý cấu hình không gian'],
            ['delete_workspace', 'workspace', 'Xóa không gian làm việc'],
            ['transfer_ownership', 'workspace', 'Chuyển quyền sở hữu không gian'],
        ];

        $permIds = [];
        foreach ($permDefs as [$code, $scope, $desc]) {
            $db->execute(
                'INSERT INTO permissions (code, scope, description) VALUES (:c, :s, :d)',
                ['c' => $code, 's' => $scope, 'd' => $desc]
            );
            $permIds[$code] = $db->lastInsertId();
        }

        $roleDefs = [
            'owner' => ['Chủ sở hữu', 100, ['view', 'create', 'update', 'delete', 'restore', 'force_delete', 'comment', 'share', 'export', 'manage_members', 'manage_roles', 'manage_settings', 'delete_workspace', 'transfer_ownership']],
            'manager' => ['Quản lý', 80, ['view', 'create', 'update', 'delete', 'restore', 'comment', 'share', 'export', 'manage_members', 'manage_roles', 'manage_settings']],
            'editor' => ['Biên tập viên', 60, ['view', 'create', 'update', 'delete', 'restore', 'comment']],
            'contributor' => ['Cộng tác viên', 40, ['view', 'create', 'update', 'comment']],
            'viewer' => ['Người xem', 20, ['view']],
        ];

        foreach ($roleDefs as $code => [$name, $priority, $codes]) {
            $db->execute(
                'INSERT INTO workspace_roles (workspace_id, code, name, priority_level, is_system, created_at)
                 VALUES (NULL, :code, :name, :prio, 1, :now)',
                ['code' => $code, 'name' => $name, 'prio' => $priority, 'now' => $now]
            );
            $roleId = $db->lastInsertId();
            foreach ($codes as $pCode) {
                $db->execute(
                    'INSERT INTO workspace_role_permissions (role_id, permission_id) VALUES (:rid, :pid)',
                    ['rid' => $roleId, 'pid' => $permIds[$pCode]]
                );
            }
        }
    },
    'down' => static function (Database $db): void {
        $db->execute('DROP TABLE IF EXISTS security_logs');
        $db->execute('DROP TABLE IF EXISTS audit_logs');
        $db->execute('DROP TABLE IF EXISTS workspace_invitations');
        $db->execute('DROP TABLE IF EXISTS resource_permissions');
        $db->execute('DROP TABLE IF EXISTS resources');
        $db->execute('DROP TABLE IF EXISTS workspace_members');
        $db->execute('DROP TABLE IF EXISTS workspace_role_permissions');
        $db->execute('DROP TABLE IF EXISTS workspace_roles');
        $db->execute('DROP TABLE IF EXISTS workspaces');
        $db->execute('DROP TABLE IF EXISTS permissions');
    },
];
