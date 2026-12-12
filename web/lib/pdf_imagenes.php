<?php
// MangaStore — lib/pdf_imagenes.php: generador de PDF propio, hecho solo para "una imagen por página".
//
// ¿Por qué no FPDF? FPDF guarda TODO el documento en memoria antes de enviarlo, y aquí hay tomos de más de
// 1 GB (928 páginas). Este generador escribe cada imagen directo a la salida conforme la lee del disco:
// usa la misma memoria para un tomo de 15 páginas que para uno de 900, y la descarga empieza de inmediato.
//
// Cómo guarda cada imagen (sin perder calidad cuando se puede):
//   - JPEG  → se copia tal cual al PDF (filtro DCTDecode). No se vuelve a comprimir.
//   - PNG sencillo (grises, RGB o paleta, sin transparencia ni entrelazado) → se copian sus datos comprimidos
//     tal cual (filtro FlateDecode con el predictor de PNG).
//   - PNG con transparencia o entrelazado, y WEBP → se convierten a JPEG con la extensión GD de PHP.
//
// Un PDF es una lista de objetos numerados ("12 0 obj … endobj") y al final una tabla (xref) que dice en qué
// byte empieza cada uno. Por cada página hay 3 objetos: la imagen, el dibujo ("pinta la imagen a página
// completa") y la página con su tamaño.

class PdfImagenes
{
    private const PX_A_PUNTO = 0.75;      // 96 píxeles por pulgada → 72 puntos por pulgada
    private $salida;                      // flujo donde se escribe (php://output)
    private int $bytes = 0;               // bytes escritos: de aquí salen las posiciones de la tabla xref
    private array $posicion = [];         // número de objeto → byte donde empieza
    private array $paginas = [];          // números de objeto de las páginas, en orden
    private int $n = 2;                   // el objeto 1 es el catálogo y el 2 la lista de páginas (se escriben al final)

    public function __construct($salida)
    {
        $this->salida = $salida;
        $this->escribir("%PDF-1.4\n%\xE2\xE3\xCF\xD3\n");      // la 2.ª línea avisa que el archivo trae datos binarios
    }

    /**
     * Revisa una imagen SIN leerla completa y dice cómo se va a guardar.
     * Devuelve ['ruta', 'ancho', 'alto', 'modo' => 'jpeg' | 'png' | 'gd', …] o lanza una excepción con el motivo.
     */
    public static function analizar(string $ruta): array
    {
        $info = @getimagesize($ruta);
        if (!$info) throw new RuntimeException('no es una imagen: ' . basename($ruta));
        $plan = ['ruta' => $ruta, 'ancho' => $info[0], 'alto' => $info[1], 'modo' => 'gd'];
        if ($info[2] === IMAGETYPE_JPEG) {
            $plan['modo'] = 'jpeg';
            $plan['canales'] = $info['channels'] ?? 3;
        } elseif ($info[2] === IMAGETYPE_PNG) {
            $cabecera = file_get_contents($ruta, false, null, 16, 13);                  // el bloque IHDR
            $c = unpack('Nancho/Nalto/Cbits/Ccolor/Ccompresion/Cfiltro/Centrelazado', $cabecera);
            if ($c['entrelazado'] === 0 && $c['bits'] <= 8 && in_array($c['color'], [0, 2, 3], true)) {
                $plan = ['modo' => 'png', 'bits' => $c['bits'], 'color' => $c['color']] + $plan;
            }
        } elseif ($info[2] !== IMAGETYPE_WEBP && $info[2] !== IMAGETYPE_GIF && $info[2] !== IMAGETYPE_BMP) {
            throw new RuntimeException('formato de imagen no admitido: ' . basename($ruta));
        }
        if ($plan['modo'] === 'gd' && !function_exists('imagecreatefromstring')) {
            throw new RuntimeException('la página ' . basename($ruta) . ' necesita la extensión GD de PHP (php.ini: extension=gd)');
        }
        return $plan;
    }

