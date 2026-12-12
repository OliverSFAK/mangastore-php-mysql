<?php
// MangaStore — cuenta/salir.php: cierra la sesión. Solo por POST con el token CSRF
// (así un enlace o una imagen de otro sitio no puede cerrarle la sesión a nadie).
require __DIR__ . '/../config/sesion.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verificar_csrf()) cerrar_sesion();
header('Location: ' . base_url() . 'index.php');
