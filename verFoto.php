<?php
require_once __DIR__ . '/conexion.php';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
    http_response_code(404);
    exit();
}

$stmt = $conexion->prepare("SELECT imagen FROM galeria WHERE id_foto = ?");
$stmt->bind_param('i', $id);
$stmt->execute();
$fila = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$fila) {
    http_response_code(404);
    exit();
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$tipo = $finfo->buffer($fila['imagen']);

// Solo se sirven imágenes reales. Nunca SVG/HTML (podrían ejecutar scripts).
$permitidos = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
if (!in_array($tipo, $permitidos, true)) {
    http_response_code(415);
    exit();
}

header('Content-Type: ' . $tipo);
header('Content-Length: ' . strlen($fila['imagen']));
header('Content-Security-Policy: default-src \'none\'; sandbox');
header('Content-Disposition: inline; filename="foto-' . $id . '"');
header('Cache-Control: public, max-age=3600');
echo $fila['imagen'];
