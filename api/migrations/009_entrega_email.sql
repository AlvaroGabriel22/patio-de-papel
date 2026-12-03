-- Entrega por e-mail: cada pedido aprovado gera no máximo UM e-mail com os links de download (chave = pedido).

CREATE TABLE IF NOT EXISTS delivery_emails (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id    INT UNSIGNED NOT NULL,
  email       VARCHAR(190) NOT NULL,
  name        VARCHAR(120) NULL,
  materials   VARCHAR(255) NOT NULL,             -- slugs separados por vírgula
  status      VARCHAR(16)  NOT NULL DEFAULT 'pendente', -- pendente | enviado | falhou | cancelado
  attempts    TINYINT UNSIGNED NOT NULL DEFAULT 0,
  last_error  VARCHAR(500) NULL,
  sent_at     DATETIME     NULL,
  created_at  DATETIME     NOT NULL,
  updated_at  DATETIME     NOT NULL,
  UNIQUE KEY uq_delivery_order (order_id),
  KEY idx_delivery_status (status),
  CONSTRAINT fk_delivery_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
