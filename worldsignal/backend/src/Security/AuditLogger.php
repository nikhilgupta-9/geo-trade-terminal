<?php

declare(strict_types=1);

namespace WorldSignal\Security;

use WorldSignal\Database\Database;
use WorldSignal\Logging\Logger;

/** Writes security-relevant events (logins, role changes, …) to audit_logs. Never throws. */
final class AuditLogger
{
    public function __construct(
        private readonly Database $db,
        private readonly Logger $logger,
    ) {
    }

    /** @param array<string, mixed> $meta */
    public function record(string $action, ?int $userId, ?int $companyId = null, ?string $ip = null, ?string $entityType = null, ?int $entityId = null, array $meta = []): void
    {
        try {
            $this->db->run(
                'INSERT INTO audit_logs (company_id, user_id, action, entity_type, entity_id, ip_address, meta)
                 VALUES (:company, :user, :action, :etype, :eid, :ip, :meta)',
                [
                    'company' => $companyId,
                    'user' => $userId,
                    'action' => $action,
                    'etype' => $entityType,
                    'eid' => $entityId,
                    'ip' => $ip !== null && $ip !== '' ? substr($ip, 0, 45) : null,
                    'meta' => $meta === [] ? null : json_encode(Logger::sanitise($meta), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                ],
            );
        } catch (\Throwable $e) {
            $this->logger->error('Audit log write failed', ['action' => $action, 'exception' => $e]);
        }
    }
}
