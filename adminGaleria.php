<?php
include('conexion.php');
iniciar_sesion();
requerir_admin();   // valida contra la BD en cada petición

$mensaje = '';

/* ===== Funciones de los productos de la tienda ===== */

const PRODUCTOS_CARPETA = 'assets/productos/';

/**
 * Ejecuta $tarea con la conexión en utf8mb4 (para que los acentos salgan bien)
 * y después la deja como estaba, para no alterar cómo se leen las otras tablas.
 */
function con_utf8(mysqli $conexion, callable $tarea)
{
    $anterior = $conexion->character_set_name();
    $conexion->set_charset('utf8mb4');
    try {
        return $tarea();
    } finally {
        $conexion->set_charset($anterior);
    }
}

/** Devuelve la lista de productos, o null si la tabla no existe o falla la consulta. */
function listar_productos(mysqli $conexion): ?array
{
    return con_utf8($conexion, function () use ($conexion) {
        $res = $conexion->query("SELECT id_producto, nombre, descripcion, precio, imagen FROM productos ORDER BY id_producto");
        if (!$res) {
            error_log('Cardinal Sur - error al listar productos: ' . $conexion->error);
            return null;
        }
        return $res->fetch_all(MYSQLI_ASSOC);
    });
}

/** 30000 -> "30.000" | 1500.5 -> "1.500,50" */
function formato_precio($precio): string
{
    $n = (float)$precio;
    return number_format($n, floor($n) == $n ? 0 : 2, ',', '.');
}

/** Acepta "5000", "5000,50" y "5.000". Devuelve null si no es un precio válido. */
function leer_precio(string $texto): ?string
{
    $texto = trim($texto);
    if (preg_match('/^\d{1,3}(\.\d{3})+(,\d{1,2})?$/', $texto)) {
        $texto = str_replace('.', '', $texto);
    }
    $texto = str_replace(',', '.', $texto);
    if (!preg_match('/^\d{1,8}(\.\d{1,2})?$/', $texto) || (float)$texto <= 0) {
        return null;
    }
    return $texto;
}

