<?php
// MangaStore — admin/_periodo.php: lo común de ventas.php, reportes.php y generos_ventas.php.
//   - fechas del rango validadas (nunca se pega texto del navegador en el SQL);
//   - atajos (Hoy, 7 días, Este mes…) y el formulario con los dos calendarios;
//   - formato de fechas en español y apoyo para las gráficas (Chart.js local).
// Las consultas usan  fecha >= ? AND fecha < ?  con el día siguiente al final del rango,
// así entra el último día completo y se aprovecha el índice de la fecha.

const MESES = [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
const DIAS_SEMANA = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];

/** 'Y-m-d' válida (2026-02-30 no pasa) o null. */
function fecha_valida($texto): ?string {
    if (!is_string($texto)) return null;
    $f = DateTime::createFromFormat('!Y-m-d', $texto);
    return $f && $f->format('Y-m-d') === $texto ? $texto : null;
}
function hoy(): string { return date('Y-m-d'); }
/** Suma días a una fecha 'Y-m-d'. */
function mas_dias(string $fecha, int $dias): string {
    return (new DateTime($fecha))->modify(($dias >= 0 ? '+' : '') . $dias . ' day')->format('Y-m-d');
}
function dias_entre(string $desde, string $hasta): int {
    return (int)(new DateTime($desde))->diff(new DateTime($hasta))->days + 1;
}

/** "17 oct 2026" (corta) o "sábado 17 de octubre de 2026" (larga). */
function fecha_es(string $fecha, bool $larga = false): string {
    $f = new DateTime($fecha);
    $mes = MESES[(int)$f->format('n')];
    if ($larga) return DIAS_SEMANA[(int)$f->format('w')] . ' ' . (int)$f->format('j') . ' de ' . $mes . ' de ' . $f->format('Y');
    return (int)$f->format('j') . ' ' . mb_substr($mes, 0, 3) . ' ' . $f->format('Y');
}

/** Primera fecha con datos (para el atajo "Todo"). */
function primera_fecha(mysqli $c): string {
    $f = fila($c, "SELECT DATE(LEAST(COALESCE((SELECT MIN(fecha_venta) FROM venta), NOW()),
                                     COALESCE((SELECT MIN(fecha) FROM compra_token), NOW()))) AS d");
    return $f['d'] ?? hoy();
}

/** Atajos disponibles: clave => [texto, desde, hasta]. Cada página elige cuáles muestra. */
function atajos(mysqli $c): array {
    $hoy = hoy();
    $lunes = (new DateTime($hoy))->modify('monday this week')->format('Y-m-d');
    $mes1 = date('Y-m-01');
    $mesPasado1 = (new DateTime($mes1))->modify('-1 month')->format('Y-m-d');
    return [
        'hoy'        => ['Hoy', $hoy, $hoy],
        'ayer'       => ['Ayer', mas_dias($hoy, -1), mas_dias($hoy, -1)],
        '7dias'      => ['7 días', mas_dias($hoy, -6), $hoy],
        '30dias'     => ['30 días', mas_dias($hoy, -29), $hoy],
        'semana'     => ['Esta semana', $lunes, $hoy],
        'semana_ant' => ['Semana pasada', mas_dias($lunes, -7), mas_dias($lunes, -1)],
        'mes'        => ['Este mes', $mes1, $hoy],
        'mes_ant'    => ['Mes pasado', $mesPasado1, mas_dias($mes1, -1)],
        '3meses'     => ['Últimos 3 meses', (new DateTime($mes1))->modify('-2 month')->format('Y-m-d'), $hoy],
        'todo'       => ['Todo', primera_fecha($c), $hoy],
    ];
}

/**
 * Rango pedido por GET (?desde=&hasta=). Si falta o no es una fecha válida se usa el rango por defecto;
 * si vienen al revés se intercambian. Devuelve [desde, hasta, día siguiente a hasta].
 */
function rango_pedido(string $defDesde, string $defHasta): array {
    $desde = fecha_valida($_GET['desde'] ?? null) ?? $defDesde;
    $hasta = fecha_valida($_GET['hasta'] ?? null) ?? $defHasta;
    if ($desde > $hasta) [$desde, $hasta] = [$hasta, $desde];
    return [$desde, $hasta, mas_dias($hasta, 1)];
}

/**
 * Formulario del rango: dos calendarios, botón y atajos. $extra = HTML de más campos (p. ej. "Agrupar por");
 * $ocultos = parámetros que deben conservarse (p. ej. el género elegido).
 */
