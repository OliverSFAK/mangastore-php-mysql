<?php
// MangaStore — admin/tomos.php?id_manga=: tomos de una obra (reemplaza a alta_tomo.php).
//   - Subir un tomo como ZIP o CBZ: PHP lo abre con ZipArchive, toma solo las imágenes, las ordena con
//     orden natural y las guarda en almacen_mangas/<id>/tomo_NN/page_001.jpg …; luego INSERT de tomo y
//     pagina en una transacción. Si algo falla: ROLLBACK y la carpeta creada se manda a la papelera.
//   - Registrar una carpeta que ya está en el almacén (lo que hacía alta_tomo.php).
//   - Eliminar el último tomo (el trigger trg_tomo_despues_borrar recalcula el precio).
require __DIR__ . '/_comun.php';

const IMAGENES = ['jpg', 'jpeg', 'png', 'webp'];
$idManga = (int)($_GET['id_manga'] ?? 0);
$irA = '';          // tras subir un tomo se abre su cuadrícula de páginas

function datos_obra(mysqli $c, int $id): ?array {
    return fila($c, "SELECT id_manga, titulo, volumenes, precio_base_tokens, nivel, total_paginas, portada, activo
                       FROM v_catalogo WHERE id_manga = ?", 'i', $id);
}
/** Tabla "antes / después" para mostrar lo que recalculó el trigger. */
function antes_despues(array $a, array $b): string {
    return "<div class='comparar'><span class='cab'></span><span class='cab'>Antes</span><span class='cab'>Después</span>"
         . "<span>Tomos</span><b>{$a['volumenes']}</b><b>{$b['volumenes']}</b>"
         . "<span>Páginas</span><b>{$a['total_paginas']}</b><b>{$b['total_paginas']}</b>"
         . "<span>Precio (tokens)</span><b>{$a['precio_base_tokens']}</b><b>{$b['precio_base_tokens']}</b>"
         . "<span>Nivel</span><b>" . e($a['nivel'] ?? '—') . "</b><b>" . e($b['nivel'] ?? '—') . "</b></div>"
         . "<div class='ayuda'>El precio lo recalculó el trigger de <code>tomo</code> con <code>sp_recalcular_precio</code>.</div>";
}
/** INSERT del tomo y de sus páginas (los nombres ya están ordenados). Lanza excepción si algo falla. */
function insertar_tomo(mysqli $c, int $id, int $num, string $ruta, array $archivos): void {
    ejecutar($c, "INSERT INTO tomo (id_manga, numero_tomo, ruta_carpeta, total_paginas) VALUES (?, ?, ?, ?)",
             'iisi', $id, $num, $ruta, count($archivos));
    $sp = $c->prepare("INSERT INTO pagina (id_manga, numero_tomo, numero_pagina, archivo) VALUES (?, ?, ?, ?)");
    foreach ($archivos as $i => $archivo) {
        $n = $i + 1;
        $sp->bind_param('iiis', $id, $num, $n, $archivo);
        if (!$sp->execute()) throw new RuntimeException($sp->error);
    }
}

$obra = $idManga > 0 ? datos_obra($conexion, $idManga) : null;
if ($idManga > 0 && !$obra) { aviso("No existe la obra con id $idManga.", false); volver('tomos.php'); }

if ($obra && es_post_valido()) {
    $accion = $_POST['accion'] ?? '';
    $antes = $obra;
    $num = (int)fila($conexion, "SELECT COALESCE(MAX(numero_tomo), 0) + 1 AS n FROM tomo WHERE id_manga = ?", 'i', $idManga)['n'];
    $ruta = sprintf('%d/tomo_%02d', $idManga, $num);

    if ($accion === 'zip') {
        // ---------------- Subir ZIP o CBZ ----------------
        $f = $_FILES['archivo'] ?? null;
        $creada = false;
        try {
            if (!es_obra_nueva($idManga)) throw new RuntimeException('Esta es una de las 148 obras originales: sus carpetas del almacén no se tocan, así que a ellas no se les suben tomos. Sube el tomo a una obra dada de alta desde el panel (por ejemplo OBRA PRUEBA).');
            if (!class_exists('ZipArchive')) throw new RuntimeException('La extensión zip de PHP no está activa (php.ini: extension=zip).');
            if (!$f || $f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException(error_subida($f['error'] ?? UPLOAD_ERR_NO_FILE));
            if (!preg_match('~\.(zip|cbz)$~i', $f['name'])) throw new RuntimeException('«' . $f['name'] . '» no es un ZIP: el archivo debe terminar en .zip o .cbz (en Windows: clic derecho a la carpeta → Enviar a → Carpeta comprimida).');
            $zip = new ZipArchive();
            if ($zip->open($f['tmp_name']) !== true) throw new RuntimeException('«' . $f['name'] . '» se llama .zip pero por dentro no es un ZIP válido (¿está dañado o es otro tipo de archivo renombrado?).');
            // Solo imágenes; se ignoran carpetas, archivos ocultos y la basura de macOS (__MACOSX).
            // Se guarda el índice de cada entrada: los ZIP del Explorador de Windows guardan los nombres con acentos en la
            // codificación de DOS (CP850), así que se extrae por índice y el nombre solo se usa para ordenar y para los mensajes.
            $entradas = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $nombre = $zip->getNameIndex($i);
                if (str_ends_with($nombre, '/') || str_contains($nombre, '__MACOSX/') || str_starts_with(basename($nombre), '.')) continue;
                if (in_array(strtolower(pathinfo($nombre, PATHINFO_EXTENSION)), IMAGENES, true)) {
                    $entradas[$i] = mb_check_encoding($nombre, 'UTF-8') ? $nombre : mb_convert_encoding($nombre, 'UTF-8', 'CP850');
                }
            }
            if (!$entradas) throw new RuntimeException('El ZIP no trae imágenes (jpg, jpeg, png o webp); trae ' . $zip->numFiles . ' archivos de otro tipo.');
            uasort($entradas, 'strnatcasecmp');                   // orden natural: «página 2» antes que «página 10»
            $carpeta = ruta_almacen($ruta);
            if (file_exists($carpeta)) throw new RuntimeException("Ya existe la carpeta $ruta en el almacén (quedó de un intento anterior). Muévela a la papelera o usa «Registrar carpeta».");
            if (!is_dir(ruta_almacen()) || !is_writable(ruta_almacen())) throw new RuntimeException('La carpeta del almacén (' . ruta_almacen() . ') no existe o no tiene permiso de escritura: revisa $RUTA_ALMACEN en config/credenciales.php.');
            if (!@mkdir($carpeta, 0777, true)) throw new RuntimeException("No se pudo crear la carpeta almacen_mangas/$ruta (sin permiso de escritura o disco lleno).");
            $creada = true;
            $archivos = [];
            $k = 0;
            foreach ($entradas as $indice => $nombre) {
                $ext = strtolower(pathinfo($nombre, PATHINFO_EXTENSION));
                $destino = sprintf('page_%03d.%s', ++$k, $ext === 'jpeg' ? 'jpg' : $ext);
                $in = $zip->getStreamIndex($indice);
                $out = fopen("$carpeta/$destino", 'wb');
                if (!$in || !$out || stream_copy_to_stream($in, $out) === false) throw new RuntimeException("No se pudo extraer $nombre.");
                fclose($in); fclose($out);
                if (!@getimagesize("$carpeta/$destino")) throw new RuntimeException("«$nombre» no es una imagen válida.");
                $archivos[] = $destino;
            }
            $zip->close();
            $conexion->begin_transaction();
            insertar_tomo($conexion, $idManga, $num, $ruta, $archivos);
            $nuevo = datos_obra($conexion, $idManga);
            bitacora('tomo_subir', 'tomo', "$idManga/$num", "Subió el tomo $num de «{$obra['titulo']}» desde " . basename($f['name']) . ' (' . count($archivos)
                   . " páginas); precio {$antes['precio_base_tokens']}→{$nuevo['precio_base_tokens']} tokens");
            $conexion->commit();
            $irA = "&ver=$num#paginas";
            aviso("Tomo $num registrado: " . count($archivos) . " páginas; precio {$antes['precio_base_tokens']} → {$nuevo['precio_base_tokens']} tokens. "
                . "Abajo están sus páginas para revisar que se subió bien.", true,
                  antes_despues($antes, $nuevo) . "<p><a class='btn btn-principal btn-chico' href='../lector/leer.php?m=$idManga&amp;t=$num' target='_blank'>Abrir en el lector</a></p>");
        } catch (Throwable $ex) {
            try { $conexion->rollback(); } catch (Throwable) {}
            // En Windows no se puede mover una carpeta con archivos abiertos: se cierran primero.
            foreach ([$in ?? null, $out ?? null] as $h) if (is_resource($h)) fclose($h);
            try { if (isset($zip)) $zip->close(); } catch (Throwable) {}
            $msg = 'No se subió el tomo: ' . $ex->getMessage() . ($conexion->errno || isset($archivos) ? ' (ROLLBACK: no quedó nada a medias).' : '');
            if ($creada) {
                try { $msg .= ' La carpeta creada se movió a ' . a_papelera($ruta, sprintf('%d_tomo_%02d_fallido_%s', $idManga, $num, date('Ymd_His'))) . '.'; }
                catch (Throwable $e2) { $msg .= ' ' . $e2->getMessage(); }
            }
            aviso($msg, false);
        }
    } elseif ($accion === 'carpeta') {
        // ---------------- Registrar una carpeta que ya está en el almacén ----------------
        $carpeta = ruta_almacen($ruta);
        $imagenes = is_dir($carpeta) ? array_values(array_filter(scandir($carpeta),
                        fn($a) => in_array(strtolower(pathinfo($a, PATHINFO_EXTENSION)), IMAGENES, true))) : [];
        natcasesort($imagenes);
        $imagenes = array_values($imagenes);
        if (!$imagenes) {
            aviso("No hay imágenes en almacen_mangas/$ruta. Copia ahí la carpeta del tomo $num o sube un ZIP.", false);
        } else {
            $conexion->begin_transaction();
            try {
                insertar_tomo($conexion, $idManga, $num, $ruta, $imagenes);
                $nuevo = datos_obra($conexion, $idManga);
                bitacora('tomo_subir', 'tomo', "$idManga/$num", "Registró el tomo $num de «{$obra['titulo']}» desde la carpeta $ruta (" . count($imagenes)
                       . " páginas); precio {$antes['precio_base_tokens']}→{$nuevo['precio_base_tokens']} tokens");
                $conexion->commit();
                $irA = "&ver=$num#paginas";
                aviso("Tomo $num registrado: " . count($imagenes) . " páginas; precio {$antes['precio_base_tokens']} → {$nuevo['precio_base_tokens']} tokens (carpeta $ruta).", true,
                      antes_despues($antes, $nuevo) . "<p><a class='btn btn-principal btn-chico' href='../lector/leer.php?m=$idManga&amp;t=$num' target='_blank'>Abrir en el lector</a></p>");
            } catch (Throwable $ex) {
                $conexion->rollback();
                aviso('No se registró nada (ROLLBACK): ' . $ex->getMessage(), false);
            }
        }
    } elseif ($accion === 'eliminar_ultimo') {
        // ---------------- Eliminar el último tomo ----------------
        $ultimo = (int)fila($conexion, "SELECT COALESCE(MAX(numero_tomo), 0) AS n FROM tomo WHERE id_manga = ?", 'i', $idManga)['n'];
        $uso = fila($conexion, "SELECT (SELECT COUNT(*) FROM biblioteca_usuario WHERE id_manga = ?) AS bibliotecas,
                                       (SELECT COUNT(*) FROM progreso_lectura WHERE id_manga = ? AND numero_tomo = ?) AS lectores",
                    'iii', $idManga, $idManga, $ultimo);
        // Regla: no se deja a un comprador sin nada que leer ni a alguien a media lectura de ese tomo.
        //   - si es el ÚNICO tomo y la obra está en alguna biblioteca → no (la obra quedaría vacía para quien la compró);
        //   - si alguien va leyendo ese tomo (progreso_lectura) → no;
        //   - en otro caso sí (p. ej. un tomo de prueba recién subido a una obra ya vendida).
        if ($ultimo === 0) {
            aviso('La obra no tiene tomos.', false);
        } elseif ($uso['lectores'] > 0) {
            aviso("No se puede eliminar el tomo $ultimo: {$uso['lectores']} " . ($uso['lectores'] == 1 ? 'lector va' : 'lectores van')
                . " en ese tomo y lo perderían a media lectura. Si ya no se debe vender, desactiva la obra.", false);
        } elseif ($ultimo === 1 && $uso['bibliotecas'] > 0) {
            aviso("No se puede eliminar el tomo 1: es el único y la obra está en {$uso['bibliotecas']} bibliotecas; quienes la compraron "
                . 'se quedarían sin nada que leer. Si ya no se debe vender, desactiva la obra.', false);
        } else {
            $conexion->begin_transaction();
            try {
                $pags = ejecutar($conexion, "DELETE FROM pagina WHERE id_manga = ? AND numero_tomo = ?", 'ii', $idManga, $ultimo)->affected_rows;
                ejecutar($conexion, "DELETE FROM tomo WHERE id_manga = ? AND numero_tomo = ?", 'ii', $idManga, $ultimo);
                $nuevo = datos_obra($conexion, $idManga);
                bitacora('tomo_borrar', 'tomo', "$idManga/$ultimo", "Eliminó el tomo $ultimo de «{$obra['titulo']}» ($pags páginas); precio "
                       . "{$antes['precio_base_tokens']}→{$nuevo['precio_base_tokens']} tokens");
                $conexion->commit();
                $msg = "Se eliminó el tomo $ultimo ($pags páginas).";
                if (es_obra_nueva($idManga)) {
                    $rel = sprintf('%d/tomo_%02d', $idManga, $ultimo);
                    try {
                        $dest = a_papelera($rel, sprintf('%d_tomo_%02d_%s', $idManga, $ultimo, date('Ymd_His')));
                        $msg .= $dest ? " Su carpeta se movió a almacen_mangas/$dest." : ' No tenía carpeta en el almacén.';
                    } catch (Throwable $ex) { $msg .= ' Ojo: ' . $ex->getMessage(); }
                } else {
                    $msg .= ' Es una obra original: su carpeta del almacén no se tocó.';
                }
                aviso($msg, true, antes_despues($antes, datos_obra($conexion, $idManga)));
            } catch (Throwable $ex) {
                $conexion->rollback();
                aviso('No se eliminó nada (ROLLBACK): ' . $ex->getMessage(), false);
            }
        }
    }
    volver("tomos.php?id_manga=$idManga$irA");
}

encabezado('Tomos', 'tomos', [
    'INSERT en <code>tomo</code> y <code>pagina</code> dentro de una transacción; si falla, ROLLBACK',
    'Trigger <code>trg_tomo_despues_insertar</code> / <code>trg_tomo_despues_borrar</code> → <code>sp_recalcular_precio</code> (recalcula <code>manga.volumenes</code> y el precio con <code>nivel_precio</code>)',
    'Subir ZIP/CBZ: <code>ZipArchive</code> de PHP, solo imágenes, orden natural, se guardan como <code>almacen_mangas/&lt;id&gt;/tomo_NN/page_001.jpg</code>',
    'Eliminar el último tomo: DELETE de <code>pagina</code> y <code>tomo</code>; bloqueado si alguien tiene <code>progreso_lectura</code> en ese tomo, o si es el único tomo y la obra está en <code>biblioteca_usuario</code>',
    'Vista <code>v_catalogo</code> para el precio, el nivel y las páginas actuales',
    'Páginas de un tomo: <code>pagina</code> ⨝ <code>tomo</code>; cada miniatura la entrega <code>lector/imagen.php?mini=1</code> (el administrador ve cualquier obra sin comprarla)',
]);

// ---------------- Elegir la obra ----------------
$lista = $conexion->query("SELECT id_manga, titulo, volumenes FROM manga ORDER BY (volumenes = 0) DESC, titulo");
echo "<form method='GET' class='panel filtros'><label class='campo-f' style='flex:1'><span>Obra</span><select name='id_manga' onchange='this.form.submit()'>
  <option value=''>— Elige una obra —</option>";
while ($o = $lista->fetch_assoc()) {
    echo "<option value='{$o['id_manga']}'" . ($o['id_manga'] == $idManga ? ' selected' : '') . ">" . e($o['titulo'])
       . " · id {$o['id_manga']} · {$o['volumenes']} tomos</option>";
}
echo "</select></label><button class='btn btn-principal'>Ver tomos</button></form>";

if (!$obra) {
    echo "<p class='sub'>Las obras sin tomos aparecen primero en la lista: no se ven en la tienda hasta que tengan al menos uno.</p>";
    pie(); exit;
}

// ---------------- Datos de la obra y sus tomos ----------------
$nueva = es_obra_nueva($idManga);
echo "<div class='panel' style='display:flex;gap:20px;align-items:flex-start'>" . html_portada($obra['portada'], 'portada-grande') . "
<div><h2 style='margin-top:0'>" . e($obra['titulo']) . " <small class='ayuda'>id $idManga</small></h2>
<div class='numeros' style='grid-template-columns:repeat(4,minmax(120px,1fr))'>
  <div class='numero'><b>{$obra['volumenes']}</b><span>tomos</span></div>
  <div class='numero'><b>{$obra['total_paginas']}</b><span>páginas</span></div>
  <div class='numero acento'><b>{$obra['precio_base_tokens']}</b><span>tokens (precio)</span></div>
  <div class='numero'><b>" . e($obra['nivel'] ?? '—') . "</b><span>nivel</span></div></div>
<p class='sub'>" . ($obra['activo'] ? '' : "<span class='pastilla roja'>Desactivada</span> ")
   . ($obra['volumenes'] ? '' : "<span class='pastilla roja'>Sin tomos: no aparece en la tienda</span> ")
   . "<a href='editar_manga.php?id=$idManga'>Editar la obra</a> · "
   . ($nueva ? 'Obra nueva: su carpeta es <code>almacen_mangas/' . $idManga . '</code>.' : 'Obra original: su carpeta del almacén no se toca.') . "</p></div></div>";

$tomos = filas($conexion, "SELECT numero_tomo, ruta_carpeta, total_paginas FROM tomo WHERE id_manga = ? ORDER BY numero_tomo", 'i', $idManga);
$ver = (int)($_GET['ver'] ?? 0);
$numerosTomos = array_map('intval', array_column($tomos, 'numero_tomo'));
if (!in_array($ver, $numerosTomos, true)) $ver = $numerosTomos ? end($numerosTomos) : 0;      // por omisión, el último tomo
echo "<h2>Tomos registrados</h2><div class='tabla-caja'><table class='tabla tabla-interactiva'><thead><tr><th>Tomo</th><th>Páginas</th><th>Carpeta en el almacén</th><th>¿Existe?</th><th data-sin-orden>Ver</th><th>Acción</th></tr></thead><tbody>";
foreach ($tomos as $i => $t) {
    $esUltimo = $i === count($tomos) - 1;
    echo "<tr><td class='num'>{$t['numero_tomo']}</td><td class='num'>{$t['total_paginas']}</td><td><code>" . e($t['ruta_carpeta']) . "</code></td>
      <td>" . (is_dir(ruta_almacen($t['ruta_carpeta'])) ? "<span class='pastilla verde'>Sí</span>" : "<span class='pastilla roja'>No</span>") . "</td>
      <td class='nowrap'><a class='btn btn-borde btn-chico" . ((int)$t['numero_tomo'] === $ver ? ' activo' : '') . "' href='?id_manga=$idManga&amp;ver={$t['numero_tomo']}#paginas'>Ver páginas</a>
        <a class='btn btn-borde btn-chico' href='../lector/leer.php?m=$idManga&amp;t={$t['numero_tomo']}' target='_blank'>Abrir en el lector</a></td><td>";
    if ($esUltimo) {
        echo "<form method='POST' data-confirmar='¿Eliminar el tomo {$t['numero_tomo']} ({$t['total_paginas']} páginas)? El precio se recalcula.'>" . campo_csrf()
           . "<input type='hidden' name='accion' value='eliminar_ultimo'><button class='btn btn-chico btn-peligro'>Eliminar último tomo</button></form>";
    } else echo "<span class='ayuda'>Solo se elimina el último</span>";
    echo "</td></tr>";
}
if (!$tomos) echo "<tr><td colspan='6'>Todavía no tiene tomos.</td></tr>";
echo "</tbody></table></div>";

// ---------------- Páginas del tomo elegido (miniaturas que se cargan al hacer scroll) ----------------
if ($ver) {
    $tv = $tomos[array_search($ver, $numerosTomos, true)];
    $pags = filas($conexion, "SELECT numero_pagina, archivo FROM pagina WHERE id_manga = ? AND numero_tomo = ? ORDER BY numero_pagina", 'ii', $idManga, $ver);
    $bytes = 0; $faltan = 0; $celdas = '';
    foreach ($pags as $pg) {
        $ruta = ruta_almacen($tv['ruta_carpeta'] . '/' . $pg['archivo']);
        $existe = is_file($ruta);
        $peso = $existe ? filesize($ruta) : 0;
        $dim = $existe ? @getimagesize($ruta) : false;
        $bytes += $peso; if (!$existe) $faltan++;
        $celdas .= "<figure class='mini-pagina" . ($existe ? '' : ' falta') . "'><a href='../lector/leer.php?m=$idManga&amp;t=$ver' target='_blank' title='Abrir en el lector'>"
                 . ($existe ? "<img loading='lazy' src='../lector/imagen.php?m=$idManga&amp;t=$ver&amp;p={$pg['numero_pagina']}&amp;mini=1' alt='Página {$pg['numero_pagina']}'>" : "<span>No está el archivo</span>")
                 . "</a><figcaption><b>{$pg['numero_pagina']}</b> " . e($pg['archivo']) . "<br>" . ($dim ? "{$dim[0]}×{$dim[1]} · " : '') . ($existe ? number_format($peso / 1024) . ' KB' : '—') . "</figcaption></figure>";
    }
    echo "<section class='panel' id='paginas'><div class='paginas-cabeza'><h2 style='margin:0'>Páginas del tomo $ver</h2>
      <span class='ayuda'>" . count($pags) . " páginas · " . number_format($bytes / 1048576, 1) . " MB" . ($faltan ? " · <span class='estado-no'>faltan $faltan archivos</span>" : " · todas en el almacén") . "</span>
      <a class='btn btn-principal btn-chico' href='../lector/leer.php?m=$idManga&amp;t=$ver' target='_blank'>Abrir en el lector</a></div>
      <div class='mini-paginas'>$celdas</div></section>";
}

$siguiente = count($tomos) ? (int)end($tomos)['numero_tomo'] + 1 : 1;
$rutaSig = sprintf('%d/tomo_%02d', $idManga, $siguiente);
echo "<div class='dos-col'>
<form method='POST' enctype='multipart/form-data' class='panel' id='subir' data-subiendo>" . campo_csrf() . "<input type='hidden' name='accion' value='zip'>
  <h2>Subir el tomo $siguiente (ZIP o CBZ)</h2>";
if ($nueva) {
    echo "<p class='sub'>Se toman solo las imágenes (jpg, jpeg, png, webp) en orden natural y se guardan como <code>almacen_mangas/$rutaSig/page_001.jpg</code>…
  Límite de PHP: " . ini_get('upload_max_filesize') . " por archivo.</p>
  <label class='campo-f'><span>Archivo</span><input type='file' name='archivo' accept='.zip,.cbz' required></label>
  <div class='botonera'><button class='btn btn-principal' type='submit'>Subir tomo</button><span class='ayuda subiendo oculto'>Subiendo y descomprimiendo… no cierres la página.</span></div>";
} else {
    echo "<p class='sub'>Esta es una de las 148 obras originales: sus carpetas del almacén no se tocan, así que no se le suben tomos desde aquí.</p>";
}
echo "</form>
<form method='POST' class='panel'>" . campo_csrf() . "<input type='hidden' name='accion' value='carpeta'>
  <h2>Registrar una carpeta del almacén</h2>
  <p class='sub'>Si la carpeta <code>almacen_mangas/$rutaSig</code> ya tiene las imágenes (copiadas a mano), aquí solo se registra en la base.</p>
  <div class='botonera'><button class='btn btn-borde' type='submit'>Registrar tomo $siguiente</button></div>
</form></div>
<script>
document.querySelectorAll('form[data-subiendo]').forEach(f => f.addEventListener('submit', () => {
  const b = f.querySelector('button[type=submit]'); b.disabled = true; b.textContent = 'Subiendo…';
  f.querySelector('.subiendo')?.classList.remove('oculto');
}));
</script>";
pie();
