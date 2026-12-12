/* MangaStore — ventas.js: botón "Detalles" de admin/ventas.php y de la ficha del usuario (admin/usuario.php).
   Pide admin/api_venta.php?id= y abre el detalle debajo de la fila, sin recargar la página.
   Todo el texto que viene de la base se escribe con textContent (nunca como HTML). */
(() => {
  const tabla = document.getElementById('tablaVentasDia') || document.querySelector('table[data-detalle-ventas]');
  if (!tabla) return;

  /** Crea un elemento: el('div', 'clase', 'texto') */
  const el = (etiqueta, clase = '', texto = '') => {
    const e = document.createElement(etiqueta);
    if (clase) e.className = clase;
    if (texto !== '') e.textContent = texto;
    return e;
  };
  const dato = (rotulo, valor, clase = '') => {
    const d = el('div', 'dato ' + clase);
    d.append(el('span', '', rotulo), el('b', '', valor));
    return d;
  };

  /** Formulario POST de reembolso (motivo obligatorio; pie() de _comun.php pide confirmar por data-confirmar). */
  function formReembolso(venta) {
    const f = el('form', 'form-reembolso');
    f.method = 'POST';
    f.action = tabla.dataset.accion || 'ventas.php';
    f.dataset.confirmar = `¿Reembolsar la venta #${venta.id}? ${venta.nombre} recibe ${venta.total_tokens} tokens y las obras salen de su biblioteca. No se puede deshacer.`;
    const oculto = (n, v) => { const i = el('input'); i.type = 'hidden'; i.name = n; i.value = v; return i; };
    const motivo = el('input');
    motivo.type = 'text'; motivo.name = 'motivo'; motivo.maxLength = 255; motivo.required = true;
    motivo.placeholder = 'Motivo del reembolso (obligatorio)'; motivo.setAttribute('aria-label', 'Motivo del reembolso');
    const boton = el('button', 'btn btn-chico btn-peligro', 'Reembolsar');
    f.append(oculto('csrf', tabla.dataset.csrf), oculto('accion', 'reembolsar'), oculto('id_venta', venta.id),
             oculto('volver', tabla.dataset.volver || ''), motivo, boton);
    return f;
  }

  function pintar(celda, { venta, obras }) {
    celda.textContent = '';
    const cab = el('div', 'detalle-cabecera');
    const comprador = dato('Comprador', '');
    const liga = el('a', 'enlace', venta.nombre);
    liga.href = 'usuario.php?id=' + encodeURIComponent(venta.id_usuario);
    liga.title = 'Ver la ficha del usuario';
    comprador.querySelector('b').append(liga);
    comprador.append(el('small', '', venta.email));
    cab.append(dato('Venta', '#' + venta.id), comprador, dato('Fecha y hora', `${venta.fecha} · ${venta.hora}`),
               dato('Saldo antes', venta.saldo_antes === null ? '—' : venta.saldo_antes + ' tokens'),
               dato('Pagó', '−' + venta.total_tokens + ' tokens', 'resta'),
               dato('Saldo después', venta.saldo_despues === null ? '—' : venta.saldo_despues + ' tokens'));
    const lista = el('div', 'detalle-obras');
    for (const o of obras) {
      const tarjeta = el('div', 'detalle-obra');
      const portada = el('div', 'portada-media');
      if (o.portada) {
        const img = el('img');
        img.src = o.portada; img.alt = ''; img.loading = 'lazy';
        img.onerror = () => { portada.innerHTML = SIN_PORTADA; };
        portada.append(img);
      } else portada.innerHTML = SIN_PORTADA;                 // recuadro fijo "Sin portada" de _comun.php
      const info = el('div', 'info');
      info.append(el('b', '', o.titulo), el('small', '', `${o.tipo ?? ''} · id ${o.id_manga}`),
                  el('span', 'generos', o.generos ?? 'Sin género'));
      const precio = el('div', 'precios');
      precio.append(el('span', 'pastilla', 'Nivel ' + (o.nivel ?? '—')), el('span', 'pagado', `Pagó ${o.precio_pagado} tokens`));
      precio.append(el('span', o.precio_cambio ? 'actual cambio' : 'actual',
                       o.precio_cambio ? `Hoy cuesta ${o.precio_actual}: el precio cambió después de la venta` : `Precio actual: ${o.precio_actual} (sin cambio)`));
      info.append(precio);
      tarjeta.append(portada, info);
      lista.append(tarjeta);
    }
    const acciones = el('div', 'detalle-acciones');
    const recibo = el('a', 'btn btn-borde btn-chico', 'Ver recibo');
    recibo.href = '../recibo.php?venta=' + encodeURIComponent(venta.id);
    acciones.append(recibo);
    if (venta.estado === 'reembolsada') {
      const nota = el('div', 'nota-reembolso');
      nota.append(el('span', 'sello-reembolso', 'Reembolsada'),
                  ` el ${venta.fecha_reembolso.slice(0, 16)} por ${venta.admin_reembolso ?? '—'} · motivo: ${venta.motivo_reembolso}`);
      acciones.append(nota);
    } else {
      acciones.append(formReembolso(venta));
    }
    celda.append(cab, acciones, lista);
  }

  tabla.addEventListener('click', async ev => {
    const boton = ev.target.closest('button[data-venta]');
    if (!boton) return;
    const fila = boton.closest('tr');
    const abierta = fila.nextElementSibling?.classList.contains('fila-detalle') ? fila.nextElementSibling : null;
    if (abierta) {                                            // segundo clic: cerrar
      abierta.remove();
      boton.setAttribute('aria-expanded', 'false'); boton.textContent = 'Detalles';
      return;
    }
    const nueva = el('tr', 'fila-detalle');
    const celda = el('td', '', 'Cargando la venta…');
    celda.colSpan = fila.cells.length;
    nueva.append(celda);
    fila.after(nueva);
    boton.setAttribute('aria-expanded', 'true'); boton.textContent = 'Cerrar';
    try {
      const r = await fetch('api_venta.php?id=' + encodeURIComponent(boton.dataset.venta), { credentials: 'same-origin' });
      const datos = await r.json();
      if (!datos.ok) throw new Error(datos.error);
      pintar(celda, datos);
    } catch (e) {
      celda.textContent = 'No se pudo cargar el detalle: ' + e.message;
      celda.classList.add('estado-no');
    }
  });

  // Al buscar u ordenar, tabla.js quita los detalles abiertos: los botones regresan a "Detalles"
  tabla.addEventListener('tabla:cambio', () => {
    tabla.querySelectorAll('button[data-venta][aria-expanded="true"]').forEach(b => {
      b.setAttribute('aria-expanded', 'false'); b.textContent = 'Detalles';
    });
  });
})();
