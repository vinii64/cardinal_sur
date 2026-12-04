<?php
require_once __DIR__ . '/inc/seguridad.php';

// Credenciales: se toman de config.local.php si existe (ver config.example.php).
// Si no existe, se usan los valores de desarrollo originales (XAMPP).
$dbHost = defined('DB_HOST') ? DB_HOST : 'localhost';
$dbUser = defined('DB_USER') ? DB_USER : 'root';
$dbPass = defined('DB_PASS') ? DB_PASS : '';
$dbName = defined('DB_NAME') ? DB_NAME : 'cardinal_sur_db';

mysqli_report(MYSQLI_REPORT_OFF);
$conexion = @new mysqli($dbHost, $dbUser, $dbPass, $dbName);

if ($conexion->connect_error) {
    // El detalle va al log del servidor, no a la pantalla del visitante.
    error_log('Cardinal Sur - error de conexión a la BD: ' . $conexion->connect_error);
    http_response_code(503);
    exit('El sitio no está disponible en este momento. Intentá de nuevo más tarde.');
}

// Solo si lo definís en config.local.php. No se fuerza para no alterar cómo se
// leen los datos que ya están guardados en la base.
if (defined('DB_CHARSET') && DB_CHARSET) {
    $conexion->set_charset(DB_CHARSET);
}
unset($dbHost, $dbUser, $dbPass, $dbName);
