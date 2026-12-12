<?php
// MangaStore — admin/_obra.php
// Lo que comparten alta_manga.php y editar_manga.php: leer y validar el formulario de una obra,
// guardar la portada subida como archivo, el formulario con casillas y eliminar una obra completa.
require_once __DIR__ . '/_comun.php';

const PORTADA_MAX_BYTES = 5 * 1024 * 1024;
const PORTADA_EXT = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp', IMAGETYPE_GIF => 'gif'];
const NAVEGADOR = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36';

/** Lee el formulario. Devuelve [datos, errores]. No toca la base. */
function leer_obra_post(): array {
    $d = [
        'titulo'     => trim($_POST['titulo'] ?? ''),
        'tipo'       => trim($_POST['tipo'] ?? ''),
        'estado'     => trim($_POST['estado'] ?? ''),
        'puntaje'    => trim($_POST['puntaje'] ?? '0'),
        'url_imagen' => trim($_POST['url_imagen'] ?? ''),
        'sinopsis'   => trim($_POST['sinopsis'] ?? ''),
        'activo'     => isset($_POST['activo']) ? 1 : 0,
        'autores'    => array_values(array_unique(array_filter(array_map('intval', $_POST['autores'] ?? []), fn($n) => $n > 0))),
        'generos'    => array_values(array_unique(array_filter(array_map('intval', $_POST['generos'] ?? []), fn($n) => $n > 0))),
        'autor_nuevo' => trim($_POST['autor_nuevo'] ?? ''),
    ];
    $err = [];
    if ($d['titulo'] === '') $err[] = 'El título es obligatorio.';
    elseif (mb_strlen($d['titulo']) > 255) $err[] = 'El título pasa de 255 caracteres.';
    if (!$d['autores'] && $d['autor_nuevo'] === '') $err[] = 'Marca al menos un autor (o escribe uno nuevo).';
    if (mb_strlen($d['autor_nuevo']) > 150) $err[] = 'El nombre del autor nuevo pasa de 150 caracteres.';
    if (!in_array($d['tipo'], TIPOS, true)) $err[] = 'Tipo no válido.';
    if (!in_array($d['estado'], ESTADOS, true)) $err[] = 'Estado no válido.';
    if (!is_numeric($d['puntaje']) || $d['puntaje'] < 0 || $d['puntaje'] > 10) $err[] = 'El puntaje debe ser un número entre 0 y 10.';
    // Portada por URL: http(s)://… o una imagen data:image/…;base64,… (la pega el navegador al copiar una imagen).
    // No se guarda la URL como portada: el servidor descarga la imagen y la guarda como archivo (preparar_portada).
    $u = $d['url_imagen'];
    if ($u !== '' && !preg_match('~^data:image/~i', $u) && (!preg_match('~^https?://~i', $u) || !filter_var($u, FILTER_VALIDATE_URL) || strlen($u) > 2000)) {
        $err[] = 'Portada: eso no es una URL de imagen. Debe empezar con http:// o https:// (o ser una imagen data:image/…).';
    }
    return [$d, $err];
}

/** Revisa la portada subida (si hay). Devuelve [extension|null, error|null]. */
function revisar_portada(): array {
    $f = $_FILES['portada'] ?? null;
    if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) return [null, null];
    if ($f['error'] !== UPLOAD_ERR_OK) return [null, 'Portada: ' . error_subida($f['error'])];
    if ($f['size'] > PORTADA_MAX_BYTES) return [null, 'La portada pesa más de 5 MB.'];
    $info = @getimagesize($f['tmp_name']);              // lee el contenido: no basta con la extensión del nombre
    $ext = $info ? (PORTADA_EXT[$info[2]] ?? null) : null;
    if (!$ext) return [null, 'La portada debe ser una imagen JPG, PNG o WEBP.'];
    return [$ext, null];
}

/**
 * Trae la imagen de una URL (o decodifica un data:image…). Devuelve [bytes, extension, error].
 * Descarga con cURL: máximo 10 s, máximo 5 MB, sigue redirecciones y se presenta como un navegador.
 * Así la portada ya no depende de que el otro sitio deje mostrar sus imágenes en una página ajena.
 */
