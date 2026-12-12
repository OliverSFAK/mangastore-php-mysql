<?php
// MangaStore — admin/alta_manga.php: dar de alta una obra (INSERT en manga y sus tablas asociativas).
require __DIR__ . '/_obra.php';

$obra = ['titulo' => '', 'tipo' => 'Manga', 'estado' => 'En publicación', 'puntaje' => '0', 'url_imagen' => '',
         'sinopsis' => '', 'activo' => 1, 'autores' => [], 'generos' => [], 'autor_nuevo' => ''];

if (es_post_valido()) {
    [$obra, $errores] = leer_obra_post();
    [$portada, $errPortada] = preparar_portada($obra['url_imagen']);    // descarga la URL ANTES de tocar la base
    if ($errPortada) $errores[] = $errPortada;
    if ($errores) {
        foreach ($errores as $er) aviso($er, false);
        aviso('No se guardó nada: corrige lo marcado en rojo.', false);
    } else {
        $conexion->begin_transaction();
        try {
            $url = url_para_guardar($obra['url_imagen']);
            ejecutar($conexion, "INSERT INTO manga (titulo, tipo, estado, puntaje, url_imagen, sinopsis, activo) VALUES (?, ?, ?, ?, ?, ?, ?)",
                     'sssdssi', $obra['titulo'], $obra['tipo'], $obra['estado'], $obra['puntaje'], $url, $obra['sinopsis'], $obra['activo']);
            $id = $conexion->insert_id;
            agregar_autor_nuevo($conexion, $obra);
            guardar_relaciones($conexion, $id, $obra['autores'], $obra['generos']);
            if ($portada) ejecutar($conexion, "UPDATE manga SET portada_local = ? WHERE id_manga = ?", 'si', guardar_portada($id, $portada), $id);
            bitacora('obra_alta', 'manga', $id, "Dio de alta «{$obra['titulo']}»: " . resumen_obra($conexion, $obra)
                   . ($obra['autor_nuevo'] !== '' ? "; autor nuevo «{$obra['autor_nuevo']}»" : '') . ($portada ? '; con portada (' . ($portada['origen'] === 'archivo' ? 'archivo' : 'descargada de la URL') . ')' : ''));
            $conexion->commit();
            aviso("Obra guardada con id $id." . ($portada && $portada['origen'] !== 'archivo' ? ' La portada se descargó de la URL y quedó guardada como archivo.' : '') . " Todavía no tiene tomos: su precio es 0 y no aparece en la tienda hasta que subas el primero.");
            volver("tomos.php?id_manga=$id");
        } catch (Throwable $ex) {
            $conexion->rollback();
            aviso('No se guardó nada (ROLLBACK): ' . $ex->getMessage(), false);
        }
    }
}

encabezado('Alta de obra', 'alta', [
    'INSERT en <code>manga</code>, <code>manga_autor</code> y <code>manga_genero</code> dentro de una transacción (BEGIN … COMMIT / ROLLBACK)',
    'INSERT en <code>autor</code> si se escribe un autor nuevo (en la misma transacción)',
    'SELECT de <code>autor</code> (con COUNT de obras) y <code>genero</code> para las casillas',
    'Portada: archivo validado con <code>getimagesize()</code> → <code>assets/portadas/&lt;id&gt;</code> y UPDATE de <code>manga.portada_local</code>',
    'Portada por URL: PHP la descarga con cURL (10 s, 5 MB, sigue redirecciones), la valida con <code>getimagesizefromstring()</code> y la guarda como archivo; la URL queda en <code>url_imagen</code> como referencia',
    'Validación en el servidor: título, al menos un autor, puntaje 0–10, URL http(s) o <code>data:image</code>',
], 'La obra se crea sin tomos. Después se agregan en <a href="tomos.php">Tomos</a> (subir ZIP o CBZ).');
formulario_obra($conexion, $obra, 'Guardar obra');
pie();
