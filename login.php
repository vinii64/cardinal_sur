<?php
require_once __DIR__ . '/conexion.php';
iniciar_sesion();
sin_cache();

$error = '';
$MAX_INTENTOS = 5;
$VENTANA = 900; // 15 minutos

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['usuario'])) {
    exigir_csrf();

    $usuario = mb_substr(trim((string)$_POST['usuario']), 0, 50);
    $contrasenia = is_string($_POST['contrasenia'] ?? null) ? $_POST['contrasenia'] : '';

    $claveIp   = 'admin-ip|' . ip_cliente();
    $claveUser = 'admin-user|' . strtolower($usuario);
    $espera = max(rl_espera($claveIp, $MAX_INTENTOS * 3, $VENTANA), rl_espera($claveUser, $MAX_INTENTOS, $VENTANA));

    if ($espera > 0) {
        $error = texto_espera($espera);
    } elseif ($usuario === '' || $contrasenia === '' || strlen($contrasenia) > 1024) {
        $error = 'Usuario o contraseña incorrectos';
    } else {
        $stmt = $conexion->prepare("SELECT id, usuario, contrasenia, admin FROM usuarios WHERE usuario = ? LIMIT 1");
        $stmt->bind_param('s', $usuario);
        $stmt->execute();
        $datos = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        $ok = verificar_password($contrasenia, $datos['contrasenia'] ?? null);

        if ($ok) {
            // Mejora gradual: si la clave estaba en MD5, se guarda como bcrypt
            // (solo cambia el valor de esa celda, no la estructura de la tabla).
            if (password_necesita_actualizar($datos['contrasenia'])) {
                $nuevo = password_hash($contrasenia, PASSWORD_DEFAULT);
                $up = $conexion->prepare("UPDATE usuarios SET contrasenia = ? WHERE id = ?");
                $uid = (int)$datos['id'];
                $up->bind_param('si', $nuevo, $uid);
                $up->execute();
                $up->close();
            }

            rl_limpiar($claveIp);
            rl_limpiar($claveUser);

            session_regenerate_id(true);
            $_SESSION['usuario'] = $datos['usuario'];
            $_SESSION['id'] = (int)$datos['id'];
            $_SESSION['admin'] = (int)$datos['admin'];
            unset($_SESSION['_csrf']);

            header('Location: index.php');
            exit;
        }

        rl_fallo($claveIp, $VENTANA);
        rl_fallo($claveUser, $VENTANA);
        $error = 'Usuario o contraseña incorrectos';
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title>Inicia sesión - Cardinal Sur Off Road</title>
    <link rel="stylesheet" href="styles/login.css">
    <link rel="icon" type="image/x-icon" href="assets/favicon.png">
    <style>
        .msg-error { color: #ff6b6b; text-align: center; margin: 0 0 10px; font-size: 14px; }
    </style>
</head>
<body>

<div class="login-container">
    <div class="login-card">

        <div class="logo">
            <img src="assets/logoLetras.png" alt="Cardinal Sur" >
        </div>

        <?php if ($error !== ''): ?>
            <p class="msg-error"><?php echo e($error); ?></p>
        <?php endif; ?>

        <form action="" method="post" autocomplete="off">
            <?php echo csrf_campo(); ?>

            <input type="text" name="usuario" placeholder="Usuario" maxlength="50" required>

            <input type="password" name="contrasenia" placeholder="Contraseña" required>

            <button type="submit">Iniciar sesión</button>

        </form>

    </div>
</div>

</body>
</html>