function traer_portada_url(string $url): array {
    $tipo = '';
    if (preg_match('~^data:image/[a-z0-9.+-]+;base64,(.*)$~is', $url, $m)) {
        $bytes = base64_decode(preg_replace('~\s+~', '', $m[1]), true);
        if ($bytes === false || $bytes === '') return [null, null, 'la imagen data:image… está incompleta o dañada.'];
    } else {
        if (!function_exists('curl_init')) return [null, null, 'la extensión cURL de PHP no está activa (php.ini: extension=curl).'];
        $bytes = '';
        $grande = false;
        $c = curl_init($url);
        curl_setopt_array($c, [
            CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 10,
            CURLOPT_USERAGENT => NAVEGADOR, CURLOPT_HTTPHEADER => ['Accept: image/avif,image/webp,image/png,image/jpeg,image/*;q=0.8,*/*;q=0.5'],
            CURLOPT_WRITEFUNCTION => function ($ch, string $trozo) use (&$bytes, &$grande) {
                if (strlen($bytes) + strlen($trozo) > PORTADA_MAX_BYTES) { $grande = true; return 0; }   // corta la descarga
                $bytes .= $trozo;
                return strlen($trozo);
            },
        ]);
        curl_exec($c);
        $error = curl_errno($c);
        $http = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE);
        $tipo = (string)curl_getinfo($c, CURLINFO_CONTENT_TYPE);
        curl_close($c);
        if ($grande) return [null, null, 'la imagen de esa URL pesa más de 5 MB.'];
        if ($error) return [null, null, match ($error) {
            28      => 'el sitio no respondió en 10 segundos.',
            6       => 'no se encontró ese sitio (revisa la dirección o la conexión a internet).',
            7       => 'no se pudo conectar con el sitio.',
            35, 51, 58, 60, 77 => 'falló la conexión segura (https) con el sitio.',
            47      => 'el sitio redirige demasiadas veces.',
            default => 'no se pudo descargar (' . curl_strerror($error) . ').',
        }];
        if ($http >= 400) return [null, null, "el sitio respondió con error $http (la imagen no existe o el sitio no deja descargarla)."];
        if ($bytes === '') return [null, null, 'el sitio no devolvió nada.'];
    }
    if (strlen($bytes) > PORTADA_MAX_BYTES) return [null, null, 'la imagen pesa más de 5 MB.'];
    $info = @getimagesizefromstring($bytes);            // el tipo se decide por el contenido, no por la URL
    $ext = $info ? (PORTADA_EXT[$info[2]] ?? null) : null;
    if (!$ext) return [null, null, 'eso no es una imagen JPG, PNG, WEBP o GIF' . ($tipo !== '' ? " (el sitio devolvió «" . strtok($tipo, ';') . "»)" : '') . '.'];
    return [$bytes, $ext, null];
}

/**
 * Decide la portada nueva ANTES de tocar la base (así una portada mala no deja la obra a medias).
 * Prioridad: archivo subido; si no hay, la URL (solo si cambió respecto a la guardada).
 * Devuelve [portada|null, error|null]; portada = ['bytes', 'ext', 'origen' => archivo|url|data].
 */
function preparar_portada(string $url, ?array $actual = null): array {
    [$ext, $err] = revisar_portada();
    if ($err) return [null, $err];
    if ($ext) return [['bytes' => file_get_contents($_FILES['portada']['tmp_name']), 'ext' => $ext, 'origen' => 'archivo'], null];
    if ($url === '' || ($actual && $url === (string)($actual['url_imagen'] ?? ''))) return [null, null];
    if (!preg_match('~^(https?://|data:image/)~i', $url)) return [null, null];          // leer_obra_post ya explicó el error
    [$bytes, $ext, $err] = traer_portada_url($url);
    if ($err) return [null, 'No se pudo usar la portada de la URL: ' . $err];
    return [['bytes' => $bytes, 'ext' => $ext, 'origen' => str_starts_with(strtolower($url), 'data:') ? 'data' : 'url'], null];
}

/** Lo que va en manga.url_imagen: la URL http(s) como referencia (si cabe en VARCHAR(255)); un data:image… no se guarda. */
function url_para_guardar(string $url): ?string {
    return preg_match('~^https?://~i', $url) && strlen($url) <= 255 ? $url : null;
}