    /** Agrega una página con la imagen a página completa. $plan viene de analizar(). */
    public function agregar(array $plan): void
    {
        $w = $plan['ancho'];
        $h = $plan['alto'];
        $imagen = match ($plan['modo']) {
            'jpeg' => $this->imagenJpeg($plan),
            'png'  => $this->imagenPng($plan),
            default => $this->imagenConGd($plan),
        };
        $anchoPt = round($w * self::PX_A_PUNTO, 2);
        $altoPt = round($h * self::PX_A_PUNTO, 2);
        // El "dibujo" de la página: escala la imagen (que mide 1 × 1) al tamaño de la página y la pinta.
        $dibujo = "q $anchoPt 0 0 $altoPt 0 0 cm /Im Do Q";
        $contenido = $this->abrirObjeto();
        $this->escribir("<< /Length " . strlen($dibujo) . " >>\nstream\n$dibujo\nendstream\nendobj\n");
        $pagina = $this->abrirObjeto();
        $this->escribir("<< /Type /Page /Parent 2 0 R /MediaBox [0 0 $anchoPt $altoPt] "
                      . "/Resources << /XObject << /Im $imagen 0 R >> >> /Contents $contenido 0 R >>\nendobj\n");
        $this->paginas[] = $pagina;
        fflush($this->salida);
    }

    /** Escribe la lista de páginas, el catálogo, los datos del documento y la tabla de posiciones. */
    public function terminar(string $titulo, string $autor = 'MangaStore'): int
    {
        $this->abrirObjeto(2);
        $hijos = implode(' ', array_map(fn($p) => "$p 0 R", $this->paginas));
        $this->escribir("<< /Type /Pages /Kids [$hijos] /Count " . count($this->paginas) . " >>\nendobj\n");
        $this->abrirObjeto(1);
        $this->escribir("<< /Type /Catalog /Pages 2 0 R >>\nendobj\n");
        $datos = $this->abrirObjeto();
        $this->escribir("<< /Title " . self::texto($titulo) . " /Author " . self::texto($autor)
                      . " /Creator (MangaStore) /Producer (MangaStore PdfImagenes) /CreationDate (D:" . date('YmdHis') . ") >>\nendobj\n");

        $inicioXref = $this->bytes;
        $total = $this->n + 1;
        $tabla = "xref\n0 $total\n0000000000 65535 f \n";
        for ($i = 1; $i <= $this->n; $i++) $tabla .= sprintf("%010d 00000 n \n", $this->posicion[$i]);
        $this->escribir($tabla . "trailer\n<< /Size $total /Root 1 0 R /Info $datos 0 R >>\nstartxref\n$inicioXref\n%%EOF\n");
        fflush($this->salida);
        return count($this->paginas);
    }

    // ------------------------------------------------------------------ imágenes

    /** JPEG: el archivo completo es el contenido del objeto (DCTDecode). Se copia del disco a la salida, sin cargarlo en memoria. */
    private function imagenJpeg(array $p): int
    {
        $espacio = match ($p['canales']) { 1 => '/DeviceGray', 4 => '/DeviceCMYK /Decode [1 0 1 0 1 0 1 0]', default => '/DeviceRGB' };
        $tam = filesize($p['ruta']);
        $id = $this->abrirObjeto();
        $this->escribir("<< /Type /XObject /Subtype /Image /Width {$p['ancho']} /Height {$p['alto']} /ColorSpace $espacio "
                      . "/BitsPerComponent 8 /Filter /DCTDecode /Length $tam >>\nstream\n");
        $archivo = fopen($p['ruta'], 'rb');
        $copiados = stream_copy_to_stream($archivo, $this->salida);
        fclose($archivo);
        if ($copiados !== $tam) throw new RuntimeException('no se pudo leer ' . basename($p['ruta']));
        $this->bytes += $tam;
        $this->escribir("\nendstream\nendobj\n");
        return $id;
    }

