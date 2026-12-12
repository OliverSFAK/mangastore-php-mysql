<?php
// MangaStore — inc/plantilla.php: encabezado y pie comunes de la tienda y de las páginas del usuario.
// El encabezado se pinta en el servidor con los datos de la sesión (saldo, carrito, menú del usuario) y
// deja en window.MS_SESION lo que necesita JavaScript (assets/js/sesion.js) para actualizarlo sin recargar.
require_once __DIR__ . '/../config/sesion.php';

/**
 * Abre la página. $activa: 'tienda' | 'biblioteca' | 'favoritos' | '' (resalta el menú).
 * $op: 'css' => hojas extra, 'clase' => clase del <body>, 'sinMain' => true si la página arma su propio <main>.
 */
function pagina_inicio(string $titulo, string $activa = '', array $op = []): void {
    $b = base_url();
    $u = usuario_actual();
    $carrito = $u ? cuenta_carrito($u['id']) : 0;
    $GLOBALS['__pagina'] = ['u' => $u, 'carrito' => $carrito];
    header('Content-Type: text/html; charset=utf-8');
    echo "<!DOCTYPE html>\n<html lang=\"es\">\n<head>\n  <meta charset=\"UTF-8\">\n"
       . "  <meta name=\"viewport\" content=\"width=device-width, initial-scale=1.0\">\n"
       . "  <title>" . e($titulo) . " — MangaStore</title>\n"
       . "  <link rel=\"stylesheet\" href=\"{$b}assets/css/mangastore.css\">\n"
       . "  <link rel=\"stylesheet\" href=\"{$b}assets/css/cuenta.css\">\n";
    foreach ($op['css'] ?? [] as $css) echo "  <link rel=\"stylesheet\" href=\"{$b}assets/css/$css\">\n";
    echo "</head>\n<body" . (!empty($op['clase']) ? " class=\"{$op['clase']}\"" : '') . ">\n";

    $nav = ['tienda' => ['Tienda', 'index.php'], 'biblioteca' => ['Biblioteca', 'cuenta/biblioteca.php'],
            'favoritos' => ['Favoritos', 'cuenta/favoritos.php']];
    echo "  <header class=\"barra\">\n    <div class=\"contenedor\">\n"
       . "      <a class=\"logo\" href=\"{$b}index.php\"><img src=\"{$b}assets/mascota/chibi.svg\" alt=\"\"><span>MANGA<b>STORE</b></span></a>\n"
       . "      <nav class=\"nav\" aria-label=\"Principal\">\n";
    foreach ($nav as $clave => [$texto, $url]) {
        echo "        <a" . ($clave === $activa ? ' class="activo" aria-current="page"' : '') . " href=\"$b$url\">$texto</a>\n";
    }
    echo "      </nav>\n      <div class=\"derecha\">\n"
       . "        <a class=\"saldo" . ($u ? '' : ' oculto') . "\" id=\"saldo\" href=\"{$b}cuenta/tokens.php\" title=\"Tu saldo. Pulsa para comprar tokens\">"
       . "<i class=\"tk\"></i><span id=\"saldoNum\">" . ($u['saldo'] ?? 0) . "</span></a>\n"
       . "        <a class=\"icono-btn\" id=\"btnCarrito\" href=\"{$b}cuenta/carrito.php\" aria-label=\"Carrito de compras\" title=\"Carrito\">\n"
       . "          <svg width=\"18\" height=\"18\" viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\"><circle cx=\"9\" cy=\"20\" r=\"1.5\"/><circle cx=\"18\" cy=\"20\" r=\"1.5\"/><path d=\"M2 3h3l2.6 12.4a1 1 0 0 0 1 .8h9.7a1 1 0 0 0 1-.8L21 7H6.2\"/></svg>\n"
       . "          <span class=\"cuenta" . ($carrito ? '' : ' oculto') . "\" id=\"carritoCuenta\">$carrito</span>\n        </a>\n";
    if ($u) {
        $inicial = mb_strtoupper(mb_substr($u['nombre'], 0, 1));
        echo "        <div class=\"menu\">\n"
           . "          <button class=\"btn btn-borde btn-usuario\" id=\"btnUsuario\" aria-expanded=\"false\" aria-controls=\"panelUsuario\">"
           . "<span class=\"avatar\">" . e($inicial) . "</span><span class=\"nombre-usuario\">" . e($u['nombre']) . "</span> ▾</button>\n"
           . "          <div class=\"panel-usuario oculto\" id=\"panelUsuario\">\n"
           . "            <div class=\"quien\"><b>" . e($u['nombre']) . "</b><small>" . e($u['email']) . " · " . e($u['rol']) . "</small></div>\n"
           . "            <a href=\"{$b}cuenta/index.php\">Mi cuenta</a>\n"
           . "            <a href=\"{$b}cuenta/biblioteca.php\">Mi biblioteca</a>\n"
           . "            <a href=\"{$b}cuenta/tokens.php\">Comprar tokens</a>\n"
           . ($u['admin'] ? "            <a class=\"admin\" href=\"{$b}admin/index.php\">Panel del administrador</a>\n" : '')
           . "            <form method=\"POST\" action=\"{$b}cuenta/salir.php\"><input type=\"hidden\" name=\"csrf\" value=\"" . e(csrf_token()) . "\"><button type=\"submit\">Salir</button></form>\n"
           . "          </div>\n        </div>\n";
    } else {
        $volver = ruta_actual();
        $volver = str_starts_with($volver, 'cuenta/acceso.php') ? '' : '?volver=' . urlencode($volver);
        echo "        <a class=\"btn btn-principal\" id=\"btnAcceder\" href=\"{$b}cuenta/acceso.php$volver\">Acceder</a>\n";
    }
    echo "      </div>\n    </div>\n  </header>\n";
    if (empty($op['sinMain'])) echo "\n  <main class=\"contenedor\">\n";
}

