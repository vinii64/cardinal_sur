<?php
/**
 * Alta de usuarios del panel (tabla `usuarios`).
 * ANTES: cualquiera podía crear cuentas y tenía inyección SQL.
 * AHORA: solo un administrador logueado puede crear usuarios (sin permisos de admin).
 */
require_once __DIR__ . '/conexion.php';
iniciar_sesion();
requerir_admin();

$mensaje = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['usuario'])) {
    exigir_csrf();

    $usuario = mb_substr(trim((string)($_POST['usuario'] ?? '')), 0, 50);
    $email = trim((string)($_POST['email'] ?? ''));
    $dni = trim((string)($_POST['dni'] ?? ''));
    $pass = is_string($_POST['contrasenia'] ?? null) ? $_POST['contrasenia'] : '';

    if ($usuario === '' || $email === '' || $dni === '' || $pass === '') {
        $mensaje = 'Completá todos los campos.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) {
        $mensaje = 'El email no es válido.';
    } elseif (!preg_match('/^\d{6,10}$/', $dni)) {
        $mensaje = 'El DNI debe tener entre 6 y 10 números.';
    } elseif (strlen($pass) < 10 || strlen($pass) > 72) {
        $mensaje = 'La contraseña debe tener entre 10 y 72 caracteres.';
    } else {
        $stmt = $conexion->prepare("SELECT id FROM usuarios WHERE email = ? OR usuario = ? LIMIT 1");
        $stmt->bind_param('ss', $email, $usuario);
        $stmt->execute();
        $existe = $stmt->get_result()->num_rows > 0;
        $stmt->close();

        if ($existe) {
            $mensaje = 'El correo o el usuario ya están en uso.';
        } else {
            $hash = password_hash($pass, PASSWORD_DEFAULT);
            $admin = 0; // los administradores se asignan a mano, nunca desde un formulario
            $stmt = $conexion->prepare("INSERT INTO usuarios (dni, email, usuario, contrasenia, admin) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param('ssssi', $dni, $email, $usuario, $hash, $admin);
            $mensaje = $stmt->execute() ? 'Cuenta creada correctamente.' : 'No se pudo crear la cuenta.';
            $stmt->close();
        }
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title>Nuevo usuario - Cardinal Sur Off Road</title>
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
            <img src="assets/logoLetras.png" alt="Cardinal Sur">
        </div>

        <?php if ($mensaje !== ''): ?>
            <p class="msg-error"><?php echo e($mensaje); ?></p>
        <?php endif; ?>

        <form action="" method="POST" autocomplete="off">
            <?php echo csrf_campo(); ?>
            <input type="text" name="usuario" placeholder="Usuario" maxlength="50" required>
            <input type="email" name="email" placeholder="Email" maxlength="100" required>
            <input type="text" name="dni" placeholder="DNI" maxlength="10" required>
            <input type="password" name="contrasenia" placeholder="Contraseña (mínimo 10 caracteres)" required>
            <button type="submit">Crear usuario</button>
        </form>

        <div class="cartel">
            <p><a href="adminGaleria.php">Volver al panel</a></p>
        </div>

    </div>
</div>

</body>
</html>