/** Guarda la portada como assets/portadas/<id>.<ext>; la anterior (si había) se mueve a _to_delete. Devuelve la ruta para manga.portada_local. */
function guardar_portada(int $id, array $portada): string {
    $dir = __DIR__ . '/../assets/portadas';
    if (!is_dir($dir) && !mkdir($dir, 0777, true)) throw new RuntimeException('No existe la carpeta assets/portadas y no se pudo crear.');
    foreach (glob("$dir/$id.*") ?: [] as $vieja) a_to_delete($vieja, 'portadas');
    if (file_put_contents("$dir/$id.{$portada['ext']}", $portada['bytes']) === false) {
        throw new RuntimeException('No se pudo guardar el archivo de la portada (¿permisos de escritura en assets/portadas?).');
    }
    return "assets/portadas/$id.{$portada['ext']}";
}

/** Si escribieron un autor nuevo, lo inserta (dentro de la transacción de la obra) y lo agrega a la lista. */
function agregar_autor_nuevo(mysqli $c, array &$d): void {
    if ($d['autor_nuevo'] === '') return;
    $ya = fila($c, "SELECT id_autor FROM autor WHERE nombre = ?", 's', $d['autor_nuevo']);
    $id = $ya ? (int)$ya['id_autor'] : (ejecutar($c, "INSERT INTO autor (nombre) VALUES (?)", 's', $d['autor_nuevo']) ? $c->insert_id : 0);
    if (!in_array($id, $d['autores'], true)) $d['autores'][] = $id;
}

/** Reemplaza los autores y géneros de la obra: DELETE + INSERT en las tablas asociativas. */
function guardar_relaciones(mysqli $c, int $id, array $autores, array $generos): void {
    ejecutar($c, "DELETE FROM manga_autor WHERE id_manga = ?", 'i', $id);
    ejecutar($c, "DELETE FROM manga_genero WHERE id_manga = ?", 'i', $id);
    foreach ($autores as $a) ejecutar($c, "INSERT INTO manga_autor (id_manga, id_autor) VALUES (?, ?)", 'ii', $id, $a);
    foreach ($generos as $g) ejecutar($c, "INSERT INTO manga_genero (id_manga, id_genero) VALUES (?, ?)", 'ii', $id, $g);
}

/** Nombres de autores o géneros por id, para la bitácora (la tabla es fija: 'autor' o 'genero'). */
function nombres_de(mysqli $c, string $tabla, array $ids): array {
    if (!$ids) return [];
    $col = $tabla === 'autor' ? 'id_autor' : 'id_genero';
    $marcas = implode(',', array_fill(0, count($ids), '?'));
    return array_column(filas($c, "SELECT nombre FROM $tabla WHERE $col IN ($marcas) ORDER BY nombre", str_repeat('i', count($ids)), ...$ids), 'nombre');
}

/** Resumen de una obra para la bitácora del alta: "Manga, Finalizado, puntaje 7.5; autores: …; géneros: …". */
function resumen_obra(mysqli $c, array $d): string {
    return "{$d['tipo']}, {$d['estado']}, puntaje " . (float)$d['puntaje'] . ($d['activo'] ? '' : ', desactivada')
         . '; autores: ' . (implode('; ', nombres_de($c, 'autor', $d['autores'])) ?: '—')
         . '; géneros: ' . (implode(', ', nombres_de($c, 'genero', $d['generos'])) ?: '—');
}

