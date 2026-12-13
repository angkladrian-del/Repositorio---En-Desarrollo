<?php
// componentes/sidebar.php - Menú lateral de navegación modular de StockMaster POS
if (basename($_SERVER['PHP_SELF'] ?? '') === basename(__FILE__)) {
    http_response_code(403);
    exit('Acceso directo no permitido.');
}

require_once __DIR__ . '/../auth/seguridad.php';
iniciarSesionSegura();
$rolUser = strtolower($_SESSION['usuario']['rol'] ?? '');
$esAdmin = in_array($rolUser, ['admin', 'root', 'superadmin', 'super_admin']);

// Determinar el nivel de profundidad de directorios para ajustar las rutas relativas
if (!isset($rutaBase) || !is_string($rutaBase) || !preg_match('/^(?:\.\.\/)*$/', $rutaBase)) {
    if (file_exists('componentes/sidebar.php')) {
        $rutaBase = '';
    } elseif (file_exists('../componentes/sidebar.php')) {
        $rutaBase = '../';
    } else {
        $rutaBase = '../../';
    }
}

$paginaActual = basename($_SERVER['PHP_SELF']);
$seccionInventario = in_array($paginaActual, [
    'gestion_inventario.php', 'alta_manual.php', 'Add_Inven.php', 'kardex.php', 
    'proveedores.php', 'categorias.php', 'importar_excel.php', 'up_inveto.php'
]);
$seccionConfig = in_array($paginaActual, [
    'config.php', 'admin_accounts.php', 'customer_accounts.php', 'directorio.php', 'notificaciones.php', 'mantenimiento.php', 'promos.php'
]);
$seccionRespaldos = (strpos($_SERVER['PHP_SELF'], 'respaldos') !== false);
?>
<aside class="sidebar-fija">
    <nav class="navegacion">
        <ul>
            <li>
                <a href="<?php echo $rutaBase; ?>index.php" class="<?php echo ($paginaActual === 'index.php' && !$seccionRespaldos) ? 'activo' : ''; ?>">
                    <i data-lucide="home"></i> Inicio
                </a>
            </li>
            <?php if ($esAdmin): ?>
                <li>
                    <a href="<?php echo $rutaBase; ?>dashboard.php" class="<?php echo ($paginaActual === 'dashboard.php') ? 'activo' : ''; ?>">
                        <i data-lucide="bar-chart-3"></i> Dashboard
                    </a>
                </li>
                <li>
                    <a href="<?php echo $rutaBase; ?>Inventario/gestion_inventario.php" class="<?php echo ($seccionInventario) ? 'activo' : ''; ?>">
                        <i data-lucide="package"></i> Gestión de Inventario
                    </a>
                </li>
                <li>
                    <a href="<?php echo $rutaBase; ?>Inventario/config.php" class="<?php echo ($seccionConfig) ? 'activo' : ''; ?>">
                        <i data-lucide="settings"></i> Configuración del Sistema
                    </a>
                </li>
                <li>
                    <a href="<?php echo $rutaBase; ?>respaldos/index.php" class="<?php echo ($seccionRespaldos) ? 'activo' : ''; ?>">
                        <i data-lucide="refresh-cw"></i> Sincronización y Respaldos
                    </a>
                </li>
            <?php endif; ?>
            <li>
                <a href="<?php echo $rutaBase; ?>MenuLateral/papeleria.php" class="<?php echo ($paginaActual === 'papeleria.php') ? 'activo' : ''; ?>">
                    <i data-lucide="shopping-bag"></i> Papelería
                </a>
            </li>
            <li>
                <a href="<?php echo $rutaBase; ?>MenuLateral/juguetes.php" class="<?php echo ($paginaActual === 'juguetes.php') ? 'activo' : ''; ?>">
                    <i data-lucide="gift"></i> Juguetes
                </a>
            </li>
            <li>
                <a href="<?php echo $rutaBase; ?>MenuLateral/helados.php" class="<?php echo ($paginaActual === 'helados.php') ? 'activo' : ''; ?>">
                    <i data-lucide="ice-cream-2"></i> Helados
                </a>
            </li>
            <li>
                <a href="<?php echo $rutaBase; ?>MenuLateral/AllProducts.php" class="<?php echo ($paginaActual === 'AllProducts.php') ? 'activo' : ''; ?>">
                    <i data-lucide="grid"></i> Catálogo
                </a>
            </li>
        </ul>
    </nav>
</aside>
<?php include __DIR__ . '/bottom_nav.php'; ?>
