/* =====================================================================
   MangaStore — graficas.js: dibuja las gráficas del panel con Chart.js (assets/js/vendor, sin CDN).
   Cada gráfica es un <canvas data-grafica="linea|barras|barras-h|dona"> seguido de un
   <script type="application/json"> con sus datos (los escribe grafica() de admin/_periodo.php):
     { etiquetas: [...], series: [{ nombre, datos, eje: 'y'|'y2', tipo: 'bar'|'line' }],
       apilada: bool, tituloY, tituloY2, prefijoY2: '$' }
   Colores de la paleta del sitio. Al imprimir se vuelven a dibujar con texto oscuro sobre blanco.
   ===================================================================== */
(() => {
  if (!window.Chart) return;

  const TEMAS = {
    oscuro: { texto: '#f3f0ee', tenue: '#a8a2a0', rejilla: 'rgba(255,255,255,.09)', borde: '#131316',
              series: ['#e2685c', '#e8b04a', '#d9d4d1', '#a3324a', '#f0b3a9', '#c77d98', '#8c8684', '#c4423a'] },
    claro:  { texto: '#1b1b20', tenue: '#4d4948', rejilla: 'rgba(0,0,0,.14)', borde: '#ffffff',
              series: ['#c4423a', '#c98a1c', '#4d4948', '#6d1526', '#e2685c', '#8f3560', '#a8a2a0', '#8a1b30'] },
  };
  const FUENTE = '"Lucida Sans Unicode", "Lucida Grande", "Segoe UI", sans-serif';
  const miles = n => Number(n).toLocaleString('es-MX');

  /** Arma la configuración de Chart.js a partir de los datos de la página y del tema (pantalla o impresión). */
  function configuracion(tipo, d, tema, animar) {
    const color = i => tema.series[i % tema.series.length];
    const comunes = {
      responsive: true, maintainAspectRatio: false, animation: animar ? { duration: 500 } : false,
      plugins: {
        legend: { labels: { color: tema.texto, font: { family: FUENTE, size: 12 }, boxWidth: 14 } },
        tooltip: { callbacks: {} },
      },
    };
    const eje = (titulo, extra = {}) => ({
      ticks: { color: tema.tenue, font: { family: FUENTE, size: 11 } },
      grid: { color: tema.rejilla }, border: { color: tema.rejilla },
      title: { display: !!titulo, text: titulo, color: tema.tenue, font: { family: FUENTE, size: 11 } }, ...extra,
    });

    if (tipo === 'dona') {
      const total = d.series[0].datos.reduce((a, b) => a + Number(b), 0);
      comunes.plugins.legend.position = 'right';
      comunes.plugins.tooltip.callbacks.label = c => ` ${c.label}: ${miles(c.parsed)} (${total ? Math.round(100 * c.parsed / total) : 0} %)`;
      return { type: 'doughnut', options: { ...comunes, cutout: '58%' },
               data: { labels: d.etiquetas, datasets: [{ data: d.series[0].datos, backgroundColor: d.etiquetas.map((_, i) => color(i)),
                                                        borderColor: tema.borde, borderWidth: 2 }] } };
    }

    const horizontal = tipo === 'barras-h';
    const hayY2 = d.series.some(s => s.eje === 'y2');
    const datasets = d.series.map((s, i) => {
      const linea = (s.tipo ?? (tipo === 'linea' ? 'line' : 'bar')) === 'line';
      return { label: s.nombre, data: s.datos, type: linea ? 'line' : 'bar', yAxisID: horizontal ? undefined : (s.eje ?? 'y'),
               backgroundColor: linea ? color(i) + '33' : color(i), borderColor: color(i), borderWidth: linea ? 2.5 : 0,
               pointRadius: linea ? (d.etiquetas.length > 45 ? 0 : 3) : 0, pointBackgroundColor: color(i), tension: .25,
               borderRadius: linea ? 0 : 4, maxBarThickness: 46, order: linea ? 0 : 1 };
    });
    comunes.plugins.legend.display = d.series.length > 1;
    comunes.plugins.tooltip.callbacks.label = c => {
      const v = horizontal ? c.parsed.x : c.parsed.y;
      const prefijo = c.dataset.yAxisID === 'y2' ? (d.prefijoY2 ?? '') : '';
      return ` ${c.dataset.label}: ${prefijo}${miles(v)}`;
    };
    const escalas = horizontal
      ? { x: eje(d.tituloY, { beginAtZero: true }), y: eje('', { grid: { display: false } }) }
      : { x: eje('', { stacked: !!d.apilada, grid: { display: false } }), y: eje(d.tituloY, { beginAtZero: true, stacked: !!d.apilada }) };
    if (hayY2) {
      escalas.y2 = eje(d.tituloY2, { position: 'right', beginAtZero: true, grid: { drawOnChartArea: false } });
      escalas.y2.ticks.callback = v => (d.prefijoY2 ?? '') + miles(v);
    }
    return { type: tipo === 'linea' ? 'line' : 'bar',
             options: { ...comunes, indexAxis: horizontal ? 'y' : 'x', scales: escalas, interaction: { mode: 'index', intersect: false } },
             data: { labels: d.etiquetas, datasets } };
  }

  const graficas = [...document.querySelectorAll('canvas[data-grafica]')].map(lienzo => {
    const datos = JSON.parse(lienzo.parentElement.querySelector('script[type="application/json"]').textContent);
    const g = { lienzo, datos, tipo: lienzo.dataset.grafica, chart: null };
    g.chart = new Chart(lienzo, configuracion(g.tipo, datos, TEMAS.oscuro, true));
    return g;
  });

  // ---- Impresión: fondo blanco, texto oscuro, y las tablas plegables se abren para que salgan en el papel ----
  let impreso = false, abiertas = [];
  function tema(imprimir) {
    if (imprimir === impreso) return;
    impreso = imprimir;
    for (const g of graficas) {
      g.chart.destroy();
      g.chart = new Chart(g.lienzo, configuracion(g.tipo, g.datos, imprimir ? TEMAS.claro : TEMAS.oscuro, false));
    }
    if (imprimir) {
      abiertas = [...document.querySelectorAll('details.tabla-plegable:not([open])')];
      abiertas.forEach(d => { d.open = true; });
    } else {
      abiertas.forEach(d => { d.open = false; });
    }
  }
  window.addEventListener('beforeprint', () => tema(true));
  window.addEventListener('afterprint', () => tema(false));
  window.matchMedia('print').addEventListener('change', ev => tema(ev.matches));
  document.querySelectorAll('[data-imprimir]').forEach(b => b.addEventListener('click', () => window.print()));
})();
