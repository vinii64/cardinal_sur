<?php
/**
 * Módulo central de seguridad de Cardinal Sur.
 * Se carga desde conexion.php, así que aplica a todas las páginas.
 * No modifica la estructura de la base de datos.
 */

if (defined('CS_SEGURIDAD_CARGADA')) {
    return;
}
define('CS_SEGURIDAD_CARGADA', true);

/* Configuración opcional (credenciales de BD, modo debug). Ver config.example.php */
$cfgLocal = __DIR__ . '/../config.local.php';
if (is_file($cfgLocal)) {
    require_once $cfgLocal;
}
if (!defined('APP_DEBUG')) {
    define('APP_DEBUG', false);
}

/* ---------- Errores: nunca mostrar detalles internos al público ---------- */
ini_set('display_errors', APP_DEBUG ? '1' : '0');
ini_set('log_errors', '1');

/* ---------- Utilidades ---------- */
function es_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        return true;
    }
    return (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
}

/** Escapa texto para HTML (comillas simples y dobles incluidas). */
function e($valor): string
{
    return htmlspecialchars((string)$valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/* ---------- Cabeceras de seguridad ---------- */
if (!headers_sent()) {
    header_remove('X-Powered-By');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=()');
    header('Cross-Origin-Opener-Policy: same-origin');
    header(
        "Content-Security-Policy: default-src 'self'; " .
        "img-src 'self' data:; " .
        "style-src 'self' 'unsafe-inline' https://cdnjs.cloudflare.com; " .
        "font-src 'self' data: https://cdnjs.cloudflare.com; " .
        "script-src 'self'; connect-src 'self'; object-src 'none'; " .
        "base-uri 'self'; form-action 'self'; frame-ancestors 'none'"
    );
    if (es_https()) {
        header('Strict-Transport-Security: max-age=15552000');
    }
}

/** Evita que el navegador guarde en caché páginas con datos privados. */
function sin_cache(): void
{
    if (!headers_sent()) {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
    }
}

/* ---------- Sesiones seguras ---------- */
const SESION_INACTIVIDAD = 1800;   // 30 min sin actividad
const SESION_MAXIMA      = 28800;  // 8 h desde el inicio

function iniciar_sesion(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => es_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();

    $ahora = time();
    if (isset($_SESSION['_inicio'], $_SESSION['_ultimo'])) {
        if (($ahora - $_SESSION['_ultimo']) > SESION_INACTIVIDAD ||
            ($ahora - $_SESSION['_inicio']) > SESION_MAXIMA) {
            destruir_sesion();
            session_set_cookie_params([
                'lifetime' => 0, 'path' => '/', 'secure' => es_https(),
                'httponly' => true, 'samesite' => 'Lax',
            ]);
            session_start();
        }
    }
    if (!isset($_SESSION['_inicio'])) {
        $_SESSION['_inicio'] = $ahora;
    }
    $_SESSION['_ultimo'] = $ahora;
}

function destruir_sesion(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires'  => time() - 42000,
            'path'     => $p['path'],
            'domain'   => $p['domain'],
            'secure'   => $p['secure'],
            'httponly' => $p['httponly'],
            'samesite' => 'Lax',
        ]);
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

/* ---------- CSRF ---------- */
function csrf_token(): string
{
    iniciar_sesion();
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

/** Imprime el campo oculto que hay que poner dentro de cada <form method="post">. */
function csrf_campo(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_valido(): bool
{
    iniciar_sesion();
    $enviado = $_POST['_csrf'] ?? '';
    return is_string($enviado) && !empty($_SESSION['_csrf']) && hash_equals($_SESSION['_csrf'], $enviado);
}

/** Corta la petición si el token CSRF no es válido. Usar en todo POST. */
function exigir_csrf(): void
{
    if (!csrf_valido()) {
        http_response_code(403);
        exit('Solicitud no válida o sesión vencida. Volvé atrás, recargá la página e intentá de nuevo.');
    }
}

/* ---------- Contraseñas (compatibles con los MD5 existentes) ---------- */
/**
 * Gasta el mismo tiempo que una verificación real, para que la demora de la
 * respuesta no revele si un usuario existe o no.
 */
function password_senuelo(string $pass): void
{
    static $hash = null;
    if ($hash === null) {
        $hash = password_hash('senuelo-' . bin2hex(random_bytes(8)), PASSWORD_DEFAULT);
    }
    password_verify($pass, $hash);
}

function hash_es_md5(?string $hash): bool
{
    return $hash !== null && strlen($hash) === 32 && ctype_xdigit($hash);
}

/** Verifica una contraseña contra un hash bcrypt moderno o contra un MD5 viejo. */
function verificar_password(string $pass, ?string $hash): bool
{
    if ($hash === null || $hash === '') {
        password_senuelo($pass);
        return false;
    }
    if (hash_es_md5($hash)) {
        return hash_equals(strtolower($hash), md5($pass));
    }
    return password_verify($pass, $hash);
}

function password_necesita_actualizar(string $hash): bool
{
    return hash_es_md5($hash) || password_needs_rehash($hash, PASSWORD_DEFAULT);
}

/* ---------- Límite de intentos (sin tocar la base de datos) ---------- */
function rl_archivo(string $clave): string
{
    $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'cardinal_sur_rl';
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    return $dir . DIRECTORY_SEPARATOR . hash('sha256', $clave) . '.json';
}

function rl_leer(string $clave, int $ventana): array
{
    $f = rl_archivo($clave);
    if (!is_file($f)) {
        return [];
    }
    $datos = json_decode((string)@file_get_contents($f), true);
    if (!is_array($datos)) {
        return [];
    }
    $limite = time() - $ventana;
    return array_values(array_filter($datos, function ($t) use ($limite) {
        return is_int($t) && $t > $limite;
    }));
}

/** Devuelve los segundos que faltan para poder reintentar (0 = no está bloqueado). */
function rl_espera(string $clave, int $max, int $ventana): int
{
    $intentos = rl_leer($clave, $ventana);
    if (count($intentos) < $max) {
        return 0;
    }
    return max(1, ($intentos[0] + $ventana) - time());
}

function rl_fallo(string $clave, int $ventana): void
{
    $f = rl_archivo($clave);
    $fp = @fopen($f, 'c+');
    if (!$fp) {
        return;
    }
    flock($fp, LOCK_EX);
    $intentos = rl_leer($clave, $ventana);
    $intentos[] = time();
    ftruncate($fp, 0);
    fwrite($fp, json_encode($intentos));
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
}

function rl_limpiar(string $clave): void
{
    $f = rl_archivo($clave);
    if (is_file($f)) {
        @unlink($f);
    }
}

/** IP del cliente. Solo REMOTE_ADDR: las cabeceras X-Forwarded-For las puede falsificar cualquiera. */
function ip_cliente(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

function texto_espera(int $segundos): string
{
    $min = (int)ceil($segundos / 60);
    return 'Demasiados intentos. Probá de nuevo en ' . $min . ' minuto' . ($min == 1 ? '' : 's') . '.';
}

/* ---------- Administradores (se valida contra la BD en cada petición) ---------- */
function es_admin(): bool
{
    global $conexion;
    iniciar_sesion();
    if (empty($_SESSION['id']) || empty($_SESSION['usuario'])) {
        return false;
    }
    $id = (int)$_SESSION['id'];
    $stmt = $conexion->prepare("SELECT admin FROM usuarios WHERE id = ?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $fila && (int)$fila['admin'] === 1;
}

function requerir_admin(): void
{
    iniciar_sesion();
    sin_cache();
    if (empty($_SESSION['usuario'])) {
        header('Location: login.php');
        exit;
    }
    if (!es_admin()) {
        header('Location: index.php');
        exit;
    }
}
