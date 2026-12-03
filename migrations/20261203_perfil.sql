-- Perfil personal: añade un teléfono opcional sin modificar las cuentas existentes.
-- Compatible con MySQL y MariaDB. Puede ejecutarse de nuevo.
SET @profile_phone_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='usuarios' AND COLUMN_NAME='telefono');
SET @profile_phone_sql = IF(@profile_phone_exists=0,'ALTER TABLE usuarios ADD COLUMN telefono VARCHAR(40) NULL AFTER email','SELECT 1');
PREPARE profile_phone_stmt FROM @profile_phone_sql;
EXECUTE profile_phone_stmt;
DEALLOCATE PREPARE profile_phone_stmt;
