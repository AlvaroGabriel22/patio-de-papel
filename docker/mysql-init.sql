-- Roda só na primeira criação do volume. Banco separado para os testes de integração.
CREATE DATABASE IF NOT EXISTS kit_natal_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON kit_natal_test.* TO 'kit'@'%';
