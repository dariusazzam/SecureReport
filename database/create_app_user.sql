CREATE USER IF NOT EXISTS 'securereport_app'@'localhost'
  IDENTIFIED BY 'GANTI_DENGAN_PASSWORD_KUAT';

CREATE USER IF NOT EXISTS 'securereport_app'@'127.0.0.1'
  IDENTIFIED BY 'GANTI_DENGAN_PASSWORD_KUAT';

GRANT SELECT, INSERT, UPDATE, DELETE
  ON `securereport`.*
  TO 'securereport_app'@'localhost';

GRANT SELECT, INSERT, UPDATE, DELETE
  ON `securereport`.*
  TO 'securereport_app'@'127.0.0.1';

FLUSH PRIVILEGES;