/** Valida y guarda la imagen subida. Devuelve [ruta, null] o [null, mensaje de error]. */
function guardar_imagen_producto(array $archivo): array
{
    if (($archivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($archivo['tmp_name'])) {
        return [null, 'Hubo un error al subir la imagen.'];
    }
    if ($archivo['size'] > 5 * 1024 * 1024) {
        return [null, 'La imagen no puede pesar más de 5MB.'];
    }

    $extensiones = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $tipo = (new finfo(FILEINFO_MIME_TYPE))->file($archivo['tmp_name']);
    if (!isset($extensiones[$tipo]) || @getimagesize($archivo['tmp_name']) === false) {
        return [null, 'Formato no permitido. Solo JPG, PNG o WEBP.'];
    }

    // Nombre al azar: nunca se usa el nombre original del archivo
    $ruta = PRODUCTOS_CARPETA . bin2hex(random_bytes(16)) . '.' . $extensiones[$tipo];
    $carpeta = __DIR__ . '/' . PRODUCTOS_CARPETA;
    if (!is_dir($carpeta)) {
        @mkdir($carpeta, 0755, true);
    }
    if (!@move_uploaded_file($archivo['tmp_name'], __DIR__ . '/' . $ruta)) {
        return [null, 'No se pudo guardar la imagen. Revisá los permisos de la carpeta ' . PRODUCTOS_CARPETA];
    }
    return [$ruta, null];
}

/** Borra la imagen solo si fue subida desde el panel (las originales de assets/ no se tocan). */
function borrar_imagen_producto(string $ruta): void
{
    if (strpos($ruta, PRODUCTOS_CARPETA) === 0) {
        $archivo = __DIR__ . '/' . PRODUCTOS_CARPETA . basename($ruta);
        if (is_file($archivo)) {
            @unlink($archivo);
        }
    }
}

/** Procesa las acciones del panel sobre productos y devuelve el mensaje a mostrar. */
function accion_producto(mysqli $conexion, string $accion): string
{
    return con_utf8($conexion, function () use ($conexion, $accion) {
        $id = (int)($_POST['id_producto'] ?? 0);

        $actual = null;
        if ($accion !== 'producto_agregar') {
            $stmt = $conexion->prepare("SELECT imagen FROM productos WHERE id_producto = ?");
            if (!$stmt) {
                return 'No se pudo acceder a los productos.';
            }
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $actual = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$actual) {
                return 'Ese producto ya no existe.';
            }
        }

        if ($accion === 'producto_eliminar') {
            $stmt = $conexion->prepare("DELETE FROM productos WHERE id_producto = ?");
            $stmt->bind_param('i', $id);
            $ok = $stmt->execute();
            $stmt->close();
            if (!$ok) {
                return 'Error al eliminar el producto.';
            }
            borrar_imagen_producto($actual['imagen']);
            return 'Producto eliminado correctamente.';
        }

        $nombre      = mb_substr(trim((string)($_POST['nombre'] ?? '')), 0, 100);
        $descripcion = mb_substr(trim((string)($_POST['descripcion'] ?? '')), 0, 255);
        $precio      = leer_precio((string)($_POST['precio'] ?? ''));

        if ($nombre === '') {
            return 'El nombre no puede estar vacío.';
        }
        if ($precio === null) {
            return 'El precio tiene que ser un número mayor a 0.';
        }

        // Al agregar la imagen es obligatoria; al editar solo si se elige una nueva
        $nueva = null;
        $hayArchivo = isset($_FILES['imagen']) && $_FILES['imagen']['error'] !== UPLOAD_ERR_NO_FILE;
        if ($accion === 'producto_agregar' || $hayArchivo) {
            [$nueva, $error] = guardar_imagen_producto($_FILES['imagen'] ?? []);
            if ($error !== null) {
                return $error;
            }
        }

        if ($accion === 'producto_agregar') {
            $stmt = $conexion->prepare("INSERT INTO productos (nombre, descripcion, precio, imagen) VALUES (?, ?, ?, ?)");
            if ($stmt) {
                $stmt->bind_param('ssss', $nombre, $descripcion, $precio, $nueva);
            }
            $exito = 'Producto agregado correctamente.';
        } else {
            $imagen = $nueva ?? $actual['imagen'];
            $stmt = $conexion->prepare("UPDATE productos SET nombre = ?, descripcion = ?, precio = ?, imagen = ? WHERE id_producto = ?");
            if ($stmt) {
                $stmt->bind_param('ssssi', $nombre, $descripcion, $precio, $imagen, $id);
            }
            $exito = 'Producto actualizado correctamente.';
        }

        if (!$stmt || !$stmt->execute()) {
            error_log('Cardinal Sur - error al guardar producto: ' . $conexion->error);
            if ($nueva !== null) {
                borrar_imagen_producto($nueva);
            }
            return 'No se pudo guardar el producto. Intentá de nuevo.';
        }
        $stmt->close();

        if ($nueva !== null && $actual) {
            borrar_imagen_producto($actual['imagen']);
        }
        return $exito;
    });
}

/* ===== Fin de las funciones de productos ===== */

// Todas las acciones del panel llegan por POST y llevan token CSRF
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_csrf();
}


$tiposPermitidos = ['image/jpeg', 'image/png', 'image/webp'];
$tamanoMaximo = 5 * 1024 * 1024;


/* PRODUCTOS DE LA TIENDA: agregar, editar y eliminar */
$accion = is_string($_POST['accion'] ?? null) ? $_POST['accion'] : '';
if (in_array($accion, ['producto_agregar', 'producto_editar', 'producto_eliminar'], true)) {
    // Se redirige después de guardar para que al recargar (F5) no se repita la acción
    $_SESSION['msg_producto'] = accion_producto($conexion, $accion);
    header('Location: adminGaleria.php#productos');
    exit;
}
$msgProducto = $_SESSION['msg_producto'] ?? '';
unset($_SESSION['msg_producto']);
$productos = listar_productos($conexion);


