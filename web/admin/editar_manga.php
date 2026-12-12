<?php
// MangaStore — admin/editar_manga.php?id=: UPDATE de una obra (datos, portada, autores y géneros) y DELETE.
require __DIR__ . '/_obra.php';

$id = (int)($_GET['id'] ?? 0);
$actual = $id > 0 ? fila($conexion, "SELECT m.*, v.volumenes AS tomos, v.total_paginas, v.ventas, v.portada
                                         FROM manga m JOIN v_catalogo v ON v.id_manga = m.id_manga WHERE m.id_manga = ?", 'i', $id) : null;
if (!$actual) {
    aviso("No existe la obra con id $id.", false);
    volver('mangas.php');
}

if (es_post_valido()) {
    if (($_POST['accion'] ?? '') === 'eliminar') {
        [$ok, $msg] = eliminar_obra($conexion, $id);
        aviso($msg, $ok, $ok ? "<a class='enlace' href='bitacora.php?accion=obra_borrar'>Ver el registro en la bitácora →</a>" : '');
        volver($ok ? 'mangas.php' : "editar_manga.php?id=$id");
    }
    if (($_POST['accion'] ?? '') === 'quitar_portada') {
        try {
            en_transaccion(function () use ($conexion, $id, $actual) {
                ejecutar($conexion, "UPDATE manga SET portada_local = NULL, url_imagen = NULL WHERE id_manga = ?", 'i', $id);
                bitacora('obra_editar', 'manga', $id, "Editó «{$actual['titulo']}»: quitó la portada");
            });
            if ($actual['portada_local']) a_to_delete(__DIR__ . '/../' . $actual['portada_local'], 'portadas');
            aviso("Se quitó la portada de «{$actual['titulo']}». Ahora se muestra «Sin portada».");
        } catch (Throwable $ex) { aviso('No se quitó la portada: ' . $ex->getMessage(), false); }
        volver("editar_manga.php?id=$id");
    }
    [$obra, $errores] = leer_obra_post();
    [$portada, $errPortada] = preparar_portada($obra['url_imagen'], $actual);   // descarga la URL ANTES de tocar la base
    if ($errPortada) $errores[] = $errPortada;
    if ($errores) {
        foreach ($errores as $er) aviso($er, false);
        aviso('No se guardó ningún cambio.', false);
    } else {
        $previa = $actual;
        $previa['autores'] = array_map('intval', array_column(filas($conexion, "SELECT id_autor FROM manga_autor WHERE id_manga = ?", 'i', $id), 'id_autor'));
        $previa['generos'] = array_map('intval', array_column(filas($conexion, "SELECT id_genero FROM manga_genero WHERE id_manga = ?", 'i', $id), 'id_genero'));
        $conexion->begin_transaction();
        try {
            $url = url_para_guardar($obra['url_imagen']);
            ejecutar($conexion, "UPDATE manga SET titulo = ?, tipo = ?, estado = ?, puntaje = ?, url_imagen = ?, sinopsis = ?, activo = ?
                                  WHERE id_manga = ?",
                     'sssdssii', $obra['titulo'], $obra['tipo'], $obra['estado'], $obra['puntaje'], $url, $obra['sinopsis'], $obra['activo'], $id);
            agregar_autor_nuevo($conexion, $obra);
            guardar_relaciones($conexion, $id, $obra['autores'], $obra['generos']);   // DELETE + INSERT
            if ($portada) ejecutar($conexion, "UPDATE manga SET portada_local = ? WHERE id_manga = ?", 'si', guardar_portada($id, $portada), $id);
            bitacora('obra_editar', 'manga', $id, "Editó «{$actual['titulo']}»: " . cambios_obra($conexion, $previa, $obra, $portada['origen'] ?? ''));
            $conexion->commit();
            aviso("Cambios guardados en «{$obra['titulo']}»." . match ($portada['origen'] ?? '') {
                'archivo' => ' Portada nueva subida.',
                'url'     => ' Portada nueva: se descargó de la URL y quedó guardada como archivo (reemplazó a la anterior).',
                'data'    => ' Portada nueva: se guardó la imagen data:image como archivo.',
                default   => '',
            });
            volver("editar_manga.php?id=$id");
        } catch (Throwable $ex) {
            $conexion->rollback();
            aviso('No se guardó ningún cambio (ROLLBACK): ' . $ex->getMessage(), false);
        }
    }
} else {
    $obra = $actual + ['autor_nuevo' => ''];
    $obra['autores'] = array_map('intval', array_column(filas($conexion, "SELECT id_autor FROM manga_autor WHERE id_manga = ?", 'i', $id), 'id_autor'));
    $obra['generos'] = array_map('intval', array_column(filas($conexion, "SELECT id_genero FROM manga_genero WHERE id_manga = ?", 'i', $id), 'id_genero'));
    $obra['puntaje'] = (string)(float)$obra['puntaje'];
}

// Una "URL" guardada que no sirve (p. ej. el data:image... que quedó cortado en 255 caracteres) no se vuelve a mostrar.
$avisoUrl = '';
if ($obra['url_imagen'] !== null && $obra['url_imagen'] !== '' && !preg_match('~^https?://~i', $obra['url_imagen'])) {
    $avisoUrl = "<span class='estado-no'>La URL guardada no es una URL (empieza con «" . e(mb_substr($obra['url_imagen'], 0, 22))
              . "…», " . mb_strlen($obra['url_imagen']) . " caracteres): se descarta al guardar. Sube la imagen como archivo.</span>";
    $obra['url_imagen'] = '';
}
$obra['url_imagen'] ??= '';
$obra['sinopsis'] ??= '';

encabezado("Editar obra $id", 'catalogo', [
    'UPDATE de <code>manga</code> (título, tipo, estado, puntaje, portada, sinopsis, activo)',
    'Portada por URL: PHP la descarga (cURL, 10 s, 5 MB), la valida con <code>getimagesizefromstring()</code> y reemplaza el archivo local; la vieja va a <code>_to_delete</code>',
    'Autores y géneros: DELETE + INSERT en <code>manga_autor</code> y <code>manga_genero</code>, todo en una transacción',
    'Eliminar: revisa <code>detalle_venta</code> y <code>biblioteca_usuario</code>; si nadie la compró, DELETE de '
      . '<code>pagina</code>, <code>tomo</code>, <code>carrito</code>, <code>favorito</code>, <code>manga_autor</code>, <code>manga_genero</code> y <code>manga</code> en una transacción',
    'Vista <code>v_catalogo</code> para los datos derivados (tomos, páginas, ventas)',
], "<b>" . e($actual['titulo']) . "</b> · {$actual['tomos']} tomos · {$actual['total_paginas']} páginas · {$actual['ventas']} ventas · "
 . "<a href='tomos.php?id_manga=$id'>Ver y subir tomos</a>");

$vendida = $actual['ventas'] > 0;
$confirmar = "¿Eliminar «" . e($actual['titulo']) . "»? Se borran sus {$actual['tomos']} tomos y " . number_format($actual['total_paginas'])
           . " páginas, y sale de carritos y favoritos. No se puede deshacer.";
// Zona de eliminar ARRIBA a la derecha (además de la de abajo), para que no haya que buscarla.
echo "<div class='zona-peligro'><div><b>Eliminar esta obra</b><span class='ayuda'>" . ($vendida
        ? "Tiene {$actual['ventas']} ventas: solo se puede desactivar (casilla «Activa» abajo o botón del catálogo)."
        : "{$actual['tomos']} tomos · " . number_format($actual['total_paginas']) . " páginas · sin ventas") . "</span></div>
  <form method='POST' data-confirmar='$confirmar'>" . campo_csrf() . "<input type='hidden' name='accion' value='eliminar'>
  <button class='btn btn-peligro' type='submit'" . ($vendida ? " disabled title='Tiene ventas: solo se puede desactivar'" : '') . ">Eliminar obra</button></form></div>";

formulario_obra($conexion, $obra, 'Guardar cambios', $avisoUrl, $actual['portada'] ?? '', ($actual['portada_local'] || $actual['url_imagen']) ? $id : 0);

echo "<div class='panel'><h2>Eliminar la obra</h2>
<p class='sub'>Solo se puede si nadie la ha comprado (sin filas en <code>detalle_venta</code> ni en <code>biblioteca_usuario</code>).
Borra sus tomos, páginas, carritos, favoritos y relaciones. " . (es_obra_nueva($id) ? 'Su carpeta del almacén se manda a la papelera.' : 'Es una obra original: su carpeta del almacén no se toca.') . "</p>
<form method='POST' data-confirmar='$confirmar'>" . campo_csrf() . "
<input type='hidden' name='accion' value='eliminar'><button class='btn btn-peligro' type='submit'" . ($vendida ? ' disabled' : '') . ">Eliminar obra</button>"
 . ($vendida ? " <span class='ayuda'>Tiene {$actual['ventas']} ventas: no se podrá eliminar; mejor desactívala desde el catálogo o con la casilla «Activa».</span>" : '') . "</form></div>";
pie();
