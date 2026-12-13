<?php
// 404.php - Página de Error Personalizada StockMaster POS
// Se activa automáticamente vía .htaccess cuando una URL no existe.
require_once __DIR__ . '/auth/seguridad.php';
iniciarSesionSegura();

// Forzar código HTTP 404 correcto
http_response_code(404);

// Rol y estado de autenticación
$rolUsuario = $_SESSION['usuario']['rol'] ?? $_SESSION['rol'] ?? '';
$esAdmin    = in_array(strtolower($rolUsuario), ['admin', 'root', 'superadmin', 'administrador', 'super administrador'], true);

// Determinar base web dinámicamente según el entorno (XAMPP subcarpeta vs Docker/Render raíz)
$uri = $_SERVER['REQUEST_URI'] ?? '';
// Determinar base web dinámicamente según el entorno
$uri = $_SERVER['REQUEST_URI'] ?? '';
$scriptDir = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
if ($scriptDir !== '' && strpos($uri, $scriptDir) === 0) {
    $baseWeb = $scriptDir . '/';
} else {
    $baseWeb = '/';
}
$urlPrincipal  = $esAdmin ? $baseWeb . 'dashboard.php' : $baseWeb . 'index.php';
$labelRegresar = $esAdmin ? 'Regresar al Dashboard' : 'Regresar al Inicio';
?>
<!DOCTYPE html>
<html lang="es-mx">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Página No Encontrada — Sistema POS &amp; Inventario</title>
    <meta name="robots" content="noindex, nofollow">
    <link rel="stylesheet" href="<?php echo $baseWeb; ?>css/styles.css?v=<?php echo defined('STOCKMASTER_APP_VERSION') ? STOCKMASTER_APP_VERSION : '3.0.0'; ?>">
    <script src="<?php echo $baseWeb; ?>js/componentes.js?v=<?php echo defined('STOCKMASTER_APP_VERSION') ? STOCKMASTER_APP_VERSION : '3.0.0'; ?>"></script>
    <link rel="stylesheet" href="<?php echo $baseWeb; ?>css/error-404.css?v=<?php echo defined('STOCKMASTER_APP_VERSION') ? STOCKMASTER_APP_VERSION : '3.0.0'; ?>">
</head>
<body class="body-404">
    <div class="panel-404">
        <h1 class="titulo-404">La dirección que buscas no fue encontrada</h1>
        <p class="leyenda-404">El recurso solicitado no existe o fue reubicado en el sistema.</p>
        <div class="acciones-404">
            <boton-regresar
                url="<?php echo $urlPrincipal; ?>"
                texto="<?php echo $labelRegresar; ?>"
                clase="btn-regreso">
            </boton-regresar>
        </div>
    </div>
    <p class="logo-pie">&copy; <?php echo date('Y'); ?> StockMaster POS Enterprise</p>
</body>
</html>
