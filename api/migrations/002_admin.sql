-- S2: sessões do painel, rate limit genérico, metadados de mídia e anti-replay do TOTP.

ALTER TABLE media
  ADD COLUMN width SMALLINT UNSIGNED NULL AFTER size,
  ADD COLUMN height SMALLINT UNSIGNED NULL AFTER width,
  ADD COLUMN original_name VARCHAR(190) NOT NULL DEFAULT '' AFTER alt;

-- totp_secret passa a guardar o segredo cifrado (nonce + MAC em base64 ≈ 96 caracteres)
ALTER TABLE admins
  MODIFY COLUMN totp_secret VARCHAR(255) NULL,
  ADD COLUMN totp_last_step BIGINT UNSIGNED NULL AFTER totp_secret;

CREATE TABLE IF NOT EXISTS admin_sessions (
  id                  CHAR(64)     PRIMARY KEY, -- sha256 do token do cookie (o token em si nunca é gravado)
  admin_id            INT UNSIGNED NOT NULL,
  csrf_token          CHAR(64)     NOT NULL,
  mfa_ok              TINYINT(1)   NOT NULL DEFAULT 0,
  pending_totp_secret VARCHAR(255) NULL,       -- cifrado; só durante o cadastro do 2FA
  ip                  VARCHAR(45)  NULL,
  user_agent          VARCHAR(255) NULL,
  created_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_seen_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at          DATETIME     NOT NULL,
  KEY idx_sessions_admin (admin_id),
  KEY idx_sessions_expires (expires_at),
  CONSTRAINT fk_sessions_admin FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rate_limits (
  bucket       VARCHAR(190) PRIMARY KEY,
  hits         INT UNSIGNED NOT NULL DEFAULT 0,
  window_start DATETIME     NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
