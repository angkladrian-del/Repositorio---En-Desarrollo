<?php
// componentes/cabecera.php - Componente modular de Cabecera Global Enterprise para StockMaster POS.
// Compatible transparentemente con $_SESSION['usuario'] y la estructura de carpetas del proyecto.
if (basename($_SERVER['PHP_SELF'] ?? '') === basename(__FILE__)) {
    http_response_code(403);
    exit('Acceso directo no permitido.');
}

// Iniciar sesión PHP de forma segura
require_once __DIR__ . '/../auth/seguridad.php';
iniciarSesionSegura();

// Determinar dinámicamente la ruta relativa hacia la raíz del proyecto según la ubicación del script actual
if (!isset($rutaBase) || !is_string($rutaBase) || !preg_match('/^(?:\.\.\/)*$/', $rutaBase)) {
    if (file_exists('componentes/cabecera.php')) {
        $rutaBase = ''; // Estamos en la raíz (ej. index.php o dashboard.php)
    } elseif (file_exists('../componentes/cabecera.php')) {
        $rutaBase = '../'; // Estamos en un subdirectorio de 1er nivel (ej. Inventario/, auth/, MenuLateral/, frame/)
    } else {
        $rutaBase = '../../'; // Estamos en un subdirectorio de 2do nivel
    }
}

// Asegurar conexión a MySQL si aún no está disponible en el entorno
if (!isset($conexion) || (is_object($conexion) && $conexion->connect_error)) {
    if (file_exists($rutaBase . 'auth/conexion.php')) {
        @include_once $rutaBase . 'auth/conexion.php';
    }
}

// Determinar rol y permisos del usuario activo
$esAdmin = false;
$esRootActual = false;
$esClienteLogeado = false;
$rolUsuarioActual = 'visitante';
$idUsuarioActual = 0;