/* AGREGAR FOTO */
if (isset($_POST['accion']) && $_POST['accion'] == 'agregar') {

    if (!isset($_FILES['archivo']) || $_FILES['archivo']['error'] != UPLOAD_ERR_OK) {
        $mensaje = 'Hubo un error al subir el archivo.';

    } elseif ($_FILES['archivo']['size'] > $tamanoMaximo) {
        $mensaje = 'La imagen no puede pesar más de 5MB.';

    } else {

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $tipoReal = $finfo->file($_FILES['archivo']['tmp_name']);

        $dim = @getimagesize($_FILES['archivo']['tmp_name']);

        if (!in_array($tipoReal, $tiposPermitidos, true)) {
            $mensaje = 'Formato no permitido. Solo JPG, PNG o WEBP.';

        } elseif ($dim === false || $dim[0] < 1 || $dim[1] < 1 || $dim[0] > 12000 || $dim[1] > 12000) {
            $mensaje = 'El archivo no es una imagen válida o es demasiado grande en dimensiones.';

        } elseif (!is_uploaded_file($_FILES['archivo']['tmp_name'])) {
            $mensaje = 'Hubo un error al subir el archivo.';

        } else {

            $imagen = file_get_contents($_FILES['archivo']['tmp_name']);
            $titulo = mb_substr(trim((string)($_POST['titulo'] ?? '')), 0, 100);

            $stmt = $conexion->prepare("INSERT INTO galeria (imagen, titulo) VALUES (?, ?)");
            $null = null;
            $stmt->bind_param('bs', $null, $titulo);
            $stmt->send_long_data(0, $imagen);

            if ($stmt->execute()) {
                $mensaje = 'Foto agregada correctamente.';
            } else {
                error_log('Cardinal Sur - error al guardar foto: ' . $conexion->error);
                $mensaje = 'No se pudo guardar la foto. Intentá de nuevo.';
            }

            $stmt->close();
        }
    }
}

/* ELIMINAR FOTO */
if (isset($_POST['accion']) && $_POST['accion'] == 'eliminar') {

    $id_foto = (int)($_POST['id_foto'] ?? 0);

    $stmt = $conexion->prepare("DELETE FROM galeria WHERE id_foto = ?");
    $stmt->bind_param('i', $id_foto);

    $mensaje = $stmt->execute() ? 'Foto eliminada correctamente.' : 'Error al eliminar la foto.';
    $stmt->close();
}

/* GUARDAR DATOS DE PAGO (alias, titular y WhatsApp que ven los socios en "Mi cuenta") */
if (isset($_POST['accion']) && $_POST['accion'] == 'datos_pago') {

    $alias    = mb_substr(trim(is_string($_POST['alias'] ?? null) ? $_POST['alias'] : ''), 0, 100);
    $titular  = mb_substr(trim(is_string($_POST['titular'] ?? null) ? $_POST['titular'] : ''), 0, 100);
    $whatsapp = mb_substr(trim(is_string($_POST['whatsapp'] ?? null) ? $_POST['whatsapp'] : ''), 0, 30);

    // Cuota mensual: acepta "5000", "5000,50" y también "5.000" (punto como separador de miles)
    $cuota = trim(is_string($_POST['cuota'] ?? null) ? $_POST['cuota'] : '');
    if (preg_match('/^\d{1,3}(\.\d{3})+(,\d{1,2})?$/', $cuota)) {
        $cuota = str_replace('.', '', $cuota);
    }
    $cuota = str_replace(',', '.', $cuota);

    if ($alias === '' || $titular === '') {
        $mensaje = 'El alias y el titular no pueden estar vacíos.';
    } elseif (!is_numeric($cuota) || (float)$cuota <= 0) {
        $mensaje = 'La cuota mensual tiene que ser un número mayor a 0.';
    } else {
        $datos = [
            'pago_alias'    => $alias,
            'pago_titular'  => $titular,
            'pago_whatsapp' => $whatsapp,
            'cuota_mensual' => number_format((float)$cuota, 2, '.', '')
        ];

        // Si la clave ya existe la actualiza, si no existe la crea
        $stmt = $conexion->prepare("INSERT INTO configuracion (clave, valor) VALUES (?, ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)");
        $ok = true;

        foreach ($datos as $clave => $valor) {
            $stmt->bind_param('ss', $clave, $valor);
            if (!$stmt->execute()) {
                $ok = false;
            }
        }
        $stmt->close();

        $mensaje = $ok ? 'Datos de pago actualizados.' : 'Error al guardar los datos de pago.';
    }
}

