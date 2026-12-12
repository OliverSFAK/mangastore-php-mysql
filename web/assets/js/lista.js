// MangaStore — lista.js: biblioteca (filtro por texto) y favoritos (agregar al carrito / quitar).
(() => {
  const $ = id => document.getElementById(id);
  const lista = $('lista');
  if (!lista) return;

  // Biblioteca: filtra las filas por título o autor sin volver a consultar al servidor.
  $('filtroLista')?.addEventListener('input', ev => {
    const q = MS.normalizar(ev.target.value);
    let visibles = 0;
    lista.querySelectorAll('[data-buscar]').forEach(f => {
      const ver = MS.normalizar(f.dataset.buscar).includes(q);
      f.classList.toggle('oculto', !ver);
      if (ver) visibles++;
    });
    $('cuentaLista').textContent = visibles;
    $('sinCoincidencias').classList.toggle('oculto', visibles > 0);
  });

  // Favoritos
  lista.addEventListener('click', async ev => {
    const agregar = ev.target.closest('[data-carrito]'), quitar = ev.target.closest('[data-quitar-favorito]');
    if (agregar) {
      const r = await MS.agregarCarrito(Number(agregar.dataset.carrito));
      if (r?.ok) agregar.outerHTML = `<a class="btn btn-principal btn-chico" href="${MS.BASE}cuenta/carrito.php">En el carrito</a>`;
    }
    if (quitar) {
      const r = await MS.alternarFavorito(Number(quitar.dataset.quitarFavorito));
      if (!r?.ok || r.favorito) return;
      quitar.closest('.fila-obra').remove();
      const quedan = lista.querySelectorAll('.fila-obra').length;
      $('cuentaLista').textContent = quedan;
      $('listaVacia').classList.toggle('oculto', quedan > 0);
    }
  });
})();
