-- Recaptação pelo WhatsApp: o conector (fora da Hostinger) busca os envios na API, gera o texto com a IA,
-- envia texto + PDF de brinde + link e devolve o resultado.

-- Configuração (linha única, id = 1). Valores padrão ficam em WhatsApp\Settings::DEFAULTS.
CREATE TABLE IF NOT EXISTS whatsapp_settings (
  id                         TINYINT UNSIGNED PRIMARY KEY,
  enabled                    TINYINT(1)   NOT NULL DEFAULT 0,
  delay_min_hours            SMALLINT UNSIGNED NOT NULL,
  delay_max_hours            SMALLINT UNSIGNED NOT NULL,
  max_age_days               SMALLINT UNSIGNED NOT NULL,
  window_start_hour          TINYINT UNSIGNED NOT NULL,   -- horário de Brasília
  window_end_hour            TINYINT UNSIGNED NOT NULL,
  daily_limit                SMALLINT UNSIGNED NOT NULL,
  interval_min_seconds       SMALLINT UNSIGNED NOT NULL,  -- pausa entre um lead e outro
  interval_max_seconds       SMALLINT UNSIGNED NOT NULL,
  gift_media_id              INT UNSIGNED NULL,
  site_url                   VARCHAR(500) NOT NULL DEFAULT '',
  persona_prompt             TEXT         NOT NULL,
  fallback_template          TEXT         NOT NULL,
  connector_token_hash       CHAR(64)     NULL,           -- sha256; o token em si só aparece uma vez no painel
  connector_token_created_at DATETIME     NULL,
  updated_at                 DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_wa_gift FOREIGN KEY (gift_media_id) REFERENCES media(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Estado informado pelo conector (linha única, id = 1).
CREATE TABLE IF NOT EXISTS whatsapp_connector (
  id               TINYINT UNSIGNED PRIMARY KEY,
  state            VARCHAR(16)  NOT NULL DEFAULT 'offline', -- starting | qr | connected | disconnected | logged_out | stopped
  qr               TEXT         NULL,
  qr_at            DATETIME     NULL,
  phone            VARCHAR(20)  NULL,
  ai_provider      VARCHAR(20)  NULL,
  ai_model         VARCHAR(80)  NULL,
  version          VARCHAR(20)  NULL,
  last_seen_at     DATETIME     NULL,
  logout_requested TINYINT(1)   NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Uma recaptação por lead (e nunca duas para o mesmo telefone).
CREATE TABLE IF NOT EXISTS recovery_messages (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  lead_id          INT UNSIGNED NOT NULL,
  phone            VARCHAR(16)  NOT NULL,
  status           VARCHAR(12)  NOT NULL,  -- claimed | sent | failed | unknown | skipped | cancelled
  attempts         TINYINT UNSIGNED NOT NULL DEFAULT 0,
  claim_expires_at DATETIME     NULL,
  text             TEXT         NULL,      -- texto exatamente como foi enviado
  ai_used          TINYINT(1)   NOT NULL DEFAULT 0,
  error            VARCHAR(500) NULL,
  wa_message_id    VARCHAR(64)  NULL,
  claimed_at       DATETIME     NULL,
  sent_at          DATETIME     NULL,
  created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_recovery_lead (lead_id),
  KEY idx_recovery_phone (phone, status),
  KEY idx_recovery_claimed (claimed_at),
  CONSTRAINT fk_recovery_lead FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Respostas dos leads (só de quem recebeu uma recaptação; outras conversas do número nunca chegam aqui).
CREATE TABLE IF NOT EXISTS whatsapp_replies (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  phone         VARCHAR(16)   NOT NULL,
  lead_id       INT UNSIGNED  NULL,
  text          VARCHAR(1000) NOT NULL,
  is_optout     TINYINT(1)    NOT NULL DEFAULT 0,
  wa_message_id VARCHAR(64)   NULL,
  received_at   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_reply_msg (wa_message_id),
  KEY idx_reply_phone (phone),
  CONSTRAINT fk_reply_lead FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
