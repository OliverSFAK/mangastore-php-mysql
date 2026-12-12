<?php
// MangaStore — index.php: la tienda (destacado, buscador por facetas y catálogo), servida por Apache.
// El encabezado común (inc/plantilla.php) muestra la sesión: saldo, carrito y menú del usuario.
// index.html es la misma página sin sesión, para abrir la maqueta sin XAMPP (file://).
require __DIR__ . '/inc/plantilla.php';
pagina_inicio('Tienda de manga digital', 'tienda');
?>
    <!-- Destacado: solo se ve cuando no hay búsqueda -->
    <section class="destacado" id="destacado" aria-label="Destacados"></section>

    <!-- Buscador por facetas -->
    <section class="buscador" aria-label="Buscar en el catálogo">
      <div class="buscador-fila">
        <div class="campo">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
          <input id="q" type="search" autocomplete="off" placeholder="Busca por título, autor o género…" aria-label="Buscar">
          <div class="sugerencias oculto" id="sugerencias"></div>
        </div>
        <div class="menu"><button class="btn btn-borde" data-menu="tipo" aria-expanded="false">Tipo ▾</button><div class="menu-panel oculto" id="menu-tipo"></div></div>
        <div class="menu"><button class="btn btn-borde" data-menu="estado" aria-expanded="false">Estado ▾</button><div class="menu-panel oculto" id="menu-estado"></div></div>
        <div class="menu"><button class="btn btn-borde" data-menu="orden" aria-expanded="false">Orden ▾</button><div class="menu-panel oculto" id="menu-orden"></div></div>
      </div>
      <div class="rapidos" id="rapidos"></div>
      <div class="facetas">
        <details class="faceta" id="faceta-g">
          <summary>Géneros <span class="contador" id="cont-g"></span></summary>
          <div class="faceta-cuerpo"><input type="search" placeholder="Filtrar géneros…" data-faceta="g" aria-label="Filtrar géneros"><div class="faceta-lista" id="lista-g"></div></div>
        </details>
        <details class="faceta" id="faceta-a">
          <summary>Autores <span class="contador" id="cont-a"></span></summary>
          <div class="faceta-cuerpo"><input type="search" placeholder="Filtrar autores…" data-faceta="a" aria-label="Filtrar autores"><div class="faceta-lista" id="lista-a"></div></div>
        </details>
      </div>
      <div class="chips" id="chips"></div>
    </section>

    <div id="portada-inicio"></div>

    <section class="seccion" id="resultados">
      <div class="seccion-cabeza"><h2 class="titulo-seccion" id="resultados-titulo">Todo el catálogo</h2><small id="resultados-cuenta"></small></div>
      <div class="rejilla" id="rejilla"></div>
      <div class="vacio oculto" id="vacio"><img src="assets/mascota/chibi_nada.svg" alt=""><b>Nada por aquí</b>Ninguna obra cumple todos los filtros. Quita alguno o cambia un − por un +.</div>
      <div class="centro"><button class="btn btn-borde oculto" id="verMas">Ver más</button></div>
    </section>
<?php pagina_fin(['buscador.js', 'inicio.js']);
