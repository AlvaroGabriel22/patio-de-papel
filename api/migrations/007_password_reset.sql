-- Recuperação de senha do painel por e-mail.
-- O link leva um token aleatório; aqui só fica o sha256 dele. Vale 30 min e é de uso único.

CREATE TABLE IF NOT EXISTS admin_password_resets (
  id         CHAR(64)     PRIMARY KEY,
  admin_id   INT UNSIGNED NOT NULL,
  ip         VARCHAR(45)  NULL,
  created_at DATETIME     NOT NULL,
  expires_at DATETIME     NOT NULL,
  used_at    DATETIME     NULL,
  KEY idx_resets_admin (admin_id),
  KEY idx_resets_expires (expires_at),
  CONSTRAINT fk_resets_admin FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
