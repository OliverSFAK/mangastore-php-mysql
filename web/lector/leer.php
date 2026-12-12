<?php
// MangaStore — lector/leer.php?m=&t=: lector de un tomo. Solo para quien compró la obra.
// Dos modos (continuo con scroll / página por página), selector de tomo, ← → en el teclado, contador
// "pág. 12 / 394" y carga diferida de imágenes. El progreso se guarda solo (api/progreso.php) y al abrir se retoma.
// Las imágenes se piden a lector/imagen.php, que vuelve a comprobar el permiso en cada una.
require __DIR__ . '/_lector.php';
require __DIR__ . '/../inc/plantilla.php';

$u = requiere_login();
$m = entero_get('m');
if (!puede_leer($u, $m)) {
    $obra = consultar_una("SELECT titulo FROM manga WHERE id_manga = ? AND activo = 1 AND volumenes > 0", 'i', $m);
    pagina_error(403, 'Esta obra no está en tu biblioteca',
                 'Para leerla primero hay que comprarla' . ($obra ? ': «' . $obra['titulo'] . '».' : '.'),
                 $obra ? "<a class=\"btn btn-principal\" href=\"" . base_url() . "obra.php?id=$m\">Ver la obra</a>" : '');
}

$obra = consultar_una("SELECT titulo FROM manga WHERE id_manga = ?", 'i', $m);
$tomos = consultar("SELECT numero_tomo AS n, total_paginas AS paginas FROM tomo WHERE id_manga = ? ORDER BY numero_tomo", 'i', $m);
if (!$tomos) pagina_error(404, 'Esta obra no tiene tomos', 'Todavía no hay nada que leer aquí.');
$vistaAdmin = es_vista_admin($u, $m);       // administrador revisando: no es compra y no guarda progreso
$progreso = consultar_una("SELECT numero_tomo, numero_pagina FROM progreso_lectura WHERE id_usuario = ? AND id_manga = ?", 'ii', $u['id'], $m);

// Tomo pedido; si no se pide ninguno, el del progreso guardado; si no hay progreso, el primero.
$numeros = array_map('intval', array_column($tomos, 'n'));
$t = isset($_GET['t']) ? entero_get('t') : (int)($progreso['numero_tomo'] ?? $numeros[0]);
if (!in_array($t, $numeros, true)) pagina_error(404, 'Ese tomo no existe', 'La obra no tiene un tomo con ese número.');
$total = (int)$tomos[array_search($t, $numeros, true)]['paginas'];
// Página inicial: donde se quedó (si el progreso es de este tomo) o la 1.
$inicio = ($progreso && (int)$progreso['numero_tomo'] === $t) ? min((int)$progreso['numero_pagina'], $total) : 1;

$b = base_url();
$siguiente = $numeros[array_search($t, $numeros, true) + 1] ?? null;
pagina_inicio($obra['titulo'] . ' · Tomo ' . $t, 'biblioteca', ['css' => ['lector.css'], 'clase' => 'lector', 'sinMain' => true]);
?>
  <div class="lector-barra" id="barraLector">
    <a class="volver" href="<?= $b ?><?= $vistaAdmin ? "admin/tomos.php?id_manga=$m" : "obra.php?id=$m" ?>" title="<?= $vistaAdmin ? 'Volver a los tomos (panel)' : 'Volver a la ficha' ?>">‹ <span><?= e($obra['titulo']) ?></span></a>
    <label class="tomo">Tomo
      <select id="selTomo" aria-label="Elegir tomo">
<?php foreach ($tomos as $x): ?>
        <option value="<?= (int)$x['n'] ?>"<?= (int)$x['n'] === $t ? ' selected' : '' ?>><?= (int)$x['n'] ?> (<?= (int)$x['paginas'] ?> pág.)</option>
<?php endforeach; ?>
      </select>
    </label>
    <div class="modos" role="group" aria-label="Modo de lectura">
      <button id="modoContinuo" aria-pressed="true" title="Todas las páginas hacia abajo">Continuo</button>
      <button id="modoPagina" aria-pressed="false" title="Una página a la vez">Página</button>
    </div>
    <div class="paginador">
      <button id="btnAnterior" aria-label="Página anterior" title="Página anterior (←)">←</button>
      <span class="contador" aria-live="polite">pág. <b id="numPagina"><?= $inicio ?></b> / <?= $total ?></span>
      <button id="btnSiguiente" aria-label="Página siguiente" title="Página siguiente (→)">→</button>
    </div>
    <span class="guardado" id="guardado" aria-live="polite"></span>
    <a class="btn btn-borde btn-chico pdf" href="<?= $b ?>lector/pdf_tomo.php?m=<?= $m ?>&amp;t=<?= $t ?>" download>Descargar PDF</a>
    <div class="lector-avance"><i id="avance"></i></div>
  </div>
<?php if ($vistaAdmin): ?>
  <div class="aviso-admin-lector" role="status">Vista de administrador (no cuenta como compra y no guarda progreso) ·
    <a href="<?= $b ?>admin/tomos.php?id_manga=<?= $m ?>&amp;ver=<?= $t ?>#paginas">Volver a los tomos</a></div>
<?php endif; ?>

  <main class="lector-hojas" id="hojas" tabindex="-1"></main>

  <div class="lector-fin" id="finTomo">
    <b>Fin del tomo <?= $t ?></b>
<?php if ($siguiente): ?>
    <a class="btn btn-principal" href="<?= $b ?>lector/leer.php?m=<?= $m ?>&amp;t=<?= $siguiente ?>">Leer el tomo <?= $siguiente ?></a>
<?php else: ?>
    <span>Terminaste la obra. ¿Ya la calificaste?</span>
    <a class="btn btn-principal" href="<?= $b ?>obra.php?id=<?= $m ?>">Calificar</a>
<?php endif; ?>
    <a class="btn btn-borde" href="<?= $b ?>cuenta/biblioteca.php">Mi biblioteca</a>
  </div>

  <script>window.MS_LECTOR = <?= json_encode(['manga' => $m, 'tomo' => $t, 'total' => $total, 'inicio' => $inicio, 'admin' => $vistaAdmin], JSON_HEX_TAG) ?>;</script>
<?php pagina_fin(['lector.js'], ['sinMain' => true, 'sinPie' => true]);