    /** PNG sencillo: se juntan sus bloques IDAT (los datos ya comprimidos) y se guardan tal cual. */
    private function imagenPng(array $p): int
    {
        $png = file_get_contents($p['ruta']);
        $datos = '';
        $paleta = '';
        for ($i = 8, $fin = strlen($png); $i + 8 <= $fin;) {              // cada bloque: largo (4) + tipo (4) + datos + CRC (4)
            $largo = unpack('N', substr($png, $i, 4))[1];
            $tipo = substr($png, $i + 4, 4);
            if ($tipo === 'IDAT') $datos .= substr($png, $i + 8, $largo);
            elseif ($tipo === 'PLTE') $paleta = substr($png, $i + 8, $largo);
            elseif ($tipo === 'IEND') break;
            $i += 12 + $largo;
        }
        unset($png);
        if ($datos === '' || ($p['color'] === 3 && $paleta === '')) throw new RuntimeException('PNG dañado: ' . basename($p['ruta']));
        $colores = $p['color'] === 2 ? 3 : 1;
        $espacio = match ($p['color']) {
            0 => '/DeviceGray',
            2 => '/DeviceRGB',
            3 => '[/Indexed /DeviceRGB ' . (intdiv(strlen($paleta), 3) - 1) . ' <' . bin2hex($paleta) . '>]',
        };
        $id = $this->abrirObjeto();
        $this->escribir("<< /Type /XObject /Subtype /Image /Width {$p['ancho']} /Height {$p['alto']} /ColorSpace $espacio "
                      . "/BitsPerComponent {$p['bits']} /Filter /FlateDecode "
                      . "/DecodeParms << /Predictor 15 /Colors $colores /BitsPerComponent {$p['bits']} /Columns {$p['ancho']} >> "
                      . "/Length " . strlen($datos) . " >>\nstream\n");
        $this->escribir($datos);
        $this->escribir("\nendstream\nendobj\n");
        return $id;
    }

    /** PNG con transparencia o entrelazado, WEBP…: GD la abre, se pone sobre fondo blanco y se guarda como JPEG. */
    private function imagenConGd(array $p): int
    {
        $original = @imagecreatefromstring(file_get_contents($p['ruta']));
        if (!$original) throw new RuntimeException('GD no pudo abrir ' . basename($p['ruta']));
        $lienzo = imagecreatetruecolor($p['ancho'], $p['alto']);
        imagefill($lienzo, 0, 0, imagecolorallocate($lienzo, 255, 255, 255));
        imagecopy($lienzo, $original, 0, 0, 0, 0, $p['ancho'], $p['alto']);     // respeta la transparencia sobre el blanco
        imagedestroy($original);
        $memoria = fopen('php://temp', 'w+b');
        imagejpeg($lienzo, $memoria, 90);
        imagedestroy($lienzo);
        $tam = ftell($memoria);
        rewind($memoria);
        $id = $this->abrirObjeto();
        $this->escribir("<< /Type /XObject /Subtype /Image /Width {$p['ancho']} /Height {$p['alto']} /ColorSpace /DeviceRGB "
                      . "/BitsPerComponent 8 /Filter /DCTDecode /Length $tam >>\nstream\n");
        stream_copy_to_stream($memoria, $this->salida);
        fclose($memoria);
        $this->bytes += $tam;
        $this->escribir("\nendstream\nendobj\n");
        return $id;
    }

    // ------------------------------------------------------------------ apoyo

    private function escribir(string $texto): void
    {
        fwrite($this->salida, $texto);
        $this->bytes += strlen($texto);
    }

    /** Empieza un objeto y anota en qué byte quedó. Sin número = el siguiente libre. */
    private function abrirObjeto(?int $id = null): int
    {
        $id ??= ++$this->n;
        $this->posicion[$id] = $this->bytes;
        $this->escribir("$id 0 obj\n");
        return $id;
    }

    /** Texto para los datos del documento: UTF-16 en hexadecimal, así los acentos y la ñ se ven bien. */
    private static function texto(string $t): string
    {
        return '<FEFF' . strtoupper(bin2hex(mb_convert_encoding($t, 'UTF-16BE', 'UTF-8'))) . '>';
    }
}