/* Cargar los datos de pago actuales para mostrarlos en el formulario */
$pago = ['pago_alias' => '', 'pago_titular' => '', 'pago_whatsapp' => '', 'cuota_mensual' => '5000'];
$resPago = $conexion->query("SELECT clave, valor FROM configuracion");
if ($resPago) {
    while ($f = $resPago->fetch_assoc()) {
        if (isset($pago[$f['clave']])) {
            $pago[$f['clave']] = $f['valor'];
        }
    }
}


/* BUSCADOR DE SOCIOS */
$busqueda = isset($_GET['q']) && is_string($_GET['q']) ? mb_substr(trim($_GET['q']), 0, 100) : '';

$sqlSocios = "SELECT id_socio, nombre, apellido, email, direccion, dni, telefono FROM socios";
$tiposSocios = '';
$paramsSocios = [];

if ($busqueda !== '') {
    // Cada palabra tiene que coincidir con algún campo (así "juan perez" encuentra nombre=Juan y apellido=Perez)
    $condiciones = [];
    foreach (preg_split('/\s+/', $busqueda) as $palabra) {
        $like = '%' . addcslashes($palabra, '%_\\') . '%';
        $condiciones[] = "(nombre LIKE ? OR apellido LIKE ? OR email LIKE ? OR dni LIKE ? OR direccion LIKE ? OR telefono LIKE ?)";
        for ($i = 0; $i < 6; $i++) {
            $tiposSocios .= 's';
            $paramsSocios[] = $like;
        }
    }
    $sqlSocios .= " WHERE " . implode(' AND ', $condiciones);
}

$sqlSocios .= " ORDER BY apellido, nombre";

$resSocios = null;
$totalSocios = 0;
$stmtSocios = $conexion->prepare($sqlSocios);
if ($stmtSocios) {
    if ($tiposSocios !== '') {
        $stmtSocios->bind_param($tiposSocios, ...$paramsSocios);
    }
    $stmtSocios->execute();
    $resSocios = $stmtSocios->get_result();
    $totalSocios = $resSocios ? $resSocios->num_rows : 0;
} else {
    error_log('Cardinal Sur - error en el buscador de socios: ' . $conexion->error);
}


?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="robots" content="noindex">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel de admin</title>
    <link rel="stylesheet" href="styles/adminGaleria.css?v=2">
</head>
<body>

<div class="navbar"> 


  <a class="menu" href="index.php">
    <img src="assets/logoLetras.png" class="iconoCardinal" alt="Cardinal Sur">
  </a>

  <a class="menu" href="gallery.php">
    <img src="assets/image.svg" class="icono" alt=""> <p>GALERÍA</p>
  </a>

  <a class="menu" href="store.php">
  <img src="assets/store.svg" class="icono" alt=""> <p>TIENDA</p>
  </a>

  <a class="menu" href="help.php">
    <img src="assets/help.svg" class="icono" alt=""> <p>ACERCA</p>
  </a>

  <a class="menu" href="adminGaleria.php">
    <img src="assets/admin.svg" class="icono" alt=""> <p>ADMIN</p>
  </a>

  <!-- esto hace q cuando no estas logeado muestre el boton de login pero si lo estas muestre el boton de logout -->
  <?php if(isset($_SESSION['usuario'])): ?>
    <a class="menu" href="logout.php">
      <img src="assets/logout.svg" class="icono" alt=""> <p>CERRAR SESIÓN</p>
    </a>
  <?php else: ?>
    <a class="menu" href="login.php">
      <img src="assets/login.svg" class="icono" alt=""> <p>INGRESA</p>
    </a>
  <?php endif; ?>
<!-- esto hace q cuando no estas logeado muestre el boton de login pero si lo estas muestre el boton de logout -->
</div>

<div class="cartel"><h1>Panel de administración</h1></div>

<div class="indice-admin">
    <a href="#pagos">Datos de pago</a>
    <a href="#socios">Socios</a>
    <a href="#productos">Productos</a>
    <a href="#galeria">Galería</a>