/** Lo que cambió entre la obra guardada y el formulario, en palabras: "puntaje 9.1→9.3; géneros +Drama −Acción". */
function cambios_obra(mysqli $c, array $antes, array $despues, string $portadaNueva): string {
    $cambios = [];
    foreach (['titulo' => 'título', 'tipo' => 'tipo', 'estado' => 'estado'] as $k => $txt) {
        if ((string)$antes[$k] !== (string)$despues[$k]) $cambios[] = "$txt «{$antes[$k]}»→«{$despues[$k]}»";
    }
    if ((float)$antes['puntaje'] !== (float)$despues['puntaje']) $cambios[] = 'puntaje ' . (float)$antes['puntaje'] . '→' . (float)$despues['puntaje'];
    if ((int)$antes['activo'] !== (int)$despues['activo']) $cambios[] = $despues['activo'] ? 'la activó' : 'la desactivó';
    if ((string)($antes['sinopsis'] ?? '') !== (string)$despues['sinopsis']) $cambios[] = 'sinopsis';
    if ($portadaNueva !== '') $cambios[] = 'portada nueva (' . ['archivo' => 'archivo subido', 'url' => 'descargada de ' . $despues['url_imagen'],
                                                                 'data' => 'imagen data:image'][$portadaNueva] . ')';
    foreach (['autores' => 'autor', 'generos' => 'genero'] as $k => $tabla) {
        $mas = nombres_de($c, $tabla, array_values(array_diff($despues[$k], $antes[$k])));
        $menos = nombres_de($c, $tabla, array_values(array_diff($antes[$k], $despues[$k])));
        if ($mas || $menos) $cambios[] = ($k === 'autores' ? 'autores ' : 'géneros ')
            . implode(' ', array_merge(array_map(fn($n) => "+$n", $mas), array_map(fn($n) => "−$n", $menos)));
    }
    return $cambios ? implode('; ', $cambios) : 'sin cambios en los datos';
}