function formulario_rango(string $desde, string $hasta, array $atajos, array $claves, string $extra = '', array $ocultos = []): void {
    echo "<form method='GET' class='panel filtros rango'>";
    foreach ($ocultos as $k => $v) if ($v !== null && $v !== '') echo "<input type='hidden' name='" . e($k) . "' value='" . e($v) . "'>";
    echo "<label class='campo-f'><span>Desde</span><input type='date' name='desde' value='$desde' required></label>
<label class='campo-f'><span>Hasta</span><input type='date' name='hasta' value='$hasta' required></label>$extra
<button class='btn btn-principal'>Ver</button>
<div class='atajos'><span>Atajos:</span>";
    foreach ($claves as $k) {
        [$texto, $d, $h] = $atajos[$k];
        $activo = $d === $desde && $h === $hasta ? " class='activo'" : '';
        echo "<a$activo href='" . e(url_con(['desde' => $d, 'hasta' => $h, 'dia' => null])) . "'>" . e($texto) . "</a>";
    }
    echo "</div></form>";
}

/**
 * Todos los periodos de un rango (también los que no tuvieron ventas, para que la gráfica no se salte huecos).
 * La clave se calcula en PHP igual que la expresión de SQL: día 'Y-m-d' = DATE(), semana 'oW' = YEARWEEK(fecha, 3)
 * (año y semana ISO, empieza en lunes) y mes 'Y-m' = DATE_FORMAT(fecha, '%Y-%m').
 * Devuelve [clave => ['etiqueta', 'desde', 'hasta']].
 */
function periodos_del_rango(string $desde, string $hasta, string $agrupar): array {
    $formato = ['dia' => 'Y-m-d', 'semana' => 'oW', 'mes' => 'Y-m'][$agrupar];
    $periodos = [];
    for ($f = new DateTime($desde), $ultimo = new DateTime($hasta); $f <= $ultimo; $f->modify('+1 day')) {
        $k = $f->format($formato);
        $d = $f->format('Y-m-d');
        if (!isset($periodos[$k])) {
            $mes3 = mb_substr(MESES[(int)$f->format('n')], 0, 3);
            $etiqueta = match ($agrupar) {
                'dia'    => (int)$f->format('j') . ' ' . $mes3,
                'semana' => 'Sem ' . (int)$f->format('W') . ' (' . (int)$f->format('j') . ' ' . $mes3 . ')',
                'mes'    => $mes3 . ' ' . $f->format('Y'),
            };
            $periodos[$k] = ['etiqueta' => $etiqueta, 'desde' => $d, 'hasta' => $d];
        }
        $periodos[$k]['hasta'] = $d;
    }
    return $periodos;
}

/** Barra horizontal proporcional (0–100 %) para las tablas: se ve en pantalla y también impresa. */
function mini_barra(float $valor, float $maximo): string {
    $pct = $maximo > 0 ? max(2, round(100 * $valor / $maximo)) : 0;
    return "<span class='mini-barra' aria-hidden='true'><i style='width:{$pct}%'></i></span>";
}

/** ▲ 12 % / ▼ 5 % contra el periodo anterior. Si antes no hubo nada, lo dice en vez de dividir entre cero. */
function comparacion(float $ahora, float $antes): string {
    if ($antes == 0.0) return $ahora == 0.0 ? "<small class='comp igual'>= sin cambio</small>" : "<small class='comp sube'>▲ antes 0</small>";
    $pct = round(100 * ($ahora - $antes) / $antes);
    if ($pct == 0) return "<small class='comp igual'>= sin cambio</small>";
    return "<small class='comp " . ($pct > 0 ? 'sube' : 'baja') . "'>" . ($pct > 0 ? '▲' : '▼') . ' ' . abs($pct) . " %</small>";
}

/** Gráfica: un <canvas> con sus datos en JSON; assets/js/graficas.js la dibuja con Chart.js (local, sin CDN). */
function grafica(string $id, string $tipo, array $datos, int $alto = 300): void {
    echo "<div class='grafica' style='height:{$alto}px'><canvas id='$id' data-grafica='$tipo'></canvas>"
       . "<script type='application/json'>" . json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . "</script></div>";
}
/** Scripts de las gráficas; se llama una vez antes de pie(). */
function scripts_graficas(): void {
    echo "<script src='../assets/js/vendor/chart.umd.min.js'></script>\n<script src='../assets/js/graficas.js'></script>\n";
}
