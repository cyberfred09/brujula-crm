<?php
defined('APP_ENTRY') || exit;
/**
 * @var callable $e
 * @var string $empresa
 * @var string $siteUrl
 * @var string $email
 * @var bool $secure
 */
?>
<h1>✓ Brújula CRM está instalado</h1>
<p>El CRM de <strong><?= $e($empresa) ?></strong> ya está listo. Has iniciado sesión como <strong><?= $e($email) ?></strong> (Administrador).</p>

<div class="alert alert-ok">
  <ul>
    <li>Base de datos creada (sin datos de ejemplo) y roles iniciales cargados (Lectura, Comercial, Jefe de ventas, Administrador).</li>
    <li>Datos y logo de tu empresa guardados.</li>
    <?php if (!empty($paises)): ?><li>Países del mundo cargados (249).</li><?php endif; ?>
    <?php if (!empty($monedas)): ?><li>Monedas del mundo cargadas (153); las gestionas en Ajustes → Monedas.</li><?php endif; ?>
    <li>Tareas automáticas activadas (tipos de cambio y verificación de la auditoría): no necesitas configurar ningún cron.</li>
    <li>Configuración guardada en <code>config/app.php</code> y <code>config/database.php</code> con permisos 0600.</li>
    <li>Clave de cifrado <code>APP_KEY</code> generada.</li>
    <li>Instalador bloqueado mediante <code>storage/installed.lock</code> y clave de instalación eliminada.</li>
    <li>Instalación registrada en el log de auditoría.</li>
    <?php if (!empty($sinTriggers)): ?>
    <li>⚠ Tu servidor de base de datos no permite triggers a este usuario (habitual en MySQL con binlog), así
      que el bloqueo adicional del log de auditoría en la base de datos no se ha creado. El CRM funciona igual
      y la cadena de hashes sigue detectando cualquier manipulación (se verifica cada semana).</li>
    <?php endif; ?>
  </ul>
</div>

<?php if (!$secure): ?>
  <div class="alert alert-warn">
    El sitio funciona sin HTTPS. Es aceptable en una red local, pero en producción configura un certificado TLS
    antes de publicar: las cookies de sesión solo se marcan como <code>Secure</code> bajo HTTPS.
  </div>
<?php endif; ?>

<h2>Siguiente paso</h2>
<p>Al entrar, define las <strong>etapas de tu proceso de ventas</strong> y los <strong>estados de la oferta</strong>
  (o carga la plantilla básica con un clic). Después añade tus clientes, tu equipo y tus primeras oportunidades.</p>

<h2>Copia de seguridad</h2>
<p>Guarda una copia de <code>config/app.php</code> en un lugar seguro: si se pierde la <code>APP_KEY</code>, los secretos cifrados (claves API, etc.) no podrán recuperarse.</p>

<div class="actions">
  <span></span>
  <a class="btn" href="<?= $e($siteUrl) ?>">Entrar al CRM →</a>
</div>
