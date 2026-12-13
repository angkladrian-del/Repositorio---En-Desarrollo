<?php
// componentes/bottom_nav.php - Barra de Navegación Inferior Táctil para Celulares y Tablets (StockMaster POS)
if (basename($_SERVER['PHP_SELF'] ?? '') === basename(__FILE__)) {
    http_response_code(403);
    exit('Acceso directo no permitido.');
}

if (!isset($rutaBase) || !is_string($rutaBase) || !preg_match('/^(?:\.\.\/)*$/', $rutaBase)) {
    if (file_exists('componentes/bottom_nav.php')) {
        $rutaBase = '';
    } elseif (file_exists('../componentes/bottom_nav.php')) {
        $rutaBase = '../';
    } else {
        $rutaBase = '../../';
    }
}

if (!isset($esAdmin)) {
    $rolSesion = strtolower($_SESSION['usuario']['rol'] ?? '');
    $esAdmin = in_array($rolSesion, ['admin', 'root', 'superadmin', 'super_admin'], true);
}

$scriptActual = basename($_SERVER['PHP_SELF'] ?? '');
$uriActual = strtolower($_SERVER['REQUEST_URI'] ?? '');
?>
<!-- Barra de Navegación Inferior Táctil (Visible en Celulares CSSM y Tablets CSST) -->
<nav class="app-bottom-nav" id="app-bottom-nav" aria-label="Navegación inferior móvil y tablet">
    <a href="<?php echo $rutaBase; ?>index.php" class="bottom-nav-item <?php echo ($scriptActual === 'index.php' && strpos($uriActual, 'respaldos') === false) ? 'activo' : ''; ?>" title="Inicio">
        <i data-lucide="home"></i>
        <span>Inicio</span>
    </a>
    <a href="<?php echo $rutaBase; ?>MenuLateral/papeleria.php" class="bottom-nav-item <?php echo ($scriptActual === 'papeleria.php') ? 'activo' : ''; ?>" title="Papelería">
        <i data-lucide="shopping-bag"></i>
        <span>Papelería</span>
    </a>
    <a href="<?php echo $rutaBase; ?>MenuLateral/juguetes.php" class="bottom-nav-item <?php echo ($scriptActual === 'juguetes.php') ? 'activo' : ''; ?>" title="Juguetes">
        <i data-lucide="gift"></i>
        <span>Juguetes</span>
    </a>
    <a href="<?php echo $rutaBase; ?>MenuLateral/helados.php" class="bottom-nav-item <?php echo ($scriptActual === 'helados.php') ? 'activo' : ''; ?>" title="Helados">
        <i data-lucide="ice-cream-2"></i>
        <span>Helados</span>
    </a>
    <a href="<?php echo $rutaBase; ?>MenuLateral/AllProducts.php" class="bottom-nav-item <?php echo ($scriptActual === 'AllProducts.php') ? 'activo' : ''; ?>" title="Catálogo">
        <i data-lucide="grid"></i>
        <span>Catálogo</span>
    </a>
    <?php if ($esAdmin): ?>
        <a href="<?php echo $rutaBase; ?>dashboard.php" class="bottom-nav-item bottom-nav-admin <?php echo (strpos($uriActual, 'dashboard') !== false || strpos($uriActual, 'inventario') !== false || strpos($uriActual, 'respaldos') !== false) ? 'activo' : ''; ?>" title="Panel Administrador" id="btn-admin-launcher" data-action="toggle-admin-launcher">
            <i data-lucide="shield-check"></i>
            <span>Admin</span>
        </a>
    <?php endif; ?>
</nav>

<?php if ($esAdmin): ?>
    <?php include __DIR__ . '/admin_launcher.php'; ?>
<?php endif; ?>
