-- WorldSignal migration 0002: login sessions, rate limits, audit log.

-- One row per login. The browser holds a random token; only its SHA-256 is stored,
-- so a database leak does not expose usable session tokens.
CREATE TABLE user_sessions (
    id                  BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    token_hash          CHAR(64)        NOT NULL,
    user_id             BIGINT UNSIGNED NOT NULL,
    active_company_id   BIGINT UNSIGNED NULL,
    csrf_token          CHAR(64)        NOT NULL,
    ip_address          VARCHAR(45)     NULL,
    user_agent          VARCHAR(255)    NULL,
    created_at          DATETIME        NOT NULL,
    last_seen_at        DATETIME        NOT NULL,
    expires_at          DATETIME        NOT NULL COMMENT 'absolute expiry',
    revoked_at          DATETIME        NULL,
    UNIQUE KEY uq_user_sessions_token (token_hash),
    KEY idx_user_sessions_user (user_id, revoked_at),
    KEY idx_user_sessions_expires (expires_at),
    CONSTRAINT fk_user_sessions_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_user_sessions_company FOREIGN KEY (active_company_id) REFERENCES companies (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Fixed-window counters, e.g. "login:ip:203.0.113.9" per 15 minutes.
CREATE TABLE rate_limits (
    bucket_key          VARCHAR(190)    NOT NULL,
    window_start        DATETIME        NOT NULL,
    hits                INT UNSIGNED    NOT NULL DEFAULT 0,
    PRIMARY KEY (bucket_key, window_start),
    KEY idx_rate_limits_window (window_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE audit_logs (
    id                  BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id          BIGINT UNSIGNED NULL,
    user_id             BIGINT UNSIGNED NULL,
    action              VARCHAR(80)     NOT NULL,
    entity_type         VARCHAR(60)     NULL,
    entity_id           BIGINT UNSIGNED NULL,
    ip_address          VARCHAR(45)     NULL,
    meta                LONGTEXT        NULL CHECK (meta IS NULL OR JSON_VALID(meta)),
    created_at          DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_audit_company (company_id, created_at),
    KEY idx_audit_user (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