/** Formulario de alta/edición. $obra trae los valores a mostrar; $avisoUrl explica una URL guardada que no sirve. */
function formulario_obra(mysqli $c, array $obra, string $boton, string $avisoUrl = '', string $portadaActual = '', int $idQuitar = 0): void {
    $autores = $c->query("SELECT a.id_autor, a.nombre, COUNT(ma.id_manga) AS obras FROM autor a
                            LEFT JOIN manga_autor ma ON ma.id_autor = a.id_autor GROUP BY a.id_autor, a.nombre ORDER BY a.nombre");
    $generos = $c->query("SELECT id_genero, nombre FROM genero ORDER BY nombre");
    $sel = fn($v, $actual) => $v === $actual ? ' selected' : '';
    echo "<form method='POST' enctype='multipart/form-data' class='panel'>" . campo_csrf() . "<input type='hidden' name='accion' value='guardar'>
  <div class='rejilla-form'>
    <label class='campo-f ancho-2'><span>Título *</span><input type='text' name='titulo' maxlength='255' required value='" . e($obra['titulo']) . "'></label>
    <label class='campo-f'><span>Tipo</span><select name='tipo'>";
    foreach (TIPOS as $t) echo "<option" . $sel($t, $obra['tipo']) . ">" . e($t) . "</option>";
    echo "</select></label>
    <label class='campo-f'><span>Estado</span><select name='estado'>";
    foreach (ESTADOS as $t) echo "<option" . $sel($t, $obra['estado']) . ">" . e($t) . "</option>";
    echo "</select></label>
    <label class='campo-f'><span>Puntaje (0 a 10)</span><input type='number' name='puntaje' step='0.01' min='0' max='10' value='" . e($obra['puntaje']) . "'></label>
    <div class='campo-f'><span>Activa</span><label class='casilla-simple'><input type='checkbox' name='activo' value='1'" . ($obra['activo'] ? ' checked' : '') . "> Se vende en la tienda (si tiene tomos)</label></div>
    <div class='campo-f ancho-2 portada-campo'><span>Portada</span>
      <div class='con-miniatura'>
        <div class='vista-previa' id='vistaPrevia'>" . ($portadaActual !== '' ? "<img src='" . e(url_portada($portadaActual)) . "' alt='Portada actual'>" : sin_portada()) . "</div>
        <div class='portada-opciones'>
          <label class='campo-f'><span>Archivo (JPG, PNG, WEBP o GIF, máx. 5 MB)</span>
            <input type='file' name='portada' id='portadaArchivo' accept='image/jpeg,image/png,image/webp,image/gif' aria-label='Portada como archivo'></label>
          <label class='campo-f'><span>…o pega la URL de una imagen</span>
            <input type='text' name='url_imagen' id='portadaUrl' placeholder='https://…/portada.jpg' value='" . e($obra['url_imagen']) . "' autocomplete='off'></label>
          <span class='ayuda' id='portadaAyuda'>" . ($avisoUrl !== '' ? $avisoUrl : 'Al guardar, el servidor <b>descarga</b> la imagen de la URL y la guarda como archivo (así se ve aunque el otro sitio no deje mostrarla). Si eliges un archivo, ese gana.') . "</span>
          <div class='botonera'>" . ($idQuitar ? "<button class='btn btn-borde btn-chico' type='submit' form='formQuitarPortada'>Quitar portada</button>" : "<button class='btn btn-borde btn-chico' type='button' id='portadaLimpiar'>Quitar portada</button>") . "</div>
        </div>
      </div></div>
    <label class='campo-f ancho-2'><span>Sinopsis</span><textarea name='sinopsis' rows='3'>" . e($obra['sinopsis']) . "</textarea></label>
    <div class='campo-f ancho-2'><span>Autores * (marca uno o varios)</span>
      <div class='casillas'><input type='search' class='filtro-lista' placeholder='Filtrar autores…' aria-label='Filtrar autores'><div class='lista'>";
    // Los autores ya marcados van primero para que se vean sin buscarlos.
    $lista = $autores->fetch_all(MYSQLI_ASSOC);
    usort($lista, fn($x, $y) => in_array((int)$y['id_autor'], $obra['autores'], true) <=> in_array((int)$x['id_autor'], $obra['autores'], true));
    foreach ($lista as $a) {
        $m = in_array((int)$a['id_autor'], $obra['autores'], true) ? ' checked' : '';
        echo "<label><input type='checkbox' name='autores[]' value='{$a['id_autor']}'$m> " . e($a['nombre']) . "</label>";
    }
    echo "</div><div class='resumen'></div></div>
      <input type='text' name='autor_nuevo' maxlength='150' placeholder='¿No está? Escribe el autor nuevo: Apellido, Nombre' value='" . e($obra['autor_nuevo'] ?? '') . "'></div>
    <div class='campo-f ancho-2'><span>Géneros</span>
      <div class='casillas'><input type='search' class='filtro-lista' placeholder='Filtrar géneros…' aria-label='Filtrar géneros'><div class='lista'>";
    while ($g = $generos->fetch_assoc()) {
        $m = in_array((int)$g['id_genero'], $obra['generos'], true) ? ' checked' : '';
        echo "<label><input type='checkbox' name='generos[]' value='{$g['id_genero']}'$m> " . e($g['nombre']) . "</label>";
    }
    echo "</div><div class='resumen'></div></div></div>
  </div>
  <div class='botonera'><button class='btn btn-principal' type='submit'>" . e($boton) . "</button>
    <a class='btn btn-borde' href='mangas.php'>Volver al catálogo</a></div>
</form>";
    if ($idQuitar) echo "<form id='formQuitarPortada' method='POST' data-confirmar='¿Quitar la portada de esta obra? Se mostrará «Sin portada».'>" . campo_csrf()
                      . "<input type='hidden' name='accion' value='quitar_portada'></form>";
    // Vista previa inmediata: archivo (URL.createObjectURL) o URL pegada (el navegador la intenta mostrar).
    echo <<<'JS'
<script>
(() => {
  const caja = document.getElementById('vistaPrevia'), archivo = document.getElementById('portadaArchivo'),
        url = document.getElementById('portadaUrl'), ayuda = document.getElementById('portadaAyuda'), limpiar = document.getElementById('portadaLimpiar');
  if (!caja) return;
  const original = caja.innerHTML, textoAyuda = ayuda.innerHTML;
  const mostrar = (src, nota) => {
    caja.innerHTML = '';
    const img = new Image();
    img.alt = 'Vista previa de la portada';
    img.onload = () => { ayuda.innerHTML = nota + ` (${img.naturalWidth}×${img.naturalHeight}).`; };
    img.onerror = () => { caja.innerHTML = original; ayuda.innerHTML = '<span class="estado-no">El navegador no pudo mostrar esa URL (puede que el sitio no deje verla desde otra página o que no sea una imagen). Al guardar, el servidor la descarga y te dice si sirve.</span>'; };
    img.src = src;
    caja.append(img);
  };
  archivo.addEventListener('change', () => {
    const f = archivo.files[0];
    if (!f) { caja.innerHTML = original; ayuda.innerHTML = textoAyuda; return; }
    mostrar(URL.createObjectURL(f), `Vista previa del archivo «${f.name}», ${Math.round(f.size / 1024)} KB: todavía no se guarda`);
  });
  const deUrl = () => {
    const v = url.value.trim();
    if (archivo.files[0]) return;
    if (/^(https?:\/\/|data:image\/)/i.test(v)) mostrar(v, 'Vista previa de la URL: al guardar se descarga y se guarda como archivo');
    else { caja.innerHTML = original; ayuda.innerHTML = v ? '<span class="estado-no">Debe empezar con http:// o https://</span>' : textoAyuda; }
  };
  url.addEventListener('input', deUrl);
  url.addEventListener('paste', () => setTimeout(deUrl, 0));
  if (limpiar) limpiar.addEventListener('click', () => { archivo.value = ''; url.value = ''; caja.innerHTML = original; ayuda.innerHTML = textoAyuda; });
})();
</script>
JS;
}

/**
 * DELETE de una obra completa, solo si nadie la ha comprado. Todo en una transacción:
 * pagina → tomo → carrito → favorito → manga_autor → manga_genero → manga.
 * Devuelve [ok, mensaje]. Si la obra es nueva, su carpeta del almacén se manda a la papelera.
 */
function eliminar_obra(mysqli $c, int $id): array {
    $c->begin_transaction();
    try {
        $obra = fila($c, "SELECT titulo, portada_local FROM manga WHERE id_manga = ? FOR UPDATE", 'i', $id);
        if (!$obra) throw new RuntimeException("La obra $id no existe.");
        $uso = fila($c, "SELECT (SELECT COUNT(*) FROM detalle_venta WHERE id_manga = ?) AS ventas,
                                (SELECT COUNT(*) FROM biblioteca_usuario WHERE id_manga = ?) AS bibliotecas", 'ii', $id, $id);
        if ($uso['ventas'] > 0 || $uso['bibliotecas'] > 0) {
            $c->rollback();
            return [false, "«{$obra['titulo']}» tiene ventas ({$uso['ventas']}) y está en {$uso['bibliotecas']} bibliotecas: no se puede "
                         . "eliminar porque quienes la compraron la perderían. Desactívala: deja de venderse pero sigue en sus bibliotecas."];
        }
        $borradas = [];
        foreach (['pagina', 'tomo', 'carrito', 'favorito', 'manga_autor', 'manga_genero', 'manga'] as $tabla) {
            $borradas[$tabla] = ejecutar($c, "DELETE FROM $tabla WHERE id_manga = ?", 'i', $id)->affected_rows;   // nombre de tabla fijo, no del usuario
        }
        bitacora('obra_borrar', 'manga', $id, "Eliminó «{$obra['titulo']}» (id $id): {$borradas['tomo']} tomos, {$borradas['pagina']} páginas, "
               . "{$borradas['carrito']} carritos y {$borradas['favorito']} favoritos");
        $c->commit();
    } catch (Throwable $ex) {
        $c->rollback();
        return [false, 'No se eliminó nada (ROLLBACK): ' . $ex->getMessage()];
    }
    $cuenta = fn(int $n, string $uno, string $varios) => "$n " . ($n === 1 ? $uno : $varios);
    $msg = "Se eliminó «{$obra['titulo']}» (id $id): " . $cuenta($borradas['tomo'], 'tomo', 'tomos') . ', '
         . $cuenta($borradas['pagina'], 'página', 'páginas') . ', ' . $cuenta($borradas['manga_autor'], 'autor', 'autores')
         . ' y ' . $cuenta($borradas['manga_genero'], 'género', 'géneros') . ' relacionados.';
    if (es_obra_nueva($id)) {
        try {
            $dest = a_papelera((string)$id, $id . '_obra_' . date('Ymd_His'));
            if ($dest) $msg .= " Su carpeta del almacén se movió a $dest.";
        } catch (Throwable $ex) { $msg .= ' Ojo: ' . $ex->getMessage(); }
        if ($obra['portada_local']) a_to_delete(__DIR__ . '/../' . $obra['portada_local'], 'portadas');
    }
    return [true, $msg];
}
