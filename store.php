<?php
require_once __DIR__ . '/inc/seguridad.php';
iniciar_sesion();
require_once __DIR__ . '/conexion.php';

// Los productos se cargan desde el panel de admin (adminGaleria.php)
$conexion->set_charset('utf8mb4');
$res = $conexion->query("SELECT nombre, descripcion, precio, imagen FROM productos ORDER BY id_producto");
$productos = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];

/** 30000 -> "30.000" | 1500.5 -> "1.500,50" */
function formato_precio($precio): string
{
    $n = (float)$precio;
    return number_format($n, floor($n) == $n ? 0 : 2, ',', '.');
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tienda - Cardinal Sur</title>

    <link rel="stylesheet" href="styles/style.css">
    <link rel="icon" type="image/x-icon" href="assets/favicon.png">
    <link rel="stylesheet" href="styles/store.css">

</head>


<body>

    
<div class="navbar"> 


  <a class="menu" href="index.php">
    <img src="assets/logoLetras.png" class="iconoCardinal">
  </a>

  <a class="menu" href="gallery.php">
    <img src="assets/image.svg" class="icono"> <p>GALERÍA</p>
  </a>

  <a class="menu" href="store.php">
  <img src="assets/store.svg" class="icono"> <p>TIENDA</p>
  </a>

  <a class="menu" href="help.php">
    <img src="assets/help.svg" class="icono"> <p>ACERCA</p>
  </a>

  <?php if (isset($_SESSION['usuario']) && isset($_SESSION['admin']) && $_SESSION['admin'] == 1): ?>
    <a class="menu" href="adminGaleria.php">
      <img src="assets/admin.svg" class="icono"> <p>ADMIN</p>
    </a>

  <?php endif; ?>

  <!-- si hay un socio logueado muestra MI CUENTA, si no muestra UNIRSE -->
<?php if (isset($_SESSION['socio_id'])): ?>
  <a class="menu" href="miCuenta.php">
    <img src="assets/socio.svg" class="icono"> <p>MI CUENTA</p>
  </a>

<?php elseif (!isset($_SESSION['admin']) || $_SESSION['admin'] != 1): ?>
  <a class="menu" href="sociosRegistro.php">
    <img src="assets/socio.svg" class="icono"> <p>UNIRSE</p>
  </a>
<?php endif; ?>



  <!-- esto hace q cuando no estas logeado (admin o socio) muestre el boton de login pero si lo estas muestre el boton de logout -->
  <?php if (isset($_SESSION['usuario']) || isset($_SESSION['socio_id'])): ?>
    <a class="menu" href="logout.php">
      <img src="assets/logout.svg" class="icono"> <p>CERRAR SESIÓN</p>
    </a>
  <?php else: ?>
    <a class="menu" href="loginSocio.php">
      <img src="assets/login.svg" class="icono"> <p>INGRESA</p>
    </a>
  <?php endif; ?>
<!-- esto hace q cuando no estas logeado muestre el boton de login pero si lo estas muestre el boton de logout -->



</div>


<div class="tienda-container">

    <h1></h1>

    <div class="productos">

        <?php foreach ($productos as $producto): ?>
        <div class="card-producto">
            <img src="<?php echo e($producto['imagen']); ?>" alt="<?php echo e($producto['nombre']); ?>">

            <div class="info-producto">
                <h2><?php echo e($producto['nombre']); ?></h2>
                <p><?php echo e($producto['descripcion']); ?></p>

            <span>$<?php echo formato_precio($producto['precio']); ?></span>

            </div>
        </div>
        <?php endforeach; ?>

    </div>

</div>

      <div class="precioCarrito">
        <h3>Contactanos</h3>
        <div class="precioRow">
          <a class="wspBtn" href="https://chat.whatsapp.com/GSz9qRSSgb8JSdfMf68AOc" target="_blank" rel="noopener noreferrer">WhatsApp</a>
          
        </div>
      </div>

      <script src="scripts/store.js"></script>

    </body>
    </html>