/** Cierra la página. $scripts: archivos de assets/js/ que se cargan después de datos.js y sesion.js. */
function pagina_fin(array $scripts = [], array $op = []): void {
    $b = base_url();
    $p = $GLOBALS['__pagina'];
    $u = $p['u'];
    if (empty($op['sinPie'])) {
        echo "\n    <footer class=\"pie-pagina\">\n"
           . "      <span>MangaStore · Proyecto de Laboratorio de Bases de Datos · FIE, UMSNH</span>\n"
           . "      <span>Oliver Antonio Pineda Robles · 2337469E</span>\n    </footer>\n";
    }
    if (empty($op['sinMain'])) echo "  </main>\n";
    // Lo que JavaScript necesita saber de la sesión. El id de usuario NO se usa para decidir nada en el servidor.
    $sesion = ['base' => $b, 'csrf' => csrf_token(), 'carrito' => $p['carrito'],
               'usuario' => $u ? ['id' => $u['id'], 'nombre' => $u['nombre'], 'rol' => $u['rol'], 'saldo' => $u['saldo']] : null];
    echo "\n  <div class=\"avisos-flotantes\" id=\"avisos\" aria-live=\"polite\"></div>\n"
       . "  <script>window.MS_SESION = " . json_encode($sesion, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . ";</script>\n"
       . "  <script src=\"{$b}assets/js/datos.js\"></script>\n  <script src=\"{$b}assets/js/sesion.js\"></script>\n";
    foreach ($scripts as $s) echo "  <script src=\"{$b}assets/js/$s\"></script>\n";
    echo "</body>\n</html>\n";
}

/** Página de error con el diseño de la tienda (403 sin permiso, 404 no existe). Termina la petición. */
function pagina_error(int $codigo, string $titulo, string $texto, string $extraHtml = ''): never {
    http_response_code($codigo);
    $b = base_url();
    pagina_inicio($titulo);
    echo "    <section class=\"vacio error-pagina\">\n      <img src=\"{$b}assets/mascota/chibi_nada.svg\" alt=\"\">\n"
       . "      <span class=\"codigo\">Error $codigo</span>\n      <b>" . e($titulo) . "</b>\n      <p>" . e($texto) . "</p>\n"
       . "      <div class=\"acciones centro\">$extraHtml<a class=\"btn btn-borde\" href=\"{$b}index.php\">Ir a la tienda</a></div>\n    </section>\n";
    pagina_fin();
    exit;
}

// ============================ Piezas que se repiten =========================

/** Portada con el recuadro "Sin portada" si no hay imagen o no carga. Acepta rutas locales (assets/...) o URL http(s). */
function portada_html(?string $portada, string $alt = ''): string {
    $b = base_url();
    $p = (string)$portada;
    $src = preg_match('~^https?://~i', $p) ? $p : (str_starts_with($p, 'assets/') ? $b . $p : '');
    if ($src === '') return "<div class=\"sin-portada\"><img src=\"{$b}assets/mascota/chibi_nada.svg\" alt=\"\"><span>Sin portada</span></div>";
    return "<img src=\"" . e($src) . "\" alt=\"" . e($alt) . "\" loading=\"lazy\" onerror=\"MS.portadaRota(this)\">";
}

/** "Apellido, Nombre" → "Nombre Apellido" (como lo muestra la tienda). */
function nombre_autor(string $nombre): string {
    $partes = array_map('trim', explode(',', $nombre, 2));
    return count($partes) === 2 ? $partes[1] . ' ' . $partes[0] : $nombre;
}

function clase_tipo(?string $tipo): string {
    return 'tipo-' . str_replace(' ', '-', mb_strtolower((string)($tipo ?: 'manga')));
}

/** Fecha de MySQL como "13 nov 2026, 17:54". */
function fecha_corta(?string $fecha, bool $conHora = true): string {
    if (!$fecha) return '—';
    $t = strtotime($fecha);
    $meses = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    return (int)date('j', $t) . ' ' . $meses[(int)date('n', $t) - 1] . ' ' . date('Y', $t) . ($conHora ? ', ' . date('H:i', $t) : '');
}

/** Ícono de token (rombo) con una cantidad. */
function tokens_html(int $n): string { return "<span class=\"precio\">$n<i class=\"tk\"></i></span>"; }
