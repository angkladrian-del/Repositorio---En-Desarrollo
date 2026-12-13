<?php
// componentes/admin_launcher.php - Lanzador de Administración Táctil (Bottom Sheet) para StockMaster POS
if (basename($_SERVER['PHP_SELF'] ?? '') === basename(__FILE__)) {
    http_response_code(403);
    exit('Acceso directo no permitido.');
}

if (!isset($esAdmin) || !$esAdmin) {
    return;
}

if (!isset($rutaBase) || !is_string($rutaBase) || !preg_match('/^(?:\.\.\/)*$/', $rutaBase)) {
    if (file_exists('componentes/admin_launcher.php')) {
        $rutaBase = '';
    } elseif (file_exists('../componentes/admin_launcher.php')) {
        $rutaBase = '../';
    } else {
        $rutaBase = '../../';
    }
}

$uriActual = strtolower($_SERVER['REQUEST_URI'] ?? '');
?>
<div class="admin-launcher-backdrop" id="admin-launcher-backdrop" aria-hidden="true"></div>

<div class="admin-launcher-sheet" id="admin-launcher-sheet" aria-hidden="true" role="dialog" aria-label="Menú de Administración StockMaster POS">
    <div class="admin-launcher-header">
        <div class="admin-launcher-handle" aria-hidden="true"></div>
        <div class="admin-launcher-title-box">
            <div class="admin-launcher-shield-badge">
                <i data-lucide="shield-check"></i>
            </div>
            <div>
                <h3 class="admin-launcher-title">Administración</h3>
                <p class="admin-launcher-subtitle">Accesos directos del sistema</p>
            </div>
        </div>
        <button type="button" class="admin-launcher-close" id="btn-cerrar-admin-launcher" aria-label="Cerrar panel de administración">&times;</button>
    </div>

    <div class="admin-launcher-grid">
        <a href="<?php echo $rutaBase; ?>dashboard.php" class="admin-launcher-item <?php echo (strpos($uriActual, 'dashboard') !== false) ? 'activo' : ''; ?>">
            <div class="admin-launcher-icon-circle icon-dashboard">
                <i data-lucide="layout-dashboard"></i>
            </div>
            <div class="admin-launcher-item-info">
                <span class="admin-launcher-item-name">Dashboard</span>
                <span class="admin-launcher-item-desc">Métricas y Salud</span>
            </div>
        </a>

        <a href="<?php echo $rutaBase; ?>Inventario/gestion_inventario.php" class="admin-launcher-item <?php echo (strpos($uriActual, 'inventario') !== false && strpos($uriActual, 'config') === false) ? 'activo' : ''; ?>">
            <div class="admin-launcher-icon-circle icon-almacen">
                <i data-lucide="package"></i>
            </div>
            <div class="admin-launcher-item-info">
                <span class="admin-launcher-item-name">Inventario</span>
                <span class="admin-launcher-item-desc">Stock y Kardex</span>
            </div>
        </a>

        <a href="<?php echo $rutaBase; ?>Inventario/config.php" class="admin-launcher-item <?php echo (strpos($uriActual, 'config') !== false) ? 'activo' : ''; ?>">
            <div class="admin-launcher-icon-circle icon-config">
                <i data-lucide="settings"></i>
            </div>
            <div class="admin-launcher-item-info">
                <span class="admin-launcher-item-name">Configuración</span>
                <span class="admin-launcher-item-desc">Cuentas y Ajustes</span>
            </div>
        </a>

        <a href="<?php echo $rutaBase; ?>respaldos/index.php" class="admin-launcher-item <?php echo (strpos($uriActual, 'respaldos') !== false) ? 'activo' : ''; ?>">
            <div class="admin-launcher-icon-circle icon-respaldos">
                <i data-lucide="refresh-cw"></i>
            </div>
            <div class="admin-launcher-item-info">
                <span class="admin-launcher-item-name">Respaldos</span>
                <span class="admin-launcher-item-desc">Sincronización SQL</span>
            </div>
        </a>
    </div>
</div>

<script <?php echo function_exists('atributoNonceCSP') ? atributoNonceCSP() : ''; ?>>
(function () {
    function inicializarAdminLauncher() {
        var btnLauncher = document.getElementById('btn-admin-launcher');
        var sheet = document.getElementById('admin-launcher-sheet');
        var backdrop = document.getElementById('admin-launcher-backdrop');
        var btnCerrar = document.getElementById('btn-cerrar-admin-launcher');
        if (!btnLauncher || !sheet || !backdrop) return;

        function abrirLauncher(e) {
            if (e) e.preventDefault();
            sheet.classList.add('is-visible');
            backdrop.classList.add('is-visible');
            sheet.setAttribute('aria-hidden', 'false');
            backdrop.setAttribute('aria-hidden', 'false');
            if (typeof lucide !== 'undefined') lucide.createIcons();
        }

        function cerrarLauncher(e) {
            if (e && e.preventDefault) e.preventDefault();
            sheet.classList.remove('is-visible');
            backdrop.classList.remove('is-visible');
            sheet.setAttribute('aria-hidden', 'true');
            backdrop.setAttribute('aria-hidden', 'true');
        }

        btnLauncher.addEventListener('click', function (e) {
            var esTactil = (typeof window.esPantallaEscritorio === 'function')
                ? !window.esPantallaEscritorio()
                : window.innerWidth <= 1024;
            if (esTactil) {
                if (sheet.classList.contains('is-visible')) cerrarLauncher(e);
                else abrirLauncher(e);
            }
        });

        if (btnCerrar) btnCerrar.addEventListener('click', cerrarLauncher);
        backdrop.addEventListener('click', cerrarLauncher);
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && sheet.classList.contains('is-visible')) cerrarLauncher(e);
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', inicializarAdminLauncher);
    } else {
        inicializarAdminLauncher();
    }
})();
</script>