</div>

<?php if ($mensaje): ?>
    <div class="mensaje"><?php echo e($mensaje); ?></div>
<?php endif; ?>

<!-- DATOS DE PAGO: lo que ven los socios en "Mi cuenta" -->
<section class="seccion" id="pagos">
    <h2 class="seccion-titulo">Datos de pago</h2>
    <p class="seccion-desc">Alias, titular, WhatsApp y cuota mensual que ven los socios en &laquo;Mi cuenta&raquo;.</p>

<div class="agregar">

    <form method="post">

        <?php echo csrf_campo(); ?>
        <input type="hidden" name="accion" value="datos_pago">

        <div class="contenedor">
            <h3>Datos de pago de los socios</h3>

            <label>Alias:</label>
            <input type="text" name="alias" maxlength="100" required
                   value="<?php echo e($pago['pago_alias']); ?>">

            <br>

            <label>Nombre del titular:</label>
            <input type="text" name="titular" maxlength="100" required
                   value="<?php echo e($pago['pago_titular']); ?>">

            <br>

            <label>Número de WhatsApp:</label>
            <input type="text" name="whatsapp" maxlength="30"
                   value="<?php echo e($pago['pago_whatsapp']); ?>">

            <br>

            <label>Cuota mensual ($):</label>
            <input type="text" name="cuota" maxlength="12" inputmode="decimal" required
                   value="<?php echo e((string)(float)$pago['cuota_mensual']); ?>">

            <br>

            <button type="submit">Guardar datos de pago</button>
        </div>

    </form>
</div>

</section>

<!-- SOCIOS: buscador y listado -->
<section class="seccion socios-panel" id="socios">
    <h2 class="seccion-titulo">Socios registrados</h2>

    <form class="buscador" method="GET" action="adminGaleria.php#socios">
        <input type="text" name="q" placeholder="Buscar por nombre, apellido, email, DNI, dirección o teléfono"
               value="<?php echo e($busqueda); ?>">
        <button type="submit">Buscar</button>
        <?php if ($busqueda !== ''): ?>
            <a href="adminGaleria.php#socios">Limpiar</a>
        <?php endif; ?>
    </form>

    <p class="contador"><?php echo $totalSocios; ?> socio<?php echo $totalSocios == 1 ? '' : 's'; ?> encontrado<?php echo $totalSocios == 1 ? '' : 's'; ?> &middot; Hacé click en un socio para ver y registrar sus pagos</p>

    <div class="tabla-wrapper">
        <table class="socios">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Nombre</th>
                    <th>Apellido</th>
                    <th>Email</th>
                    <th>Dirección</th>
                    <th>DNI</th>
                    <th>Teléfono</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($totalSocios > 0): ?>
                <?php while ($socio = $resSocios->fetch_assoc()): ?>
                    <tr class="fila" data-href="socioPagos.php?id=<?php echo (int)$socio['id_socio']; ?>">
                        <td><?php echo (int)$socio['id_socio']; ?></td>
                        <td><?php echo e($socio['nombre']); ?></td>
                        <td><?php echo e($socio['apellido']); ?></td>
                        <td><?php echo e($socio['email']); ?></td>
                        <td><?php echo e($socio['direccion']); ?></td>
                        <td><?php echo e($socio['dni']); ?></td>
                        <td><?php echo e($socio['telefono']); ?></td>
                    </tr>
                <?php endwhile; ?>
            <?php else: ?>
                <tr><td colspan="7">No se encontraron socios.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<!-- PRODUCTOS DE LA TIENDA -->
