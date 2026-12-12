// MangaStore — acceso.js: iniciar sesión y crear cuenta con fetch (api/sesion.php, api/registro.php).
(() => {
  const $ = id => document.getElementById(id);
  const mensaje = $('mensaje');
  const paneles = { tabEntrar: $('panelEntrar'), tabRegistro: $('panelRegistro') };

  function mostrar(texto, ok = false) {
    mensaje.textContent = texto;
    mensaje.className = 'mensaje ' + (ok ? 'ok' : 'error');
  }
  function pestana(id) {
    for (const [tab, panel] of Object.entries(paneles)) {
      $(tab).classList.toggle('activa', tab === id);
      $(tab).setAttribute('aria-selected', String(tab === id));
      panel.classList.toggle('oculto', tab !== id);
    }
    mensaje.className = 'mensaje oculto';
    paneles[id].querySelector('input').focus();
  }
  $('tabEntrar').addEventListener('click', () => pestana('tabEntrar'));
  $('tabRegistro').addEventListener('click', () => pestana('tabRegistro'));

  async function enviar(form, ruta, extra) {
    const datos = { ...Object.fromEntries(new FormData(form)), ...extra, volver: window.MS_VOLVER };
    const boton = form.querySelector('button[type=submit]');
    boton.disabled = true;
    const r = await MS.api(ruta, datos);
    boton.disabled = false;
    if (!r.ok) { mostrar(r.error); return; }
    mostrar('Bienvenido, ' + r.usuario.nombre + '. Entrando…', true);
    location.href = MS.BASE + r.volver;         // el servidor ya validó que sea una ruta interna
  }

  paneles.tabEntrar.addEventListener('submit', ev => {
    ev.preventDefault();
    const f = ev.target;
    if (!f.email.value.trim() || !f.password.value) { mostrar('Escribe tu correo y tu contraseña.'); return; }
    enviar(f, 'sesion.php', { accion: 'entrar' });
  });
  paneles.tabRegistro.addEventListener('submit', ev => {
    ev.preventDefault();
    const f = ev.target;
    // Las mismas reglas se revisan otra vez en el servidor (api/registro.php): esto solo avisa antes.
    if (f.nombre.value.trim().length < 2) { mostrar('Escribe tu nombre.'); return; }
    if (!f.email.validity.valid || !f.email.value) { mostrar('Ese correo no es válido.'); return; }
    if (f.password.value.length < 8) { mostrar('La contraseña debe tener al menos 8 caracteres.'); return; }
    if (f.password.value !== f.confirmar.value) { mostrar('Las dos contraseñas no coinciden.'); return; }
    enviar(f, 'registro.php', {});
  });
})();
