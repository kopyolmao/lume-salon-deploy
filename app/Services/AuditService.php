<?php

namespace App\Services;

use Throwable;

/**
 * Consequential actions only. Audit failures never roll back the action they
 * describe; they are logged for follow-up instead.
 */
class AuditService
{
    /**
     * @param array<string, mixed> $meta
     */
    public function record(
        string $action,
        ?int $actorId = null,
        ?string $entityType = null,
        ?int $entityId = null,
        array $meta = []
    ): void {
        try {
            $ip = null;

            if (PHP_SAPI !== 'cli') {
                try {
                    $ip = service('request')->getIPAddress();
                } catch (Throwable) {
                    $ip = null;
                }
            }

            db_connect()->table('audit_logs')->insert([
                'actor_id' => $actorId,
                'action' => $action,
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'meta' => $meta === [] ? null : json_encode($meta, JSON_UNESCAPED_SLASHES),
                'ip_address' => $ip,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (Throwable $e) {
            log_message('error', 'Audit write failed for {action}: {msg}', [
                'action' => $action,
                'msg' => $e->getMessage(),
            ]);
        }
    }
}
