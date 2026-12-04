<?php
/**
 * Copiá este archivo como config.local.php y completá los datos.
 * config.local.php NO se debe subir a GitHub (está en .gitignore).
 *
 * Recomendado en producción: no usar "root". Crear un usuario solo para la web:
 *   CREATE USER 'cardinal_web'@'localhost' IDENTIFIED BY 'una-clave-larga-y-unica';
 *   GRANT SELECT, INSERT, UPDATE, DELETE ON cardinal_sur_db.* TO 'cardinal_web'@'localhost';
 */
define('DB_HOST', 'localhost');
define('DB_USER', 'cardinal_web');
define('DB_PASS', 'cambiame');
define('DB_NAME', 'cardinal_sur_db');

// define('DB_CHARSET', 'utf8mb4');   // solo si estás seguro de que tus datos están bien codificados
define('APP_DEBUG', false);          // true solo en tu computadora, nunca en el servidor público
