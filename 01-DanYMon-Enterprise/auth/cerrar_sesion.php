<?php
// auth/cerrar_sesion.php - Destrucción limpia y segura de la sesión activa del usuario.
require_once __DIR__ . '/seguridad.php';
require_once __DIR__ . '/../logs/logger.php';

iniciarSesionSegura();

if (isset($_SESSION['usuario'])) {
    $esAdmin = (in_array(strtolower($_SESSION['usuario']['rol'] ?? ''), ['admin', 'root']));
    if ($esAdmin) {
        StockMasterLogger::admin('Autenticacion / Sesion', 'Cierre de sesion', ['usuario' => $_SESSION['usuario']['nombre'] ?? '']);
    } else {
        StockMasterLogger::user('Autenticacion / Sesion', 'Cierre de sesion', ['usuario' => $_SESSION['usuario']['nombre'] ?? '']);
    }
}

cerrarSesionSegura();

header("Location: ../index.php");
exit();
?>
