<?php
// MangaStore — config/sesion.php: inicio de sesión, roles y token CSRF.
// Lo incluyen todas las páginas y la API. Reglas:
//   - En la sesión solo se guarda el id del usuario; nombre, rol, saldo y si está activo se leen de la base
//     en cada petición (así un bloqueo o un ajuste de saldo se nota de inmediato).
//   - Nunca se confía en un id de usuario que mande el navegador: siempre se usa el de la sesión.
//   - Toda acción que cambia datos va por POST con el token CSRF de la sesión.
require_once __DIR__ . '/conexion.php';

/** Escapa texto antes de imprimirlo en HTML (evita XSS). */
function e($t): string { return htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8'); }

/** Consulta preparada que devuelve todas las filas. */
function consultar(string $sql, string $tipos = '', ...$valores): array {
    global $conexion;
    $s = $conexion->prepare($sql);
    if (!$s) { error_log('MangaStore: ' . $conexion->error); return []; }
    if ($tipos !== '') $s->bind_param($tipos, ...$valores);
    $s->execute();
    $filas = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    return $filas;
}
/** Primera fila de una consulta preparada, o null. */
function consultar_una(string $sql, string $tipos = '', ...$valores): ?array {
    return consultar($sql, $tipos, ...$valores)[0] ?? null;
}

const ROL_ADMIN = 'Administrador';
const MAX_FALLOS_LOGIN = 5;       // intentos fallidos seguidos antes de esperar
const ESPERA_LOGIN = 60;          // segundos de espera

/**
 * Abre la sesión con una cookie que JavaScript no puede leer (httponly) y que no viaja en peticiones
 * de otros sitios (samesite=Lax). $soloLeer = true la cierra enseguida: lo usan el lector y las imágenes
 * para que varias páginas se pidan a la vez sin esperar el candado del archivo de sesión.
 */
function abrir_sesion(bool $soloLeer = false): void {
    static $abierta = false;                      // una sola vez por petición (también si se abrió en modo solo lectura)
    if ($abierta || session_status() === PHP_SESSION_ACTIVE) return;
    $abierta = true;
    session_name('MANGASTORE');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
                               'secure' => !empty($_SERVER['HTTPS'])]);
    ini_set('session.use_strict_mode', '1');      // no acepta ids de sesión inventados por el navegador
    session_start($soloLeer ? ['read_and_close' => true] : []);
}

/** Ruta base de la aplicación en el servidor, p. ej. "/mangastore/" (sirve desde cualquier subcarpeta). */
function base_url(): string {
    static $base = null;
    if ($base !== null) return $base;
    $raiz = str_replace('\\', '/', realpath(__DIR__ . '/..'));
    $script = str_replace('\\', '/', realpath($_SERVER['SCRIPT_FILENAME']));
    $relativa = ltrim(substr($script, strlen($raiz)), '/');                  // cuenta/acceso.php
    return $base = substr($_SERVER['SCRIPT_NAME'], 0, -strlen($relativa));    // /mangastore/
}

/** Ruta de esta petición relativa a la base (para ?volver=), p. ej. "obra.php?id=5". */
function ruta_actual(): string {
    return ltrim(substr($_SERVER['REQUEST_URI'], strlen(base_url())), '/');
}

/**
 * Solo rutas internas en ?volver= (evita que un enlace malicioso mande a otro sitio después de entrar).
 * Acepta "carpeta/pagina.php?x=1"; cualquier otra cosa (http://..., //sitio, ..) se cambia por index.php.
 */
function ruta_interna(?string $ruta): string {
    $ruta = (string)$ruta;
    if (preg_match('~^[a-z0-9_]+(/[a-z0-9_]+)*\.php(\?[\w\-=&%.,+]*)?$~i', $ruta) || preg_match('~^[a-z0-9_]+/(\?[\w\-=&%.,+]*)?$~i', $ruta)) return $ruta;
    return 'index.php';
}

/**
 * Usuario de la sesión: ['id', 'nombre', 'email', 'rol', 'saldo', 'admin'] o null.
 * Si la cuenta ya no existe o fue bloqueada (activo = 0), la sesión se cierra aquí mismo.
 */
function usuario_actual(): ?array {
    global $conexion;
    static $usuario = false;
    if ($usuario !== false) return $usuario;
    abrir_sesion();
    $id = (int)($_SESSION['id_usuario'] ?? 0);
    if ($id <= 0) return $usuario = null;
    $s = $conexion->prepare("SELECT u.id_usuario, u.nombre, u.email, u.saldo_tokens, u.activo, r.nombre_rol
                               FROM usuario u JOIN rol r ON r.id_rol = u.id_rol WHERE u.id_usuario = ?");
    $s->bind_param('i', $id);
    $s->execute();
    $f = $s->get_result()->fetch_assoc();
    $s->close();
    if (!$f || !$f['activo']) {                    // cuenta borrada o bloqueada mientras tenía sesión
        cerrar_sesion();
        return $usuario = null;
    }
    return $usuario = ['id' => (int)$f['id_usuario'], 'nombre' => $f['nombre'], 'email' => $f['email'],
                       'rol' => $f['nombre_rol'], 'saldo' => (int)$f['saldo_tokens'],
                       'admin' => $f['nombre_rol'] === ROL_ADMIN];
}

/** Deja la sesión iniciada para ese usuario. El id de sesión se cambia para que no sirva uno robado antes del login. */
function iniciar_sesion_de(int $idUsuario): void {
    abrir_sesion();
    session_regenerate_id(true);
    $_SESSION['id_usuario'] = $idUsuario;
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    unset($_SESSION['fallos'], $_SESSION['espera_hasta']);
}

function cerrar_sesion(): void {
    if (session_status() !== PHP_SESSION_ACTIVE) return;
    $_SESSION = [];
    $p = session_get_cookie_params();
    setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => $p['path'], 'httponly' => true, 'samesite' => 'Lax']);
    session_destroy();
}

/** Cuántas obras tiene el carrito del usuario (para el contador del encabezado). */
function cuenta_carrito(int $idUsuario): int {
    global $conexion;
    $s = $conexion->prepare("SELECT COUNT(*) AS n FROM carrito WHERE id_usuario = ?");
    $s->bind_param('i', $idUsuario);
    $s->execute();
    $n = (int)$s->get_result()->fetch_assoc()['n'];
    $s->close();
    return $n;
}

// ============================ CSRF ==========================================

function csrf_token(): string {
    abrir_sesion();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}

/** true si la petición trae el token de la sesión (campo "csrf" del formulario o encabezado X-CSRF-Token de fetch). */
function verificar_csrf(): bool {
    $enviado = (string)($_POST['csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    return $enviado !== '' && hash_equals(csrf_token(), $enviado);
}

// ============================ Quién puede entrar ============================

/** Página que necesita sesión: si no hay, manda a iniciar sesión y regresa aquí después. */
function requiere_login(): array {
    $u = usuario_actual();
    if ($u) return $u;
    header('Location: ' . base_url() . 'cuenta/acceso.php?volver=' . urlencode(ruta_actual()));
    exit;
}

/** Página solo para administradores: sin sesión → acceso; con sesión de cliente → 403. */
function requiere_admin(): array {
    $u = requiere_login();
    if ($u['admin']) return $u;
    require_once __DIR__ . '/../inc/plantilla.php';
    pagina_error(403, 'Solo para administradores',
                 'Tu cuenta (' . $u['email'] . ') es de cliente. El panel del administrador solo lo abre una cuenta con el rol Administrador.');
}