if (isset($_SESSION['usuario'])) {
    $rol = strtolower($_SESSION['usuario']['rol'] ?? '');
    $idUsuarioActual = intval($_SESSION['usuario']['id'] ?? $_SESSION['usuario']['id_usuario'] ?? 0);
    if (in_array($rol, ['root', 'superadmin', 'super_admin'])) {
        $esRootActual = true;
        $esAdmin = true;
        $rolUsuarioActual = 'root';
    } elseif ($rol === 'admin') {
        $esAdmin = true;
        $rolUsuarioActual = 'admin';
    } else {
        $esClienteLogeado = true;
        $rolUsuarioActual = 'cliente';
    }
}
?>
<meta name="csrf-token" content="<?php echo htmlspecialchars(obtenerTokenCSRF(), ENT_QUOTES, 'UTF-8'); ?>">
<link rel="stylesheet" href="<?php echo $rutaBase; ?>css/carrito.css?v=<?php echo defined('STOCKMASTER_APP_VERSION') ? STOCKMASTER_APP_VERSION : '3.0.0'; ?>">
<script <?php echo function_exists('atributoNonceCSP') ? atributoNonceCSP() : ''; ?>>window.STOCKMASTER_CSRF = <?php echo json_encode(obtenerTokenCSRF(), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>; window.APP_CSRF = window.STOCKMASTER_CSRF;</script>
<!-- Elemento semántico header de la cabecera fija superior -->
<header class="cabecera-global">
    <!-- Logotipo e Identidad de la Marca con Botón Toggle para ocultar/mostrar Sidebar -->
    <div class="logo-container">
        <!-- Logotipo con enlace a la página de inicio -->
        <h1><a href="<?php echo $rutaBase; ?>index.php" style="display:flex;align-items:center;gap:8px;text-decoration:none;"><img src="<?php echo $rutaBase; ?>Logos/favicon.svg" alt="Logo" style="height:26px;width:26px;vertical-align:middle;border-radius:6px;"><span>StockMaster</span></a></h1>
        <!-- Botón interactivo para colapsar/expandir el menú lateral -->
        <button id="btn-menubarra" class="btn-toggle" aria-label="Alternar menú">
            <img src="<?php echo $rutaBase; ?>icon/barra.svg" alt="Menú" class="icon-menu">
        </button>
    </div>

    <!-- Buscador Global Inteligente con Control de Roles y Límites de Cuenta (GoblaSearch) -->
    <div class="header-search" id="contenedor-buscador-global" data-ruta-base="<?php echo $rutaBase; ?>" data-rol="<?php echo $rolUsuarioActual; ?>">
        <img src="<?php echo $rutaBase; ?>icon/lupa.svg" class="search-icon-img" alt="Buscar" id="icono-lupa-busqueda">
        <input type="search" 
               id="input-busqueda-global" 
               placeholder="<?php 
                   if ($esRootActual) echo 'Buscar productos, costos, inventario o cuentas (Root)...';
                   elseif ($esAdmin) echo 'Buscar productos, existencias, SKU, clientes o módulos...';
                   else echo 'Buscar en catálogo de productos, existencias o marcas...';
               ?>" 
               autocomplete="off" 
               spellcheck="false"
               aria-label="Buscar en todo el catálogo"
               aria-expanded="false"
               aria-controls="dropdown-resultados-busqueda">
        <button type="button" id="btn-limpiar-busqueda" class="btn-clear-search" aria-label="Limpiar búsqueda" title="Limpiar búsqueda" style="display: none;">✕</button>
        
        <!-- Desplegable dinámico flotante de resultados en vivo gestionado por GoblaSearch -->
        <div id="dropdown-resultados-busqueda" class="dropdown-busqueda-global" style="display: none;"></div>
    </div>

    <!-- Contenedor derecho: Carrito E-Commerce, Notificaciones en vivo y Perfil de Usuario -->
    <div class="info-derecha acciones-derecha" style="display: flex; align-items: center; gap: 14px;">
        <button type="button" id="btn-abrir-carrito" class="cart-header-btn" aria-label="Abrir carrito de compras" title="Ver carrito de compras">
            <i data-lucide="shopping-cart" style="width: 16px; height: 16px;"></i>
            <span id="cart-header-badge" class="cart-header-badge is-empty">0</span>
            <span id="cart-header-total" class="cart-header-total">$0.00</span>
        </button>
        
        <!-- Consultas de notificaciones y alertas según perfil -->
        <?php
            // Consultar alertas dinámicas de descuentos y cupones configuradas manualmente
            $alertasDescuentos = [];
            if (isset($conexion) && is_object($conexion) && !$conexion->connect_error) {
                $sqlAlertas = "SELECT * FROM notificaciones_descuentos 
                               WHERE estado = 'activo' 
                               AND (fecha_inicio <= NOW()) 
                               AND (fecha_fin IS NULL OR fecha_fin >= NOW()) 
                               ORDER BY id_alerta DESC";
                $resAlertas = @$conexion->query($sqlAlertas);
                if ($resAlertas && $resAlertas->num_rows > 0) {
                    while ($rowA = $resAlertas->fetch_assoc()) {
                        $alertasDescuentos[] = $rowA;
                    }
                }
            }

            // Consultar alertas dinámicas del sistema para Administradores (Stock y Operaciones)
            $alertasStock = [];
            if ($esAdmin && isset($conexion) && is_object($conexion) && !$conexion->connect_error) {
                // Obtener umbral global de stock configurado (por defecto 5)
                $umbralStock = 5;
                $resConf = @$conexion->query("SELECT valor FROM configuracion_sistema WHERE clave = 'stock_umbral_alerta_automatica' LIMIT 1");
                if ($resConf && $rC = $resConf->fetch_assoc()) {
                    $umbralStock = max(1, intval($rC['valor']));
                }

                // 1. Alertas automáticas de existencias bajas
                $resStock = @$conexion->query("SELECT id_producto, nombre, stock, COALESCE(punto_reorden, $umbralStock) as punto_reorden FROM productos WHERE stock <= COALESCE(punto_reorden, $umbralStock) AND estado = 'activo' ORDER BY stock ASC LIMIT 8");
                if ($resStock && $resStock->num_rows > 0) {
                    while ($st = $resStock->fetch_assoc()) {
                        $reorden = intval($st['punto_reorden']);
                        $stockActual = intval($st['stock']);
                        $alertasStock[] = [
                            'tipo' => 'stock_bajo',
                            'id_producto' => intval($st['id_producto']),
                            'icono' => 'alert-triangle',
                            'color_icono' => '#ef4444',
                            'titulo' => 'Stock Bajo: ' . htmlspecialchars($st['nombre']),
                            'desc' => 'Quedan solo ' . $stockActual . ' pieza' . ($stockActual != 1 ? 's' : '') . ' (mínimo de reorden: ' . $reorden . ').',
                            'tiempo' => 'Alerta Automática de Sistema'
                        ];
                    }
                }

                // 2. Encargos pendientes en el Directorio
                $resEnc = @$conexion->query("SELECT COUNT(*) as total FROM directorio_encargos WHERE estado = 'pendiente'");
                if ($resEnc) {
                    $rowEnc = $resEnc->fetch_assoc();
                    $pendientes = intval($rowEnc['total'] ?? 0);
                    if ($pendientes > 0) {
                        $alertasStock[] = [
                            'tipo' => 'encargos_pendientes',
                            'id_producto' => 0,
                            'icono' => 'clock',
                            'color_icono' => '#f59e0b',
                            'titulo' => 'Encargos Pendientes',
                            'desc' => 'Hay ' . $pendientes . ' encargo' . ($pendientes > 1 ? 's' : '') . ' pendiente' . ($pendientes > 1 ? 's' : '') . ' en el Directorio.',
                            'tiempo' => 'Directorio de Clientes'
                        ];
                    }
                }
            }

            // Cálculo total de alertas visibles según perfil
            $totalAlertas = count($alertasDescuentos) + ($esAdmin ? count($alertasStock) : 0);
        ?>
        <!-- Menú desplegable interactivo de notificaciones -->
        <div class="notif-dropdown-container">
            <div class="notif-bell" title="Centro de Notificaciones">
                <i data-lucide="bell" style="width: 17px; height: 17px; color: var(--color-texto);"></i>
                <?php if ($totalAlertas > 0): ?>
                    <span class="bell-badge"></span>
                <?php endif; ?>
            </div>
            <div class="notif-dropdown-menu">
                <div class="notif-header">
                    <span style="display: flex; align-items: center; gap: 6px;"><i data-lucide="bell" style="width: 15px; height: 15px;"></i>Notificaciones</span>
                    <?php if ($esAdmin): ?>
                        <span class="notif-count-badge"><?php echo $totalAlertas; ?> Alerta<?php echo $totalAlertas != 1 ? 's' : ''; ?></span>
                    <?php endif; ?>
                </div>

                <?php if ($esAdmin): ?>
                    <!-- Separador por pestañas exclusivo para Administradores: Cupones vs Alertas de Stock -->
                    <div class="notif-subtabs">
                        <button type="button" class="notif-subtab-btn active" id="btn-subtab-cupones" data-subtab="cupones">
                            <i data-lucide="ticket" style="width: 13px; height: 13px;"></i> Cupones
                            <span class="notif-subtab-badge"><?php echo count($alertasDescuentos); ?></span>
                        </button>
                        <button type="button" class="notif-subtab-btn is-stock" id="btn-subtab-stock" data-subtab="stock">
                            <i data-lucide="alert-triangle" style="width: 13px; height: 13px;"></i> Stock Automático
                            <span class="notif-subtab-badge"><?php echo count($alertasStock); ?></span>
                        </button>
                    </div>
                <?php endif; ?>

                <!-- PANEL 1: Cupones y Promociones de Descuento (Clientes y Tienda) -->
                <div class="notif-list" id="notif-panel-cupones">
                    <?php if (empty($alertasDescuentos)): ?>
                        <div class="notif-empty-state">
                            <i data-lucide="ticket"></i>
                            <p>No hay cupones o promociones activas por el momento.</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($alertasDescuentos as $ad): 
                            $iconName = 'package';
                            $iconColor = 'var(--accent)';
                            $badgePill = '';
                            
                            if ($ad['tipo'] === 'nuevo_cliente') {
                                $iconName = 'gift';
                                $iconColor = '#10b981';
                                $badgePill = '<span class="notif-pill pill-nuevo">Nuevo Cliente</span>';
                            } elseif ($ad['tipo'] === 'cupon_cuenta') {
                                $iconName = 'ticket';
                                $iconColor = '#8b5cf6';
                                $badgePill = '<span class="notif-pill pill-cuenta">1 por cuenta</span>';
                            } else {
                                $badgePill = '<span class="notif-pill pill-promo">Promoción</span>';
                            }
                        ?>
                            <div class="notif-item">
                                <div class="notif-icon"><i data-lucide="<?php echo $iconName; ?>" style="width: 16px; height: 16px; color: <?php echo $iconColor; ?>;"></i></div>
                                <div class="notif-content">
                                    <div class="notif-title" style="display: flex; align-items: center; flex-wrap: wrap;">
                                        <?php echo htmlspecialchars($ad['titulo']); ?>
                                        <?php echo $badgePill; ?>
                                    </div>
                                    <div class="notif-desc"><?php echo htmlspecialchars($ad['mensaje']); ?></div>
                                    
                                    <?php if (!empty($ad['codigo_cupon'])): ?>
                                        <div class="notif-coupon-box">
                                            <span class="notif-coupon-code">CUPÓN: <?php echo htmlspecialchars($ad['codigo_cupon']); ?></span>
                                            <button type="button" class="btn-copy-coupon"
                                                    data-copy-cupon="<?php echo htmlspecialchars($ad['codigo_cupon'], ENT_QUOTES, 'UTF-8'); ?>"
                                                    title="Copiar cupón">
                                                <i data-lucide="copy" style="width: 12px; height: 12px;"></i>
                                            </button>
                                        </div>
                                    <?php endif; ?>

                                    <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 4px;">
                                        <span class="notif-time">
                                            <?php 
                                                if ($ad['solo_por_cuenta']) {
                                                    echo 'Solo aplica 1 vez por cuenta';
                                                } elseif ($ad['solo_nuevos_clientes']) {
                                                    echo 'Aplica en primera compra';
                                                } else {
                                                    echo 'Promoción activa en tienda';
                                                }
                                            ?>
                                        </span>
                                        <?php if (!empty($ad['fecha_fin'])): ?>
                                            <span style="font-size: 10px; color: var(--color-texto-suave); opacity: 0.8;">Vence: <?php echo date('d/m/Y', strtotime($ad['fecha_fin'])); ?></span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <?php if ($esAdmin): ?>
                    <!-- PANEL 2: Alertas Automáticas de Existencias de Stock (Exclusivo Administradores) -->
                    <div class="notif-list" id="notif-panel-stock" style="display: none;">
                        <?php if (empty($alertasStock)): ?>
                            <div class="notif-empty-state">
                                <i data-lucide="check-circle-2" style="color: #10b981;"></i>
                                <p>Inventario al 100%. No hay alertas automáticas de existencias.</p>
                            </div>
                        <?php else: ?>
                            <?php foreach ($alertasStock as $astk): ?>
                                <div class="notif-item" data-nav-url="<?php echo htmlspecialchars($rutaBase . 'Inventario/gestion_inventario.php', ENT_QUOTES, 'UTF-8'); ?>">
                                    <div class="notif-icon"><i data-lucide="<?php echo $astk['icono']; ?>" style="width: 16px; height: 16px; color: <?php echo $astk['color_icono']; ?>;"></i></div>
                                    <div class="notif-content">
                                        <div class="notif-title" style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap;">
                                            <span><?php echo htmlspecialchars($astk['titulo']); ?></span>
                                            <span style="background: rgba(239,68,68,0.12); color: #ef4444; font-size: 10px; font-weight: 700; padding: 1px 6px; border-radius: 4px;">Automática</span>
                                        </div>
                                        <div class="notif-desc"><?php echo htmlspecialchars($astk['desc']); ?></div>
                                        <span class="notif-time"><?php echo htmlspecialchars($astk['tiempo']); ?></span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <!-- Footer del Dropdown con acceso según la pestaña activa -->
                    <div class="notif-footer" id="notif-ftr-cupones">
                        <a href="<?php echo $rutaBase; ?>Inventario/notificaciones.php?tab=alertas" style="display: inline-flex; align-items: center; gap: 5px; font-weight: 600;">
                            <i data-lucide="settings" style="width: 12px; height: 12px;"></i> Configurar Cupones y Descuentos
                        </a>
                    </div>
                    <div class="notif-footer" id="notif-ftr-stock" style="display: none;">
                        <a href="<?php echo $rutaBase; ?>Inventario/notificaciones.php?tab=stock" style="display: inline-flex; align-items: center; gap: 5px; font-weight: 600; color: #ef4444;">
                            <i data-lucide="alert-triangle" style="width: 12px; height: 12px;"></i> Gestionar Alertas de Stock
                        </a>
                    </div>

                    <script <?php echo function_exists('atributoNonceCSP') ? atributoNonceCSP() : ''; ?>>
                        function cambiarSubtabNotif(tipo) {
                            var btnC = document.getElementById('btn-subtab-cupones');
                            var btnS = document.getElementById('btn-subtab-stock');
                            var pnlC = document.getElementById('notif-panel-cupones');
                            var pnlS = document.getElementById('notif-panel-stock');
                            var ftrC = document.getElementById('notif-ftr-cupones');
                            var ftrS = document.getElementById('notif-ftr-stock');

                            if (tipo === 'stock') {
                                if (btnC) btnC.classList.remove('active');
                                if (btnS) btnS.classList.add('active');
                                if (pnlC) pnlC.style.display = 'none';
                                if (pnlS) pnlS.style.display = 'block';
                                if (ftrC) ftrC.style.display = 'none';
                                if (ftrS) ftrS.style.display = 'block';
                            } else {
                                if (btnS) btnS.classList.remove('active');
                                if (btnC) btnC.classList.add('active');
                                if (pnlS) pnlS.style.display = 'none';
                                if (pnlC) pnlC.style.display = 'block';
                                if (ftrS) ftrS.style.display = 'none';
                                if (ftrC) ftrC.style.display = 'block';
                            }
                            if (typeof lucide !== 'undefined') lucide.createIcons();
                        }
                    </script>
                <?php endif; ?>
            </div>
        </div>

        <?php if (isset($_SESSION['usuario'])): 
            $nombreUsuario = htmlspecialchars($_SESSION['usuario']['nombre']);
            $rolUsuario = htmlspecialchars($_SESSION['usuario']['rol']);
            $iniciales = strtoupper(substr($nombreUsuario, 0, 2));
        ?>
            <!-- Bloque de Usuario Autenticado con Menú Desplegable Flotante -->
            <div class="user-dropdown-container">
                <div class="user-dropdown-trigger">
                    <div class="user-avatar"><?php echo $iniciales; ?></div>
                    <div class="user-info-text">
                        <span class="user-name"><?php echo $nombreUsuario; ?></span>
                        <span class="user-role-badge"><?php 
                            $r = strtolower($rolUsuario ?? '');
                            if ($r === 'root') echo 'Super Administrador';
                            elseif ($r === 'admin') echo 'Administrador';
                            else echo 'Cliente';
                        ?></span>
                    </div>
                    <span style="font-size: 10px; color: var(--color-texto-suave);">▼</span>
                </div>
                <div class="user-dropdown-menu">
                    <!-- Enlace directo al perfil del usuario autenticado -->
                    <a href="<?php echo $rutaBase; ?>accounts/profile.php" class="user-dropdown-item"><i data-lucide="user" style="width: 14px; height: 14px;"></i> Mi Perfil</a>
                    <?php if (in_array(strtolower($rolUsuario ?? ''), ['admin', 'root'])): ?>
                        <!-- Enlaces de administración para usuarios autorizados -->
                        <a href="<?php echo $rutaBase; ?>dashboard.php" class="user-dropdown-item"><i data-lucide="bar-chart-3" style="width: 14px; height: 14px;"></i> Dashboard</a>
                        <a href="<?php echo $rutaBase; ?>Inventario/gestion_inventario.php" class="user-dropdown-item"><i data-lucide="package" style="width: 14px; height: 14px;"></i> Gestión de Inventario</a>
                        <a href="<?php echo $rutaBase; ?>Inventario/config.php" class="user-dropdown-item"><i data-lucide="settings" style="width: 14px; height: 14px;"></i> Configuración del Sistema</a>
                    <?php endif; ?>
                    <!-- Enlace hacia el catálogo general de productos -->
                    <a href="<?php echo $rutaBase; ?>MenuLateral/AllProducts.php" class="user-dropdown-item"><i data-lucide="grid" style="width: 14px; height: 14px;"></i> Catálogo</a>
                    <div class="user-dropdown-divider"></div>
                    <!-- Opción para cerrar sesión de manera segura -->
                    <a href="<?php echo $rutaBase; ?>auth/cerrar_sesion.php" class="user-dropdown-item" style="color: #ef4444;"><i data-lucide="log-out" style="width: 14px; height: 14px;"></i> Cerrar Sesión</a>
                </div>
            </div>
        <?php else: ?>
            <!-- Botones de Acción para Visitantes No Autenticados -->
            <a href="<?php echo $rutaBase; ?>auth/acceso.php" class="btn-primario">Iniciar Sesión</a>
            <a href="<?php echo $rutaBase; ?>auth/acceso.php?action=register" class="btn-secundario">Registrarse</a>
        <?php endif; ?>

    </div>
</header>
<!-- Drawer Lateral Nativo del Carrito E-Commerce (Zero-CDN / CSP Strict) -->
<dialog id="stockmaster-cart-drawer" aria-label="Carrito de compras">
    <div class="cart-drawer-header">
        <h2 class="cart-drawer-title">
            <i data-lucide="shopping-bag" style="width: 18px; height: 18px;"></i>
            Mi Carrito
        </h2>
        <button type="button" id="btn-cerrar-carrito" class="cart-drawer-close" aria-label="Cerrar carrito">&times;</button>
    </div>
    <div class="cart-drawer-notice">
        <i data-lucide="sparkles" style="width: 15px; height: 15px; color: #10b981; flex-shrink: 0;"></i>
        <span>Usa los cupones <strong>BIENVENIDA10</strong> y <strong>AHORRO15</strong> al finalizar.</span>
    </div>
    <div id="cart-drawer-body" class="cart-drawer-body"></div>
    <div class="cart-drawer-footer">
        <div class="cart-total-row">
            <span>Subtotal estimado</span>
            <span id="cart-drawer-subtotal">$0.00 MXN</span>
        </div>
        <a id="btn-ir-checkout" href="<?php echo $rutaBase; ?>tienda/checkout.php" class="btn-cart-checkout">
            Ir a Finalizar Pedido &rarr;
        </a>
        <button type="button" id="btn-vaciar-carrito" class="btn-cart-clear">Vaciar carrito</button>
    </div>
</dialog>
<!-- Inicialización garantizada de íconos Lucide para cabecera y sidebar modular -->
<script <?php echo function_exists('atributoNonceCSP') ? atributoNonceCSP() : ''; ?>>
(function() {
    function activarIconos() {
        if (typeof lucide !== 'undefined') {
            lucide.createIcons();
        }
    }
    if (typeof lucide === 'undefined') {
        var scriptLucide = document.createElement('script');
        scriptLucide.src = '<?php echo htmlspecialchars($rutaBase, ENT_QUOTES, 'UTF-8'); ?>js/vendor/lucide.min.js?v=0.469.0';
        scriptLucide.onload = activarIconos;
        document.head.appendChild(scriptLucide);
    } else {
        activarIconos();
    }
})();
</script>
<!-- Variables de configuración globales para el Buscador GoblaSearch y controladores modulares -->
<script <?php echo function_exists('atributoNonceCSP') ? atributoNonceCSP() : ''; ?>>
window.STOCKMASTER_BASE_PATH = "<?php echo $rutaBase; ?>";
window.STOCKMASTER_USER_ROLE = "<?php echo $rolUsuarioActual; ?>";
</script>
<!-- Controlador modular de cabecera (dropdowns, toggle menú, GoblaSearch, etc.) -->
<script src="<?php echo $rutaBase; ?>js/app-header.js?v=<?php echo defined('STOCKMASTER_APP_VERSION') ? STOCKMASTER_APP_VERSION : '3.0.0'; ?>"></script>
<!-- Controlador E-Commerce del Carrito Slide-Over -->
<script src="<?php echo $rutaBase; ?>js/carrito.js?v=<?php echo defined('STOCKMASTER_APP_VERSION') ? STOCKMASTER_APP_VERSION : '3.0.0'; ?>"></script>
<!-- Inclusión del rastreador silencioso de auditoría y eventos de usuario -->
<script src="<?php echo $rutaBase; ?>js/activity-logger.js?v=<?php echo defined('STOCKMASTER_APP_VERSION') ? STOCKMASTER_APP_VERSION : '3.0.0'; ?>"></script>

