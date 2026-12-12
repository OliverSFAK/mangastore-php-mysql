<?php
// MangaStore — cuenta/acceso.php: pestañas Iniciar sesión / Crear cuenta.
// Los formularios se envían con fetch a api/sesion.php y api/registro.php (assets/js/acceso.js).
// Al entrar se regresa a ?volver= (solo rutas internas: lo valida ruta_interna() en el servidor).
require __DIR__ . '/../inc/plantilla.php';

$volver = ruta_interna($_GET['volver'] ?? '');
if (usuario_actual()) {                       // ya hay sesión: no tiene caso mostrar el formulario
    header('Location: ' . base_url() . $volver);
    exit;
}
$registro = ($_GET['modo'] ?? '') === 'registro';
$b = base_url();
pagina_inicio($registro ? 'Crear cuenta' : 'Iniciar sesión');
?>
    <section class="acceso">
      <div class="acceso-caja">
        <div class="acceso-marca"><img src="<?= $b ?>assets/mascota/chibi.svg" alt=""><span>MANGA<b>STORE</b></span></div>
<?php if ($volver !== 'index.php'): ?>
        <p class="nota" id="notaVolver">Inicia sesión para continuar. Después regresas a donde estabas.</p>
<?php endif; ?>
        <div class="pestanas" role="tablist">
          <button role="tab" id="tabEntrar" aria-controls="panelEntrar" aria-selected="<?= $registro ? 'false' : 'true' ?>" class="<?= $registro ? '' : 'activa' ?>">Iniciar sesión</button>
          <button role="tab" id="tabRegistro" aria-controls="panelRegistro" aria-selected="<?= $registro ? 'true' : 'false' ?>" class="<?= $registro ? 'activa' : '' ?>">Crear cuenta</button>
        </div>
        <div class="mensaje oculto" id="mensaje" role="alert"></div>

        <form id="panelEntrar" role="tabpanel" aria-labelledby="tabEntrar" class="formulario<?= $registro ? ' oculto' : '' ?>" novalidate>
          <label><span>Correo</span><input type="email" name="email" autocomplete="username" required></label>
          <label><span>Contraseña</span><input type="password" name="password" autocomplete="current-password" required></label>
          <button class="btn btn-principal ancho" type="submit">Entrar</button>
        </form>

        <form id="panelRegistro" role="tabpanel" aria-labelledby="tabRegistro" class="formulario<?= $registro ? '' : ' oculto' ?>" novalidate>
          <label><span>Nombre</span><input type="text" name="nombre" maxlength="100" autocomplete="name" required></label>
          <label><span>Correo</span><input type="email" name="email" maxlength="150" autocomplete="email" required></label>
          <label><span>Contraseña (mínimo 8 caracteres)</span><input type="password" name="password" minlength="8" autocomplete="new-password" required></label>
          <label><span>Repite la contraseña</span><input type="password" name="confirmar" minlength="8" autocomplete="new-password" required></label>
          <button class="btn btn-principal ancho" type="submit">Crear mi cuenta</button>
          <p class="ayuda">La cuenta se crea como Cliente. La contraseña se guarda cifrada (hash), nadie puede leerla.</p>
        </form>
      </div>
    </section>
    <script>window.MS_VOLVER = <?= json_encode($volver, JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
<?php pagina_fin(['acceso.js']);
