// MangaStore — cuenta.js: cambiar la contraseña desde "Mi cuenta" (POST api/clave.php; pide la actual).
(() => {
  const form = document.getElementById('formClave'), caja = document.getElementById('mensajeClave');
  const mensaje = (texto, ok = false) => { caja.textContent = texto; caja.className = 'mensaje ' + (ok ? 'ok' : 'error'); };
  form.addEventListener('submit', async ev => {
    ev.preventDefault();
    const d = Object.fromEntries(new FormData(form));
    if (!d.actual) { mensaje('Escribe tu contraseña actual.'); return; }
    if (d.nueva.length < 8) { mensaje('La contraseña nueva debe tener al menos 8 caracteres.'); return; }
    if (d.nueva !== d.confirmar) { mensaje('Las dos contraseñas nuevas no coinciden.'); return; }
    const r = await MS.api('clave.php', d);
    if (r.login) return;
    mensaje(r.ok ? r.mensaje : r.error, r.ok);
    if (r.ok) form.reset();
  });
})();
