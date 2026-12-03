<?php
// Copia este archivo como backup-cloud.local.php (ignorado por Git).
// El fichero rclone.conf debe estar FUERA de la raíz web de Apache.
return [
    'rclone' => 'C:/rclone/rclone.exe',
    'config' => 'C:/APP_Alquileres_privado/rclone.conf',
    'remote' => 'alquileres_crypt',
    // Carpeta exclusiva de ESTA instalación dentro del remoto cifrado.
    'folder' => 'APP_Alquileres/backups',
];
