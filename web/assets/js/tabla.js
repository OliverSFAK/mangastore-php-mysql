/* =====================================================================
   MangaStore — tabla.js: buscador y orden para las tablas del panel (sin librerías).
   Toda <table class="tabla-interactiva"> recibe:
     - una cajita "Buscar en la tabla" que filtra filas sin importar acentos ni mayúsculas,
       con el contador "12 de 148 filas";
     - encabezados que ordenan al dar clic (▲ / ▼). Detecta números, fechas y texto;
       las celdas vacías o con "—" siempre quedan al final;
     - botón "Descargar CSV" si la tabla trae data-csv="nombre_del_archivo".
   Las tablas que se pintan después con fetch se activan con Tabla.activar(elemento).
   Atributos opcionales: <td data-orden="123"> (valor para ordenar) y <th data-sin-orden>.
   ===================================================================== */
const Tabla = (() => {
  const VACIOS = new Set(['', '—', '-', 'null', '(sin filas)']);
  // "Acción" → "accion": así "accion", "ACCIÓN" y "Acción" son la misma búsqueda
  const norm = t => String(t).normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();

  /** Texto de una celda: lo escrito más el valor de sus cajas de texto; los botones no cuentan. */
  function textoCelda(td) {
    const copia = td.cloneNode(true);
    copia.querySelectorAll('button, .btn, script, style').forEach(x => x.remove());
    let texto = copia.textContent;
    td.querySelectorAll('input[type=text], input[type=number], input:not([type])').forEach(i => { texto += ' ' + i.value; });
    td.querySelectorAll('select').forEach(s => { texto += ' ' + (s.selectedOptions[0]?.textContent ?? ''); });
    return texto.replace(/\s+/g, ' ').trim();
  }

  /** "1,234.50", "$90.00", "+5", "53.4 %", "▲ 12 %" → número; cualquier otra cosa → null. */
  function aNumero(t) {
    const limpio = t.replace(/[\s$▲▼]/g, '').replace(/−/g, '-').replace(/,/g, '').replace(/%$/, '');
    return /^[-+]?(\d+\.?\d*|\.\d+)$/.test(limpio) ? parseFloat(limpio) : null;
  }
  /** "17/10/2026 18:30" → "2026-10-17 18:30" (las fechas 2026-10-17 ya se ordenan bien como texto). */
  function aFecha(t) {
    const m = t.match(/^(\d{1,2})\/(\d{1,2})\/(\d{4})(.*)$/);
    return m ? `${m[3]}-${m[2].padStart(2, '0')}-${m[1].padStart(2, '0')}${m[4]}` : null;
  }

  function activarTabla(tabla) {
    if (tabla.dataset.tablaLista || !tabla.tBodies[0]) return;
    tabla.dataset.tablaLista = '1';
    const cuerpo = tabla.tBodies[0];
    const encabezados = [...(tabla.tHead?.rows[0]?.cells ?? [])];
    // Filas de datos: se ignoran los renglones de "sin resultados" (una sola celda con colspan)
    const esDato = tr => !(tr.cells.length === 1 && tr.cells[0].colSpan > 1) && !tr.classList.contains('fila-detalle');
    let filas = [...cuerpo.rows].filter(esDato).map(tr => {
      const celdas = [...tr.cells].map(td => ({ texto: textoCelda(td), orden: td.dataset.orden }));
      return { tr, celdas, buscar: norm(celdas.map(c => c.texto).join(' ')) };
    });
    if (!filas.length) return;

    // ---- Barra: buscador, contador y CSV ----
    const barra = document.createElement('div');
    barra.className = 'tabla-barra';
    barra.innerHTML = `<label><span>Buscar en la tabla</span><input type="search" placeholder="Escribe para filtrar…" autocomplete="off"></label>
      <span class="tabla-cuenta" aria-live="polite"></span>`;
    const caja = barra.querySelector('input'), cuenta = barra.querySelector('.tabla-cuenta');
    if (tabla.dataset.csv) {
      const b = document.createElement('button');
      b.type = 'button'; b.className = 'btn btn-borde btn-chico'; b.textContent = 'Descargar CSV';
      b.addEventListener('click', () => descargarCsv(tabla, encabezados, filas.filter(f => !f.tr.hidden)));
      barra.append(b);
    }
    (tabla.closest('.tabla-caja') ?? tabla).before(barra);

    // usuarios.php?buscar=correo llega con la búsqueda ya escrita (enlace del comprador en Ventas por día)
    const inicial = new URLSearchParams(location.search).get('buscar');
    if (inicial && !document.querySelector('.tabla-barra input[data-inicial]')) { caja.value = inicial; caja.dataset.inicial = '1'; }

    function pintar() {
      const q = norm(caja.value);
      let visibles = 0;
      cuerpo.querySelectorAll('tr.fila-detalle').forEach(tr => tr.remove());     // los detalles abiertos se cierran
      for (const f of filas) {
        f.tr.hidden = q !== '' && !f.buscar.includes(q);
        if (!f.tr.hidden) f.tr.classList.toggle('par', ++visibles % 2 === 0);     // el rayado se recalcula con lo visible
      }
      const plural = filas.length === 1 ? 'fila' : 'filas';
      cuenta.textContent = q === '' ? `${filas.length} ${plural}` : `${visibles} de ${filas.length} ${plural}`;
      tabla.dispatchEvent(new CustomEvent('tabla:cambio'));
    }
    caja.addEventListener('input', pintar);

    // ---- Orden por encabezado ----
    encabezados.forEach((th, col) => {
      const valores = filas.map(f => f.celdas[col]).filter(Boolean);
      const conDato = valores.filter(c => !VACIOS.has(norm(c.orden ?? c.texto)));
      if (th.hasAttribute('data-sin-orden') || !conDato.length) return;           // p. ej. la columna de botones
      // Tipo de la columna: número si TODAS sus celdas con dato lo son; si no, fecha d/m/a; si no, texto
      const tipo = conDato.every(c => aNumero(c.orden ?? c.texto) !== null) ? 'numero'
                 : conDato.every(c => aFecha(c.texto) !== null) ? 'fecha' : 'texto';
      const clave = c => {
        const crudo = c ? (c.orden ?? c.texto) : '';
        if (VACIOS.has(norm(crudo))) return null;
        return tipo === 'numero' ? aNumero(crudo) : tipo === 'fecha' ? aFecha(crudo) : norm(crudo);
      };
      th.classList.add('ordenable');
      th.tabIndex = 0;
      th.title = 'Ordenar por esta columna';
      th.insertAdjacentHTML('beforeend', ' <span class="flecha" aria-hidden="true"></span>');
      const ordenar = () => {
        // primer clic: ascendente en texto y descendente en números (lo más grande primero); otro clic lo invierte
        const dir = th.dataset.dir ? -th.dataset.dir : (tipo === 'numero' ? -1 : 1);
        encabezados.forEach(o => { delete o.dataset.dir; o.removeAttribute('aria-sort'); o.classList.remove('orden');
                                   const f = o.querySelector('.flecha'); if (f) f.textContent = ''; });
        th.dataset.dir = dir;
        th.classList.add('orden');
        th.setAttribute('aria-sort', dir === 1 ? 'ascending' : 'descending');
        th.querySelector('.flecha').textContent = dir === 1 ? '▲' : '▼';
        filas.sort((a, b) => {
          const x = clave(a.celdas[col]), y = clave(b.celdas[col]);
          if (x === null || y === null) return (x === null) - (y === null);       // vacíos al final, en cualquier dirección
          const r = tipo === 'numero' ? x - y : x.localeCompare(y, 'es', { numeric: true });
          return r * dir;
        });
        cuerpo.querySelectorAll('tr.fila-detalle').forEach(tr => tr.remove());
        cuerpo.prepend(...filas.map(f => f.tr));
        pintar();
      };
      th.addEventListener('click', ev => { if (!ev.target.closest('a')) ordenar(); });
      th.addEventListener('keydown', ev => { if (ev.key === 'Enter' || ev.key === ' ') { ev.preventDefault(); ordenar(); } });
    });
    pintar();
  }

  /** Lo que se ve (con el filtro y el orden actuales) como archivo CSV que abre Excel (UTF-8 con BOM). */
  function descargarCsv(tabla, encabezados, filas) {
    const celda = t => /[",\n]/.test(t) ? '"' + t.replace(/"/g, '""') + '"' : t;
    const lineas = [encabezados.map(th => celda(th.firstChild?.textContent.trim() ?? '')).join(',')];
    for (const f of filas) lineas.push(f.celdas.map(c => celda(c.texto)).join(','));
    const enlace = document.createElement('a');
    enlace.href = URL.createObjectURL(new Blob(['﻿' + lineas.join('\r\n')], { type: 'text/csv;charset=utf-8' }));
    enlace.download = tabla.dataset.csv + '.csv';
    enlace.click();
    setTimeout(() => URL.revokeObjectURL(enlace.href), 1000);
  }

  /** Activa una tabla, o todas las tablas .tabla-interactiva que haya dentro de un elemento. */
  function activar(elemento = document) {
    if (elemento.matches?.('table.tabla-interactiva')) activarTabla(elemento);
    else elemento.querySelectorAll('table.tabla-interactiva').forEach(activarTabla);
  }

  document.addEventListener('DOMContentLoaded', () => activar());
  return { activar };
})();
