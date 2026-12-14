<?php
/**
 * Funciones de los productos de la tienda (usadas por store.php y adminGaleria.php).
 */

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
    $carpeta = __DIR__ . '/../' . PRODUCTOS_CARPETA;
    if (!is_dir($carpeta)) {
        @mkdir($carpeta, 0755, true);
    }
    if (!@move_uploaded_file($archivo['tmp_name'], __DIR__ . '/../' . $ruta)) {
        return [null, 'No se pudo guardar la imagen. Revisá los permisos de la carpeta ' . PRODUCTOS_CARPETA];
    }
    return [$ruta, null];
}

/** Borra la imagen solo si fue subida desde el panel (las originales de assets/ no se tocan). */
function borrar_imagen_producto(string $ruta): void
{
    if (strpos($ruta, PRODUCTOS_CARPETA) === 0) {
        $archivo = __DIR__ . '/../' . PRODUCTOS_CARPETA . basename($ruta);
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
