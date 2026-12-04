<?php
// Uso (solo por consola, en tu computadora):
//   php tools/generar_hash.php "MiClaveNueva"
// Imprime un hash bcrypt para pegar en la columna `contrasenia` (usuarios) o `password` (socios).
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
if ($argc < 2) {
    fwrite(STDERR, "Uso: php tools/generar_hash.php \"clave\"\n");
    exit(1);
}
echo password_hash($argv[1], PASSWORD_DEFAULT), PHP_EOL;
