CREATE TABLE IF NOT EXISTS google_calendar_connections (
 usuario_id INT UNSIGNED PRIMARY KEY,
 calendar_id VARCHAR(255) NOT NULL,
 refresh_secret TEXT NOT NULL,
 enabled TINYINT(1) NOT NULL DEFAULT 1,
 last_sync DATETIME NULL,
 last_error VARCHAR(255) NULL,
 FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS google_calendar_links (
 usuario_id INT UNSIGNED NOT NULL,
 reminder_id INT UNSIGNED NOT NULL,
 event_id VARCHAR(255) NOT NULL,
 local_hash CHAR(64) NOT NULL,
 remote_hash CHAR(64) NOT NULL,
 PRIMARY KEY(usuario_id,reminder_id),
 UNIQUE KEY google_event(usuario_id,event_id),
 FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB;
