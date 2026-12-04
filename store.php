<?php
require_once __DIR__ . '/inc/seguridad.php';
iniciar_sesion();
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

        <div class="card-producto">

            <img src="assets/remera.png">

            <div class="info-producto">
                <h2>Remera Cardinal Sur</h2>
                <p>Remera negra lisa con estampado frontal</p>

            <span>$30.000</span>

            </div>
        </div>


        <div class="card-producto">
            <img src="assets/gorra.png">

            <div class="info-producto">
                <h2>Gorra Cardinal Sur</h2>
                <p>Gorra negra clásica con logo bordado al frente</p>

            <span>$15.000</span>


            </div>
        </div>


        <div class="card-producto">
            <img src="assets/banderin.png">

            <div class="info-producto">
                <h2>Banderin Cardinal Sur</h2>
                <p>Banderín naranja con diseño invertido y mástil negro</p>

            <span>$8.000</span>


            </div>
        </div>

        
        <div class="card-producto">
            <img src="assets/taza.png">

            <div class="info-producto">
                <h2>Taza Cardinal Sur</h2>
                <p>aza de cerámica negra mate con logo centrado.</p>

            <span>$5.000</span>


            </div>
        </div>
        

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
