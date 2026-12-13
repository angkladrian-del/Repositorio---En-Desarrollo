<?php
// index.php - Página de Inicio Principal (Vitrina Pública) de StockMaster POS.
// Muestra las promociones destacadas en tiempo real, acceso rápido a los productos más vendidos,
// widgets de contacto y permite reordenar productos a los administradores.

// Paso 1: Iniciar sesión PHP de forma segura
require_once __DIR__ . '/auth/seguridad.php';
iniciarSesionSegura();

// Paso 2: Verificar si el usuario autenticado tiene el rol de administrador
$esAdmin = (isset($_SESSION['usuario']) && in_array(strtolower($_SESSION['usuario']['rol'] ?? ''), ['admin', 'root', 'superadmin', 'super_admin']));

// Paso 3: Consultar las promociones destacadas ACTIVAS Y NO EXPIRADAS desde MySQL
$promociones = [];
$productosMasVendidos = [];

@include_once __DIR__ . '/auth/conexion.php';
if (isset($conexion) && !$conexion->connect_error) {
    // Consulta de Promociones Vigentes
    $sqlPromos = "SELECT p.*, prod.nombre as nombre_catalogo, prod.categoria as categoria_prod, prod.stock as stock_prod, prod.imagen as imagen_prod
                  FROM promociones p
                  LEFT JOIN productos prod ON p.id_producto = prod.id_producto
                  WHERE p.activo = 1 
                    AND p.fecha_inicio <= NOW() 
                    AND (p.fecha_fin IS NULL OR p.fecha_fin >= NOW())
                  ORDER BY p.orden ASC, p.id_promocion DESC";
    $resPromos = @$conexion->query($sqlPromos);
    if ($resPromos && $resPromos->num_rows > 0) {
        while ($promo = $resPromos->fetch_assoc()) {
            $promociones[] = $promo;
        }
    }

    // Consulta de Acceso Rápido: Productos Más Vendidos (Kardex salidas + catálogo)
    $sqlMasVendidos = "SELECT p.id_producto, p.nombre, p.precio, p.imagen, p.categoria, p.departamento, p.stock,
                              COALESCE(SUM(k.cantidad), 0) as total_vendido
                       FROM productos p
                       LEFT JOIN kardex_movimientos k ON p.id_producto = k.id_producto AND k.tipo_movimiento = 'salida'
                       WHERE p.estado = 'activo'
                       GROUP BY p.id_producto
                       ORDER BY total_vendido DESC, p.stock DESC
                       LIMIT 6";
    $resMV = @$conexion->query($sqlMasVendidos);
    if ($resMV && $resMV->num_rows > 0) {
        while ($mv = $resMV->fetch_assoc()) {
            $productosMasVendidos[] = $mv;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es-mx">
<head>
    <!-- Metadatos de codificación de caracteres y vista adaptativa -->
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>StockMaster POS - Inicio y Promociones</title>
    <!-- Tipografía Moderna Plus Jakarta Sans -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <!-- Hoja de estilos principal con control de versión dinámica -->
    <?php $archivosCss = ['styles', 'app-enterprise']; include __DIR__ . '/componentes/cargador_css.php'; ?>
    <!-- Estilos modulares Enterprise -->
    <!-- Librería externa de íconos vectoriales Lucide -->
    <script src="js/vendor/lucide.min.js?v=0.469.0" integrity="sha384-hJnF5AwidE18GSWTAGHv3ByzzvfNZ1Tcx5y1UUV3WkauuMCEzBJBMSwSt/PUPXnM"></script>
    <!-- Controlador JavaScript de la cabecera interactiva -->
    <script src="js/app-header.js?v=<?php echo defined('STOCKMASTER_APP_VERSION') ? STOCKMASTER_APP_VERSION : '3.0.0'; ?>" defer></script>
</head>
<body>
    <!-- Inclusión del componente modular de Cabecera Global -->
    <?php include 'componentes/cabecera.php'; ?>

    <!-- Layout principal: barra lateral fija y área de contenido -->
    <div class="layout-inferior">
        <!-- Inclusión del componente modular del Menú Lateral (Sidebar) -->
        <?php include 'componentes/sidebar.php'; ?>

        <!-- Área principal de contenido para la página de inicio -->
        <main class="area-trabajo">
            <!-- Hero Vitrina Principal Enterprise -->
            <section class="hero-vitrina">
                <div class="hero-header-top">
                    <div class="hero-badge">
                        <span class="badge-pulse"></span>
                        <span>⚡ ENTERPRISE ERP &amp; E-COMMERCE SHOWCASE 2026</span>
                    </div>
                    <div style="font-size: 12.5px; color: #93c5fd; font-weight: 600;">
                        PHP 8.3 • Zero-CDN CSP Strict • 2FA TOTP • AES-256-GCM • Checkout Simulado
                    </div>
                </div>
                
                <h1 class="hero-title">Plataforma Enterprise de E-Commerce, Inventario &amp; Ciberseguridad</h1>
                <p class="hero-subtitle">
                    Arquitectura full-stack en PHP 8.3 y MySQL/TiDB Cloud con Auto-Failover TLS, carrito interactivo con cupones apilables, nota digital con código QR SVG, webhook HMAC-SHA256 fail-closed, 2FA TOTP, cifrado PII AES-256-GCM y respaldos WORM.
                </p>

                <div class="hero-pills">
                    <span class="hero-pill-item"><i data-lucide="shopping-cart"></i> Carrito &amp; Checkout Demo</span>
                    <span class="hero-pill-item"><i data-lucide="boxes"></i> Kardex &amp; Multi-Sucursal</span>
                    <span class="hero-pill-item"><i data-lucide="qr-code"></i> Nota Digital con QR SVG</span>
                    <span class="hero-pill-item"><i data-lucide="shield-check"></i> OWASP 2025 &amp; PCI 4.0.1</span>
                    <span class="hero-pill-item"><i data-lucide="lock"></i> 2FA TOTP &amp; AES-256-GCM</span>
                </div>

                <div class="hero-cta-group">
                    <a href="MenuLateral/papeleria.php" class="btn-hero-primary">
                        <i data-lucide="shopping-bag"></i> Explorar Catálogo y Comprar
                    </a>
                    <a href="tienda/checkout.php" class="btn-hero-secondary">
                        <i data-lucide="receipt"></i> Ver Checkout Interactivo
                    </a>
                </div>
            </section>

            <!-- Contenedor interior de promociones -->
            <div class="contenido" style="padding-top: 0;">
                <!-- Encabezado de sección con título y controles de reordenamiento -->
                <div class="header-seccion" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px; flex-wrap: wrap; gap: 10px;">
                    <div>
                        <h2 style="display: flex; align-items: center; gap: 8px; margin: 0; font-size: 20px; font-weight: 800;">
                            <i data-lucide="sparkles" style="color: var(--accent); width: 22px; height: 22px;"></i> Promociones Destacadas
                        </h2>
                        <p style="margin: 4px 0 0; font-size: 13px; color: var(--color-texto-suave);">
                            Ofertas exclusivas de temporada con precios especiales por tiempo limitado.
                        </p>
                    </div>
                    <div class="controles-vista" style="display: flex; align-items: center; gap: 8px;">
                        <?php if ($esAdmin): ?>
                            <!-- Botón exclusivo para administradores para activar el reordenamiento Drag & Drop -->
                            <button id="btn-toggle-reordenar" class="btn-reordenar">⇅ Activar Reordenar</button>
                            <a href="Inventario/promos.php" class="btn-reordenar" style="text-decoration: none; display: inline-flex; align-items: center; gap: 4px;">
                                <i data-lucide="settings" style="width: 14px; height: 14px;"></i> Gestionar Promos
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
    
                <!-- Contenedor Grid reordenable de promociones interactivas -->
                <div class="grid-promociones-vitrina products" id="grid-promociones">
                    <?php if (!empty($promociones)): ?>
                        <!-- Renderizar promociones dinámicas activas con precios y ahorro -->
                        <?php foreach ($promociones as $promo): 
                            $pctAhorro = round($promo['descuento_porcentaje'] ?? 0);
                            $precioOrig = floatval($promo['precio_original'] ?? 0);
                            $precioProm = floatval($promo['precio_promocional'] ?? ($precioOrig * (1 - ($pctAhorro / 100))));
                            $fFin = !empty($promo['fecha_fin']) ? htmlspecialchars($promo['fecha_fin']) : '';
                            $imgPromo = !empty($promo['imagen']) ? $promo['imagen'] : (!empty($promo['imagen_prod']) ? $promo['imagen_prod'] : 'Pictures/placeholder.svg');
                            $catPromo = !empty($promo['categoria_prod']) ? $promo['categoria_prod'] : 'Promoción Especial';
                        ?>
                            <div class="card card-promocional-interactiva" 
                                 data-id="<?php echo htmlspecialchars($promo['id_producto']); ?>"
                                 data-promo-id="<?php echo $promo['id_promocion']; ?>"
                                 data-titulo="<?php echo htmlspecialchars($promo['titulo']); ?>"
                                 data-desc="<?php echo htmlspecialchars($promo['descripcion'] ?? ''); ?>"
                                 data-precio-orig="<?php echo number_format($precioOrig, 2); ?>"
                                 data-precio-promo="<?php echo number_format($precioProm, 2); ?>"
                                 data-ahorro="<?php echo $pctAhorro; ?>"
                                 data-imagen="<?php echo htmlspecialchars($imgPromo); ?>"
                                 data-vence="<?php echo $fFin; ?>"
                                 data-limite="<?php echo intval($promo['limite_por_cuenta']); ?>"
                                 data-promo-modal="1"
                                 title="Haz clic para ver los detalles de esta promoción">
                                
                                <?php if ($pctAhorro > 0): ?>
                                     <span class="badge-ahorro">-<?php echo $pctAhorro; ?>% OFF</span>
                                <?php endif; ?>

                                <div class="img-placeholder">
                                    <img src="<?php echo htmlspecialchars($imgPromo, ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars($promo['titulo'], ENT_QUOTES, 'UTF-8'); ?>" data-fallback-img="Pictures/placeholder.svg">
                                </div>
                                <div class="card-info">
                                    <span class="promo-categoria"><?php echo htmlspecialchars($catPromo); ?></span>
                                    <h3><?php echo htmlspecialchars($promo['titulo']); ?></h3>
                                    <p><?php echo htmlspecialchars($promo['descripcion'] ?? 'Oferta especial por tiempo limitado.'); ?></p>
                                    
                                    <div class="promo-precios-box">
                                        <div class="promo-precios-val">
                                            <?php if ($precioOrig > $precioProm): ?>
                                                <span class="precio-tachado">$<?php echo number_format($precioOrig, 2); ?></span>
                                            <?php endif; ?>
                                            <span class="precio-promocional">$<?php echo number_format($precioProm, 2); ?></span>
                                        </div>
                                        <?php if ($precioOrig > $precioProm): ?>
                                            <span class="promo-ahorro-pill">Ahorras $<?php echo number_format($precioOrig - $precioProm, 2); ?></span>
                                        <?php endif; ?>
                                    </div>

                                    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                                        <button type="button" class="btn-ver-oferta" style="flex: 1;">
                                            <i data-lucide="tag" style="width: 14px; height: 14px;"></i> Ver Oferta
                                        </button>
                                        <button type="button" class="btn-ver-oferta" style="flex: 1; background: #10b981;"
                                                data-add-cart="<?php echo intval($promo['id_producto']); ?>"
                                                data-id="<?php echo intval($promo['id_producto']); ?>"
                                                data-nombre="<?php echo htmlspecialchars($promo['nombre_catalogo'] ?? $promo['titulo'], ENT_QUOTES, 'UTF-8'); ?>"
                                                data-precio="<?php echo number_format($precioProm, 2, '.', ''); ?>"
                                                data-stock="<?php echo max(1, intval($promo['stock_prod'] ?? 20)); ?>"
                                                data-imagen="<?php echo htmlspecialchars($imgPromo, ENT_QUOTES, 'UTF-8'); ?>">
                                            <i data-lucide="shopping-cart" style="width: 14px; height: 14px;"></i> Agregar
                                        </button>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <!-- Fallback amigable si no hay promociones activas -->
                        <div style="grid-column: 1 / -1; text-align: center; padding: 40px; background: var(--fondo-tarjeta); border: 1.5px dashed var(--color-borde); border-radius: 16px;">
                            <i data-lucide="tag" style="width: 40px; height: 40px; color: var(--color-texto-suave); margin-bottom: 10px;"></i>
                            <h3 style="color: var(--color-texto); margin: 0 0 6px;">Pronto tendremos nuevas promociones</h3>
                            <p style="color: var(--color-texto-suave); margin: 0; font-size: 13.5px;">Estamos preparando ofertas especiales para ti. ¡Vuelve pronto!</p>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- ══════════════════════════════════════════════════════════════════
                     SECCIÓN: ACCESO RÁPIDO A PRODUCTOS MÁS VENDIDOS
                     ══════════════════════════════════════════════════════════════════ -->
                <div class="header-seccion" style="display: flex; justify-content: space-between; align-items: center; margin-top: 48px; margin-bottom: 18px; flex-wrap: wrap; gap: 10px;">
                    <div>
                        <h2 style="display: flex; align-items: center; gap: 8px; margin: 0; font-size: 20px; font-weight: 800;">
                            🔥 Lo más vendido
                        </h2>
                        <p style="margin: 4px 0 0; font-size: 13px; color: var(--color-texto-suave);">
                            Los artículos con mayor demanda y preferencia por nuestros clientes.
                        </p>
                    </div>
                </div>

                <!-- Grilla de Acceso Rápido a Más Vendidos -->
                <div class="grid-mas-vendidos" id="contenedor-mas-vendidos">
                    <?php if (!empty($productosMasVendidos)): ?>
                        <?php $ranking = 1; foreach ($productosMasVendidos as $mvProd): 
                            $imgMV = !empty($mvProd['imagen']) ? $mvProd['imagen'] : 'Pictures/placeholder.svg';
                            $cantVendida = intval($mvProd['total_vendido']);
                            $stockProd = intval($mvProd['stock']);
                        ?>
                            <div class="card-mas-vendido"
                                 data-nav-url="MenuLateral/AllProducts.php?buscar=<?php echo urlencode($mvProd['nombre']); ?>"
                                 title="Ver <?php echo htmlspecialchars($mvProd['nombre'], ENT_QUOTES, 'UTF-8'); ?> en el catálogo"
                                 role="button"
                                 tabindex="0">
                                <span class="badge-mas-vendido-rank">
                                    <i data-lucide="flame" style="width: 12px; height: 12px;"></i> #<?php echo $ranking++; ?> Más Vendido
                                </span>
                                <div class="card-mas-vendido-img">
                                    <img src="<?php echo htmlspecialchars($imgMV, ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars($mvProd['nombre'], ENT_QUOTES, 'UTF-8'); ?>" data-fallback-img="Pictures/placeholder.svg">
                                </div>
                                <div class="card-mas-vendido-body">
                                    <span class="card-mas-vendido-cat"><?php echo htmlspecialchars($mvProd['categoria'] ?? 'General'); ?></span>
                                    <div class="card-mas-vendido-title"><?php echo htmlspecialchars($mvProd['nombre']); ?></div>
                                    <div class="card-mas-vendido-precio-row">
                                        <span class="card-mas-vendido-precio">$<?php echo number_format($mvProd['precio'], 2); ?></span>
                                        <span class="card-mas-vendido-stock <?php echo ($stockProd < 10 ? 'stock-bajo' : ''); ?>">
                                            <i data-lucide="box" style="width: 12px; height: 12px;"></i> <?php echo $stockProd; ?> en stock
                                        </span>
                                    </div>
                                    <div style="margin-top: 10px;">
                                        <button type="button" class="btn-ver-oferta" style="width: 100%; background: #2563eb;"
                                                data-add-cart="<?php echo intval($mvProd['id_producto']); ?>"
                                                data-id="<?php echo intval($mvProd['id_producto']); ?>"
                                                data-nombre="<?php echo htmlspecialchars($mvProd['nombre'], ENT_QUOTES, 'UTF-8'); ?>"
                                                data-precio="<?php echo number_format(floatval($mvProd['precio']), 2, '.', ''); ?>"
                                                data-stock="<?php echo max(1, $stockProd); ?>"
                                                data-imagen="<?php echo htmlspecialchars($imgMV, ENT_QUOTES, 'UTF-8'); ?>">
                                            <i data-lucide="shopping-cart" style="width: 14px; height: 14px;"></i> Agregar al carrito
                                        </button>
                                    </div>
                                    <?php if ($esAdmin && $cantVendida > 0): ?>
                                        <div class="card-mas-vendido-footer">
                                            <span class="card-mas-vendido-ventas" title="Unidades vendidas históricas (Solo Administrador)">
                                                <i data-lucide="check-circle" style="width: 12px; height: 12px;"></i> <?php echo $cantVendida; ?> ventas
                                            </span>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div style="grid-column: 1 / -1; text-align: center; padding: 28px; color: var(--color-texto-suave);">
                            <em>No hay productos registrados en el ranking en este momento.</em>
                        </div>
                    <?php endif; ?>
                </div>

            </div>
        </main>
    </div>

    <!-- ══════════════════════════════════════════════════════════════════
         MODAL PÚBLICO INTERACTIVO DE DETALLE DE PROMOCIÓN
         ══════════════════════════════════════════════════════════════════ -->
    <div id="modal-promo-publica" class="modal-promo-publica" data-close-promo-overlay="1">
        <div class="modal-promo-publica-box" data-stop-prop="1">
            <div class="modal-promo-banner-header">
                <button type="button" class="modal-promo-close-btn" data-close-promo-btn="1">&times;</button>
                <span class="modal-promo-banner-badge" id="modal-promo-badge">-20% DESCUENTO</span>
                <h3 id="modal-promo-titulo" style="margin: 0; font-size: 19px; line-height: 1.2;">Título de Promoción</h3>
                <p id="modal-promo-sub" style="margin: 4px 0 0; font-size: 13px; opacity: 0.9;">Oferta exclusiva</p>
            </div>

            <div class="modal-promo-content">
                <div class="modal-promo-img-preview">
                    <img id="modal-promo-img" src="Pictures/placeholder.svg" alt="Producto">
                </div>

                <div class="modal-promo-price-card">
                    <div>
                        <div style="font-size: 11px; color: var(--color-texto-suave); text-decoration: line-through;" id="modal-promo-orig-box">
                            Precio habitual: <span id="modal-promo-precio-orig">$0.00</span>
                        </div>
                        <div style="font-size: 24px; font-weight: 900; color: #10b981;" id="modal-promo-precio-promo">
                            $0.00
                        </div>
                    </div>
                    <div style="text-align: right;">
                        <span class="modal-promo-savings" id="modal-promo-ahorro-txt">¡Ahorras un 20%!</span>
                        <div class="modal-promo-vigencia-pill" id="modal-promo-vigencia" style="margin-top: 4px;">
                            <i data-lucide="clock" style="width: 12px; height: 12px;"></i> Por tiempo limitado
                        </div>
                    </div>
                </div>

                <div id="modal-promo-limite-aviso" style="display: none; font-size: 12px; background: rgba(23, 83, 145, 0.08); padding: 8px 12px; border-radius: 8px; border: 1px solid var(--color-borde); color: var(--color-texto);">
                    👤 <strong>Promoción Especial:</strong> Válida para una sola compra por cuenta de cliente.
                </div>

                <div style="display: flex; gap: 10px; margin-top: 8px;">
                    <a id="modal-promo-btn-wa" href="#" target="_blank" rel="noopener noreferrer" class="btn-primario" style="flex: 1; text-align: center; text-decoration: none; padding: 11px; font-size: 13px; font-weight: 700; background-color: #25D366; border-color: #25D366; color: #ffffff !important; display: inline-flex; align-items: center; justify-content: center; gap: 8px;">
                        <img src="icon/whattsapp.svg" alt="WhatsApp" style="width: 16px; height: 16px; filter: brightness(0) invert(1);"> Apartar / Pedir por WhatsApp
                    </a>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Script JavaScript principal de interactividad de la tienda -->
    <script src="js/script.js?v=<?php echo defined('STOCKMASTER_APP_VERSION') ? STOCKMASTER_APP_VERSION : '3.0.0'; ?>"></script>

    <!-- Controlador JavaScript para el Modal de Promociones de Portada -->
    <script <?php echo function_exists('atributoNonceCSP') ? atributoNonceCSP() : ''; ?>>
        function abrirModalPromoPublica(card) {
            const titulo = card.getAttribute('data-titulo') || '';
            const desc = card.getAttribute('data-desc') || '';
            const pOrig = card.getAttribute('data-precio-orig') || '0.00';
            const pPromo = card.getAttribute('data-precio-promo') || '0.00';
            const ahorro = card.getAttribute('data-ahorro') || '0';
            const imagen = card.getAttribute('data-imagen') || 'Pictures/placeholder.svg';
            const limite = parseInt(card.getAttribute('data-limite') || '0');
            const vence = card.getAttribute('data-vence') || '';

            document.getElementById('modal-promo-titulo').textContent = titulo;
            document.getElementById('modal-promo-sub').textContent = desc || 'Aprovecha este precio especial directo en tienda o apartando en línea.';
            document.getElementById('modal-promo-badge').textContent = `-${ahorro}% DESCUENTO`;
            document.getElementById('modal-promo-precio-orig').textContent = `$${pOrig}`;
            document.getElementById('modal-promo-precio-promo').textContent = `$${pPromo}`;
            document.getElementById('modal-promo-ahorro-txt').textContent = `¡Ahorras un ${ahorro}%!`;
            document.getElementById('modal-promo-img').src = imagen;

            // Límite por cuenta
            const limiteAviso = document.getElementById('modal-promo-limite-aviso');
            if (limiteAviso) {
                limiteAviso.style.display = (limite === 1) ? 'block' : 'none';
            }

            // Vigencia
            const vigenciaEl = document.getElementById('modal-promo-vigencia');
            if (vigenciaEl) {
                if (vence) {
                    vigenciaEl.innerHTML = `<i data-lucide="clock" style="width: 12px; height: 12px;"></i> Vence: ${vence.substring(0, 10)}`;
                } else {
                    vigenciaEl.innerHTML = `<i data-lucide="check" style="width: 12px; height: 12px;"></i> Hasta agotar existencias`;
                }
            }

            // Enlace de WhatsApp con mensaje personalizado
            const btnWa = document.getElementById('modal-promo-btn-wa');
            if (btnWa) {
                const msg = encodeURIComponent(`¡Hola! Me interesa la promoción de *${titulo}* a precio especial de *$${pPromo}* vista en el catálogo. ¿Tienen disponible para apartar?`);
                btnWa.href = `https://wa.me/?text=${msg}`;
            }

            const modal = document.getElementById('modal-promo-publica');
            if (modal) {
                modal.style.display = 'flex';
                if (typeof lucide !== 'undefined' && lucide.createIcons) lucide.createIcons();
            }
        }

        function cerrarModalPromoPublica(event) {
            const modal = document.getElementById('modal-promo-publica');
            if (modal && event.target === modal) {
                modal.style.display = 'none';
            }
        }

        function cerrarModalPromoPublicaDirecto() {
            const modal = document.getElementById('modal-promo-publica');
            if (modal) modal.style.display = 'none';
        }

        document.addEventListener('click', (e) => {
            if (e.target.closest('[data-add-cart]')) return;
            const promoCard = e.target.closest('[data-promo-modal="1"]');
            if (promoCard) {
                abrirModalPromoPublica(promoCard);
                return;
            }
            if (e.target.closest('[data-close-promo-btn="1"]')) {
                cerrarModalPromoPublicaDirecto();
                return;
            }
            if (e.target && e.target.dataset && e.target.dataset.closePromoOverlay === '1') {
                cerrarModalPromoPublica(e);
            }
        });
    </script>

    <!-- Pie de página con copyright -->
    <footer class="pie-pagina" style="display: flex; justify-content: space-between; align-items: center; padding: 16px 30px; flex-wrap: wrap; gap: 10px;">
        <p>&copy; <?php echo date('Y'); ?> StockMaster POS Enterprise. Todos los derechos reservados.</p>
    </footer>

    <!-- Contenedor de Widgets Flotantes de Contacto y Atención -->
    <div class="redes-sociales" id="redes-sociales">
        <!-- Botón Flotante de Atención por WhatsApp -->
        <a href="https://wa.me/?text=Hola,%20me%20gustar%C3%ADa%20solicitar%20informaci%C3%B3n%20sobre%20sus%20productos." 
           class="whatsapp-widget" 
           id="widget-wa" 
           target="_blank" 
           rel="noopener noreferrer" 
           title="¡Contáctanos por WhatsApp!">
            <img src="icon/whattsapp.svg" alt="WhatsApp" class="whatsapp-icon">
        </a>

        <!-- Botón Flotante de Redes Sociales -->
        <a href="#" class="facebook-widget" id="widget-fb" title="¡Visítanos en nuestras redes!">
            <img src="icon/facebk.svg" alt="Facebook" class="facebook-icon">
        </a>

        <!-- Botón Flotante de Ubicación en Mapa -->
        <a href="#" class="mapa-widget" id="widget-mapa" title="¡Ver ubicación de la tienda!">
            <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#FFFFFF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="mapa-icon">
                <path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/>
                <circle cx="12" cy="10" r="3"/>
            </svg>
        </a>
    </div>

    <?php if ($esAdmin): ?>
        <!-- Importar la librería SortableJS mediante CDN exclusivamente para usuarios administradores -->
        <script src="js/vendor/sortable.min.js?v=1.15.6" integrity="sha384-HZZ/fukV+9G8gwTNjN7zQDG0Sp7MsZy5DDN6VfY3Be7V9dvQpEpR2jF2HlyFUUjU"></script>
    <?php endif; ?>
    <!-- Script de sincronización y restauración de ordenamiento Drag & Drop para todos los usuarios -->
    <script src="js/drop.js?v=<?php echo defined('STOCKMASTER_APP_VERSION') ? STOCKMASTER_APP_VERSION : '3.0.0'; ?>"></script>
    <script <?php echo function_exists('atributoNonceCSP') ? atributoNonceCSP() : ''; ?>>
        document.addEventListener('DOMContentLoaded', function() {
            if (typeof lucide !== 'undefined' && lucide.createIcons) {
                lucide.createIcons();
            }
        });
    </script>
</body>
</html>