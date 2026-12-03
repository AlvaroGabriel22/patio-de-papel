-- S4: webhooks da Kiwify e Conversions API da Meta.

ALTER TABLE orders
  ADD COLUMN name           VARCHAR(120) NULL AFTER bumps_json,
  ADD COLUMN product_id     VARCHAR(64)  NULL AFTER kiwify_order_id,
  ADD COLUMN product_name   VARCHAR(190) NULL AFTER product_id,
  ADD COLUMN payment_method VARCHAR(32)  NULL AFTER amount_cents,
  ADD COLUMN approved_at    DATETIME     NULL AFTER payment_method,
  ADD COLUMN capi_sent_at   DATETIME     NULL,
  ADD COLUMN capi_error     VARCHAR(500) NULL,
  ADD KEY idx_orders_phone (phone),
  ADD KEY idx_orders_email (email),
  ADD KEY idx_orders_status (status);

ALTER TABLE leads
  ADD KEY idx_leads_email (email);

-- Erro de processamento de um evento (o evento cru continua guardado para reprocessar).
ALTER TABLE webhook_events
  ADD COLUMN error VARCHAR(500) NULL AFTER processed_at;
