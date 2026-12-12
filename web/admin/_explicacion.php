<?php
// MangaStore — admin/_explicacion.php: la explicación en palabras de generos_ventas.php, generalizada en CC7
// para usarla también con autores (autores_ventas.php). Cada frase sale de números de la página comparados
// con el promedio; no se inventa nada. Un factor se menciona como causa si se aleja más de 10 %.
const UMBRAL_EXPLICACION = 0.10;
const PALABRAS_GENERO = ['uno' => 'género', 'varios' => 'géneros', 'un' => 'un género', 'de_este' => 'de este género', 'del' => 'del género'];
const PALABRAS_AUTOR  = ['uno' => 'autor', 'varios' => 'autores', 'un' => 'un autor', 'de_este' => 'de este autor', 'del' => 'del autor'];

/** ¿El valor está arriba (+1), abajo (−1) o cerca (0) del promedio? "Cerca" = a 10 % o menos. */
function contra_promedio(float $valor, float $promedio): int {
    if ($promedio == 0.0) return 0;
    $r = $valor / $promedio - 1;
    return $r > UMBRAL_EXPLICACION ? 1 : ($r < -UMBRAL_EXPLICACION ? -1 : 0);
}

/**
 * Explicación en palabras de por qué un género (o un autor) vende lo que vende. Cada frase sale de los números de C1–C5
 * comparados con el promedio; no se inventa nada. Devuelve frases de texto plano (se escapan al imprimir).
 */
function explicacion_grupo(array $g, string $n, array $w, array $global, float $promObras, float $vpoGlobal, int $generosConVenta,
                           array $obras, array $combinados, array $niveles, string $desde, string $hasta): array {
    if ((int)$g['obras_vendidas'] === 0) {
        return ["$n no tuvo ventas del " . fecha_es($desde) . " al " . fecha_es($hasta) . ": tiene {$g['obras_catalogo']} obras en el catálogo y ninguna se vendió en ese periodo."];
    }
    $frases = ["$n generó " . number_format($g['tokens']) . " tokens con {$g['obras_vendidas']} obras vendidas: el {$g['pct_tokens']} % de los tokens del periodo "
             . "(lugar {$g['lugar']} de $generosConVenta {$w['varios']} con ventas). Lo compraron {$g['compradores']} personas distintas."];

    // 1) ¿Vende por cantidad de obras (oferta) o porque cada obra se vende más (demanda)?
    $cat = contra_promedio((float)$g['obras_catalogo'], $promObras);
    $vpo = contra_promedio((float)$g['ventas_por_obra'], $vpoGlobal);
    $tObras = "{$g['obras_catalogo']} obras contra $promObras en promedio por {$w['uno']}";
    $tVpo = "cada obra se vendió {$g['ventas_por_obra']} veces contra $vpoGlobal del catálogo completo";
    $frases[] = match (true) {
        $cat > 0 && $vpo === 0  => "Vende más sobre todo porque tiene más obras ($tObras): $tVpo, que es cerca del promedio. Es un asunto de oferta, no de que cada obra guste más.",
        $cat > 0 && $vpo > 0    => "Vende más por dos razones: tiene más obras ($tObras) y además $tVpo.",
        $cat > 0 && $vpo < 0    => "Vende por cantidad: tiene más obras ($tObras), aunque $tVpo, menos que el promedio.",
        $cat === 0 && $vpo > 0  => "No tiene más obras que los demás ($tObras); vende porque $tVpo: es {$w['un']} con más demanda.",
        $cat === 0 && $vpo === 0 => "Está en el promedio en las dos cosas: $tObras, y $tVpo.",
        $cat === 0 && $vpo < 0  => "Tiene un número de obras normal ($tObras), pero $tVpo: se vende menos que el promedio.",
        $cat < 0 && $vpo > 0    => "Tiene pocas obras ($tObras), pero $tVpo: lo poco que hay se vende bien, así que con más obras de este género vendería más.",
        $cat < 0 && $vpo === 0  => "Vende menos sobre todo porque tiene pocas obras ($tObras); $tVpo, cerca del promedio.",
        default                 => "Tiene pocas obras ($tObras) y además $tVpo, menos que el promedio.",
    };
    $frases[] = "{$g['obras_con_venta']} de sus {$g['obras_catalogo']} obras se vendieron al menos una vez en el periodo.";

    // 2) Calidad y precio: solo se señalan como causa si se alejan más de 10 % del catálogo
    $factores = [
        ['puntaje promedio', $g['puntaje_promedio'], $global['puntaje_promedio'], ''],
        ['precio promedio', $g['precio_promedio'], $global['precio_promedio'], ' tokens'],
        ['calificación de los usuarios', $g['calificacion_usuarios'], $global['calificacion_usuarios'], ''],
    ];
    $lejos = $cerca = [];
    foreach ($factores as [$nombre, $valor, $prom, $unidad]) {
        if ($valor === null || $prom === null) continue;
        $c = contra_promedio((float)$valor, (float)$prom);
        if ($c === 0) $cerca[] = "$nombre ($valor contra $prom$unidad del catálogo)";
        else $lejos[] = "su $nombre es " . ($c > 0 ? 'más alto' : 'más bajo') . " que el del catálogo ($valor contra $prom$unidad)";
    }
    if ($lejos) $frases[] = 'También influye que ' . implode(' y que ', $lejos) . '.';
    if ($cerca) $frases[] = ($lejos ? 'En cambio, ' : 'Ni la calidad ni el precio explican la diferencia: ') . implode(', ', $cerca)
                          . ($lejos ? ' están cerca del promedio.' : ' están a 10 % o menos del promedio.');

    // 3) Nivel de precio, combinaciones y sus obras más vendidas
    if ($niveles) {
        usort($niveles, fn($a, $b) => $b['obras_vendidas'] <=> $a['obras_vendidas']);
        $pct = round(100 * $niveles[0]['obras_vendidas'] / max(1, array_sum(array_column($niveles, 'obras_vendidas'))));
        $frases[] = "El $pct % de lo vendido es de nivel {$niveles[0]['nivel']} ({$niveles[0]['precio']} tokens).";
    }
    if ($combinados) {
        $c = array_slice($combinados, 0, 2);
        $frases[] = 'Lo que más se vende ' . $w['de_este'] . ' también es de ' . implode(' y de ', array_map(fn($x) => "{$x['combinado_con']} ({$x['obras_vendidas']} obras vendidas)", $c)) . '.';
    }
    $top = array_slice(array_filter($obras, fn($o) => $o['veces_vendida'] > 0), 0, 3);
    if ($top) {
        $pctTop = $g['tokens'] > 0 ? round(100 * array_sum(array_column($top, 'tokens')) / $g['tokens']) : 0;
        $frases[] = (count($top) === 1 ? 'Su obra más vendida es ' : 'Sus ' . count($top) . ' obras que más generan son ')
                  . implode(', ', array_map(fn($o) => "{$o['titulo']} ({$o['veces_vendida']} ventas, {$o['tokens']} tokens)", $top))
                  . ": juntas hacen el $pctTop % de los tokens {$w['del']}.";
    }
    return $frases;
}
