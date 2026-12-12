<?php
// MangaStore — conexión a la base de datos (mysqli, como en las prácticas 7 y 8).
// Las credenciales viven en config/credenciales.php, que NO se entrega ni se sube a ningún lado.
// Copia credenciales.ejemplo.php a credenciales.php y pon la clave del usuario mangastore_app.
$cred = __DIR__ . '/credenciales.php';
if (!is_file($cred)) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'Falta config/credenciales.php']);
    exit;
}
require $cred;   // define $DB_HOST, $DB_USUARIO, $DB_CLAVE, $DB_NOMBRE y $RUTA_ALMACEN
date_default_timezone_set('America/Mexico_City');   // XAMPP trae Europe/Berlin en php.ini; las fechas de PHP (papelera) van en hora local

mysqli_report(MYSQLI_REPORT_OFF);
$conexion = new mysqli($DB_HOST, $DB_USUARIO, $DB_CLAVE, $DB_NOMBRE);
if ($conexion->connect_error) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'Error de conexión a la base de datos']);
    exit;
}
$conexion->set_charset('utf8mb4');

// Responde JSON y termina.
function responder($datos, int $codigo = 200): void {
    http_response_code($codigo);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}
// "1,7,x,12" -> [1, 7, 12]  (solo enteros positivos; evita inyección SQL en las listas IN)
function lista_enteros(string $texto): array {
    return array_values(array_unique(array_filter(array_map('intval', explode(',', $texto)), fn($n) => $n > 0)));
}
