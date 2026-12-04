<?php
require_once __DIR__ . '/conexion.php';
iniciar_sesion();
sin_cache();

if (isset($_SESSION['socio_id'])) {
    header('Location: miCuenta.php');
    exit;
}

$error = '';
$MAX_INTENTOS = 5;
$VENTANA = 900; // 15 minutos

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_csrf();

    $identificador = isset($_POST['identificador']) && is_string($_POST['identificador']) ? mb_substr(trim($_POST['identificador']), 0, 100) : '';
    $pass = isset($_POST['contrasenia']) && is_string($_POST['contrasenia']) ? $_POST['contrasenia'] : '';

    $claveIp   = 'socio-ip|' . ip_cliente();
    $claveUser = 'socio-user|' . strtolower($identificador);
    $espera = max(rl_espera($claveIp, $MAX_INTENTOS * 3, $VENTANA), rl_espera($claveUser, $MAX_INTENTOS, $VENTANA));

    if ($identificador === '' || $pass === '') {
        $error = 'Completá todos los campos.';
    } elseif ($espera > 0) {
        $error = texto_espera($espera);
    } elseif (strlen($pass) > 1024) {
        $error = 'Datos incorrectos.';
    } else {
        $stmt = mysqli_prepare($conexion, "SELECT id_socio, nombre, password FROM socios WHERE email = ? OR dni = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, "ss", $identificador, $identificador);
        mysqli_stmt_execute($stmt);
        $socio = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

        // Acepta tanto los MD5 viejos como bcrypt (ver inc/seguridad.php)
        $passOk = verificar_password($pass, $socio['password'] ?? null);

        if ($passOk) {
            // Mejora gradual: si la clave estaba en MD5, se guarda como bcrypt
            // (solo cambia el valor de esa celda, no la estructura de la tabla).
            if (password_necesita_actualizar($socio['password'])) {
                $nuevo = password_hash($pass, PASSWORD_DEFAULT);
                $up = mysqli_prepare($conexion, "UPDATE socios SET password = ? WHERE id_socio = ?");
                $sid = (int)$socio['id_socio'];
                mysqli_stmt_bind_param($up, "si", $nuevo, $sid);
                mysqli_stmt_execute($up);
                mysqli_stmt_close($up);
            }

            rl_limpiar($claveIp);
            rl_limpiar($claveUser);

            session_regenerate_id(true);
            $_SESSION['socio_id'] = (int)$socio['id_socio'];
            $_SESSION['socio_nombre'] = $socio['nombre'];
            unset($_SESSION['_csrf']);
            header('Location: miCuenta.php');
            exit;
        }

        rl_fallo($claveIp, $VENTANA);
        rl_fallo($claveUser, $VENTANA);
        $error = 'Datos incorrectos.';
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ingresá - Cardinal Sur Off Road</title>
    <link rel="stylesheet" href="styles/login.css">
    <link rel="icon" type="image/x-icon" href="assets/favicon.png">
    <style>
        .login-card h2 { text-align: center; color: #fd5c01; }
        .msg-error { color: #ff6b6b; text-align: center; margin: 0 0 10px; font-size: 14px; }
        .links { text-align: center; margin-top: 14px; font-size: 14px; }
        .links a { color: #fd5c01; text-decoration: none; display: block; margin-top: 6px; }
        .links a:hover { text-decoration: underline; }
        .links .admin { color: #888; font-size: 12px; margin-top: 16px; }
    </style>
</head>
<body>

<div class="login-container">
    <div class="login-card">

        <div class="logo">
            <img src="assets/logoLetras.png" alt="Cardinal Sur">
        </div>

        <h2>Mi cuenta de socio</h2>

        <?php if ($error !== ''): ?>
            <p class="msg-error"><?php echo e($error); ?></p>
        <?php endif; ?>

        <form action="" method="POST">
            <?php echo csrf_campo(); ?>
            <input type="text" name="identificador" placeholder="Email o DNI" maxlength="100" required
                   value="<?php echo isset($_POST['identificador']) ? e($_POST['identificador']) : ''; ?>">
            <input type="password" name="contrasenia" placeholder="Contraseña" required>
            <button type="submit">Ingresar</button>
        </form>

        <div class="links">
            <a href="sociosRegistro.php">¿Todavía no sos socio? Registrate acá</a>

            <a class="admin" href="login.php">Acceso administradores</a>
        </div>

    </div>
</div>

</body>
</html>
