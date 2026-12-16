ALTER TABLE users
    ADD COLUMN email_verified_at DATETIME NULL,
    ADD COLUMN pending_email VARCHAR(255) NULL;

UPDATE users SET email_verified_at = CURRENT_TIMESTAMP WHERE email_verified_at IS NULL;

CREATE TABLE email_verification_tokens (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    email VARCHAR(255) NOT NULL,
    token_hash CHAR(64) NOT NULL,
    purpose VARCHAR(20) NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_email_verification_token_hash (token_hash),
    KEY idx_email_verification_user_purpose (user_id, purpose, created_at),
    KEY idx_email_verification_expiry (expires_at),
    CONSTRAINT fk_email_verification_user
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT chk_email_verification_purpose
        CHECK (purpose IN ('registration', 'email_change'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
