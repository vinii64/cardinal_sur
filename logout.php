<?php
require_once __DIR__ . '/inc/seguridad.php';
iniciar_sesion();
destruir_sesion();
header('Location: index.php');
exit();
