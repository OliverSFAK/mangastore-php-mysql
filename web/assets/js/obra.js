// MangaStore — obra.js: acciones de la ficha de una obra (carrito, favorito y calificación de 0 a 5).
(() => {
  const $ = id => document.getElementById(id);
  const id = Number(document.querySelector('[data-obra]').dataset.obra);

  $('btnAgregar')?.addEventListener('click', async () => {
    const r = await MS.agregarCarrito(id);                 // sin sesión manda a cuenta/acceso.php?volver=obra.php?id=…
    if (r?.ok || r?.carrito !== undefined && /ya está en tu carrito/.test(r.error || '')) {
      $('btnAgregar').classList.add('oculto');
      $('btnVerCarrito').classList.remove('oculto');
    }
  });

  $('btnFavorito')?.addEventListener('click', async () => {
    const r = await MS.alternarFavorito(id);
    if (!r?.ok) return;
    $('btnFavorito').textContent = r.favorito ? '♥ En favoritos' : '♡ Favorito';
    $('btnFavorito').setAttribute('aria-pressed', String(r.favorito));
  });

  // Calificar: un número de 0 a 5 (sin estrellas). Se puede cambiar; el promedio de la obra se actualiza al momento.
  $('calificador')?.addEventListener('click', async ev => {
    const boton = ev.target.closest('[data-valor]');
    if (!boton) return;
    const r = await MS.api('calificar.php', { id_manga: id, valor: Number(boton.dataset.valor) });
    if (r.login) return;
    MS.aviso(r.ok ? r.mensaje : r.error, r.ok);
    if (!r.ok) return;
    document.querySelectorAll('#calificador [data-valor]').forEach(b => b.setAttribute('aria-checked', String(b === boton)));
    $('textoCalificacion').textContent = `Tu calificación: ${r.valor} de 5. Puedes cambiarla.`;
    $('promedio').textContent = r.promedio.toFixed(1);
    $('votos').textContent = r.votos;
  });
})();
