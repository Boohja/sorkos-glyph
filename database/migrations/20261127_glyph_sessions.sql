CREATE TABLE IF NOT EXISTS glyph_sessions (
  session_id VARBINARY(256) NOT NULL,
  payload MEDIUMBLOB NOT NULL,
  expires_at BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (session_id),
  KEY idx_glyph_sessions_expires_at (expires_at)
) ENGINE=InnoDB;