<section class="seccion productos-panel" id="productos">
    <h2 class="seccion-titulo">Productos de la tienda</h2>
    <p class="seccion-desc">Lo que se muestra en la página de la tienda.</p>

    <?php if ($msgProducto): ?>
        <div class="mensaje"><?php echo e($msgProducto); ?></div>
    <?php endif; ?>

    <?php if ($productos === null): ?>
        <div class="mensaje">Falta crear la tabla de productos: importá el archivo productos.sql desde phpMyAdmin.</div>
    <?php else: ?>

    <div class="agregar">
        <form method="post" enctype="multipart/form-data" action="adminGaleria.php#productos">
            <?php echo csrf_campo(); ?>
            <input type="hidden" name="accion" value="producto_agregar">

            <div class="contenedor">
                <h3>Agregar producto</h3>

                <label>Imagen:</label>
                <input type="file" name="imagen" accept="image/jpeg,image/png,image/webp" required>

                <label>Nombre:</label>
                <input type="text" name="nombre" maxlength="100" required>

                <label>Descripción:</label>
                <input type="text" name="descripcion" maxlength="255">

                <label>Precio ($):</label>
                <input type="text" name="precio" maxlength="14" inputmode="decimal" required>

                <button type="submit">Agregar producto</button>
            </div>
        </form>
    </div>

    <h3 class="subtitulo">Productos cargados</h3>

    <div class="inventario">
    <?php foreach ($productos as $producto): ?>
        <div class="carta carta-producto">

            <img src="<?php echo e($producto['imagen']); ?>" alt="<?php echo e($producto['nombre']); ?>">

            <form method="post" enctype="multipart/form-data" action="adminGaleria.php#productos" class="editar-producto">
                <?php echo csrf_campo(); ?>
                <input type="hidden" name="accion" value="producto_editar">
                <input type="hidden" name="id_producto" value="<?php echo (int)$producto['id_producto']; ?>">

                <label>Nombre:</label>
                <input type="text" name="nombre" maxlength="100" required value="<?php echo e($producto['nombre']); ?>">

                <label>Descripción:</label>
                <input type="text" name="descripcion" maxlength="255" value="<?php echo e($producto['descripcion']); ?>">

                <label>Precio ($):</label>
                <input type="text" name="precio" maxlength="14" inputmode="decimal" required value="<?php echo e(formato_precio($producto['precio'])); ?>">

                <label>Cambiar imagen (opcional):</label>
                <input type="file" name="imagen" accept="image/jpeg,image/png,image/webp">

                <button type="submit">Guardar cambios</button>
            </form>

            <form method="post" action="adminGaleria.php#productos" data-confirm="¿Eliminar este producto? No se puede deshacer.">
                <?php echo csrf_campo(); ?>
                <input type="hidden" name="accion" value="producto_eliminar">
                <input type="hidden" name="id_producto" value="<?php echo (int)$producto['id_producto']; ?>">
                <button type="submit">Eliminar producto</button>
            </form>

        </div>
    <?php endforeach; ?>
    </div>

    <?php endif; ?>
</section>

<!-- GALERÍA DE FOTOS -->
<section class="seccion" id="galeria">
    <h2 class="seccion-titulo">Galería de fotos</h2>
    <p class="seccion-desc">Las fotos que se muestran en la galería del sitio.</p>

<div class="agregar">

    <form method="post" enctype="multipart/form-data">

        <?php echo csrf_campo(); ?>
        <input type="hidden" name="accion" value="agregar">

        <div class="contenedor">
            <h3>Agregar foto</h3>
            <input type="file" name="archivo" accept="image/jpeg,image/png,image/webp" required>

            <br>

            <label>Título:</label>
            <input type="text" name="titulo" maxlength="100">

            <br>

            <button type="submit">Agregar</button>
        </div>

    </form>
</div>

<h3 class="subtitulo">Fotos cargadas</h3>

<div class="inventario">

<?php
$resultado = $conexion->query("SELECT id_foto, titulo FROM galeria ORDER BY id_foto DESC");

while ($resultado && ($fila = $resultado->fetch_assoc())) {
?>

    <div class="carta">

        <img src="verFoto.php?id=<?php echo (int)$fila['id_foto']; ?>" alt="<?php echo e($fila['titulo']); ?>">

        <!-- ELIMINAR -->
        <form method="post" data-confirm="¿Eliminar esta foto? No se puede deshacer.">
            <?php echo csrf_campo(); ?>
            <input type="hidden" name="accion" value="eliminar">
            <input type="hidden" name="id_foto" value="<?php echo (int)$fila['id_foto']; ?>">
            <button type="submit">Eliminar foto</button>
        </form>


    </div>

<?php
}
?>

</div>

</section>

<script src="scripts/admin.js"></script>
</body>
</html>
