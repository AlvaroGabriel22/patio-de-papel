-- Kit Natal 20 Dias — schema inicial (MySQL 8 / MariaDB 10.6+, utf8mb4)
-- Datas em UTC.

CREATE TABLE IF NOT EXISTS offers (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slug             VARCHAR(64)  NOT NULL,
  title            VARCHAR(160) NOT NULL,
  price_cents      INT UNSIGNED NOT NULL,
  compare_cents    INT UNSIGNED NULL,
  discount_enabled TINYINT(1)   NOT NULL DEFAULT 1,
  checkout_url     VARCHAR(500) NOT NULL,
  countdown_until  DATETIME     NULL,
  active           TINYINT(1)   NOT NULL DEFAULT 1,
  created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_offers_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS offer_blocks (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  offer_id   INT UNSIGNED NOT NULL,
  type       VARCHAR(32)  NOT NULL,
  json       JSON         NOT NULL,
  sort       SMALLINT     NOT NULL DEFAULT 0,
  updated_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_blocks_offer (offer_id, sort),
  CONSTRAINT fk_blocks_offer FOREIGN KEY (offer_id) REFERENCES offers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS days (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  offer_id      INT UNSIGNED NOT NULL,
  day_num       TINYINT UNSIGNED NOT NULL,
  title         VARCHAR(160) NOT NULL,
  skill         VARCHAR(120) NOT NULL,
  learns        VARCHAR(500) NOT NULL DEFAULT '',
  preview_image VARCHAR(500) NULL,
  UNIQUE KEY uq_days_offer_num (offer_id, day_num),
  CONSTRAINT chk_day_num CHECK (day_num BETWEEN 1 AND 20),
  CONSTRAINT fk_days_offer FOREIGN KEY (offer_id) REFERENCES offers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS media (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  path       VARCHAR(255) NOT NULL,
  mime       VARCHAR(64)  NOT NULL,
  size       INT UNSIGNED NOT NULL,
  sha256     CHAR(64)     NOT NULL,
  alt        VARCHAR(255) NOT NULL DEFAULT '',
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_media_path (path),
  KEY idx_media_sha (sha256)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS leads (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  phone_e164     VARCHAR(16)  NULL,
  name           VARCHAR(120) NULL,
  email          VARCHAR(190) NULL,
  source         ENUM('popup','checkout','abandono') NOT NULL,
  consent_at     DATETIME     NULL,
  consent_text   VARCHAR(500) NULL,
  unsubscribed_at DATETIME    NULL,
  utm_source     VARCHAR(120) NULL,
  utm_medium     VARCHAR(120) NULL,
  utm_campaign   VARCHAR(190) NULL,
  utm_content    VARCHAR(190) NULL,
  utm_term       VARCHAR(190) NULL,
  ip             VARCHAR(45)  NULL,
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_leads_phone (phone_e164),
  KEY idx_leads_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS orders (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kiwify_order_id VARCHAR(64)  NOT NULL,
  status          VARCHAR(32)  NOT NULL,
  amount_cents    INT UNSIGNED NOT NULL DEFAULT 0,
  bumps_json      JSON         NULL,
  phone           VARCHAR(16)  NULL,
  email           VARCHAR(190) NULL,
  utm_source      VARCHAR(120) NULL,
  utm_medium      VARCHAR(120) NULL,
  utm_campaign    VARCHAR(190) NULL,
  utm_content     VARCHAR(190) NULL,
  utm_term        VARCHAR(190) NULL,
  created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_orders_kiwify (kiwify_order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS webhook_events (
  id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  provider        VARCHAR(32)  NOT NULL,
  event           VARCHAR(64)  NOT NULL,
  idempotency_key VARCHAR(160) NULL,
  payload_json    JSON         NOT NULL,
  signature_ok    TINYINT(1)   NOT NULL DEFAULT 0,
  received_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  processed_at    DATETIME     NULL,
  UNIQUE KEY uq_webhook_idem (provider, idempotency_key),
  KEY idx_webhook_event (provider, event)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admins (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email         VARCHAR(190) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  totp_secret   VARCHAR(64)  NULL,
  failed_logins TINYINT UNSIGNED NOT NULL DEFAULT 0,
  locked_until  DATETIME     NULL,
  last_login    DATETIME     NULL,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_admins_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS audit_log (
  id        BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  admin_id  INT UNSIGNED NULL,
  action    VARCHAR(64)  NOT NULL,
  diff_json JSON         NULL,
  ip        VARCHAR(45)  NULL,
  at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_audit_at (at),
  CONSTRAINT fk_audit_admin FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
