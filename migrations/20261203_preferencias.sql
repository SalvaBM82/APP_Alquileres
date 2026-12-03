-- Preferencia de apariencia personal, independiente del dispositivo.
CREATE TABLE IF NOT EXISTS usuarios_preferencias (
 usuario_id INT UNSIGNED NOT NULL PRIMARY KEY,
 tema ENUM('light','dark','auto') NOT NULL DEFAULT 'light',
 CONSTRAINT fk_preferencias_usuario FOREIGN KEY(usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB;
