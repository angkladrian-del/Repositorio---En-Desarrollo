<?php
require_once __DIR__ . '/../auth/seguridad.php';
iniciarSesionSegura();
    $esAdmin = (isset($_SESSION['usuario']) && in_array(strtolower($_SESSION['usuario']['rol'] ?? ''), ['admin', 'root']));
?>
<!DOCTYPE html>
<html lang="es-mx">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>StockMaster POS - Catálogo General</title>
    <?php $archivosCss = ['styles', 'app-enterprise']; include __DIR__ . '/../componentes/cargador_css.php'; ?>
    <script src="../js/vendor/lucide.min.js?v=0.469.0" integrity="sha384-hJnF5AwidE18GSWTAGHv3ByzzvfNZ1Tcx5y1UUV3WkauuMCEzBJBMSwSt/PUPXnM"></script>
    <script src="../js/app-header.js?v=<?php echo defined('STOCKMASTER_APP_VERSION') ? STOCKMASTER_APP_VERSION : '3.0.0'; ?>"></script>
</head>
<body>
    <!-- Cabecera fija modular Enterprise -->
    <?php include __DIR__ . '/../componentes/cabecera.php'; ?>

    <!-- Layout principal: barra lateral y contenido -->
    <div class="layout-inferior">
        <!-- Barra lateral de navegación -->
        <?php include __DIR__ . '/../componentes/sidebar.php'; ?>

        <!-- Área principal de contenido para Catálogo General de Productos -->
        <main class="area-trabajo">
            <div class="cintillo">
                <p>Bienvenido a StockMaster POS - Catálogo General de Productos.</p>
            </div>

            <div class="contenido">
                
                <!-- VISTA PRINCIPAL (MENÚ DE CATEGORÍAS EN GRID) -->
                <div id="vista-principal">
                    <div class="barra-herramientas" style="display: flex; justify-content: space-between; align-items: center; gap: 10px;">
                        <h2 class="titulo-seccion">Nuestros Productos</h2> 
                        <div class="controles-vista" style="display: flex; align-items: center; gap: 8px;">
                            <?php if ($esAdmin): ?>
                                <button id="btn-toggle-reordenar" class="btn-reordenar">⇅ Activar Reordenar</button>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="products" id="contenedor-productos">
                        
                        <!-- Tarjeta 1: Cuadernos -->
                        <div class="card card-categoria" data-id="1">
                            <a href="../frame/cuadernos.php" class="btn-detalles">
                                <div class="img-container">
                                    <img src="../icon/cuaderno.svg" alt="Cuadernos">
                                </div>
                                <div class="card-info">
                                    <h3>Cuadernos</h3>
                                </div>
                            </a>
                        </div>
                        
                        <!-- Tarjeta 2: Plumas -->
                        <div class="card card-categoria" data-id="2">
                            <a href="../frame/plu_fue.php" class="btn-detalles">
                                <div class="img-container">
                                    <img src="../icon/plu_fue.svg" alt="Pluma Fuente">
                                </div>
                                <div class="card-info">
                                    <h3>Pluma Fuente</h3>
                                </div>
                            </a>
                        </div>

                        <!-- Tarjeta 3: Helados -->
                        <div class="card card-categoria" data-id="3">
                            <a href="../MenuLateral/helados.php" class="btn-detalles">
                                <div class="img-container">
                                    <img src="../icon/helados.svg" alt="Helados">
                                </div>
                                <div class="card-info">
                                    <h3>Helados</h3>
                                </div>
                            </a>
                        </div>

                        <!-- Tarjeta 4: Cartulinas -->
                        <div class="card card-categoria" data-id="4">
                            <a href="../frame/cartulina.php" class="btn-detalles">
                                <div class="img-container">
                                    <img src="../icon/cartulina.svg" alt="Cartulinas">
                                </div>
                                <div class="card-info">
                                    <h3>Cartulinas</h3>
                                </div>
                            </a>
                        </div>
                        
                        <!-- Tarjeta 5: Colores -->
                        <div class="card card-categoria" data-id="5">
                            <a href="../frame/colores.php" class="btn-detalles">
                                <div class="img-container">
                                    <img src="../icon/colores.svg" alt="Lápices de Colores">
                                </div>
                                <div class="card-info">
                                    <h3>Lápices de colores</h3>
                                </div>
                            </a>
                        </div>

                        <!-- Tarjeta 6: Juguetes -->
                        <div class="card card-categoria" data-id="6">
                            <a href="../MenuLateral/juguetes.php" class="btn-detalles">
                                <div class="img-container">
                                    <img src="../icon/juguetes.svg" alt="Juguetes">
                                </div>
                                <div class="card-info">
                                    <h3>Juguetes</h3>
                                </div>
                            </a>
                        </div>

                    </div>
                </div>

                <!-- VISTA DINÁMICA -->
                <div id="vista-dinamica" style="display: none;"></div>

            </div>
        </main>
    </div>

    <!-- Redes sociales flotantes -->
    <!-- Redes sociales flotantes -->
    <div class="redes-sociales" id="redes-sociales">
        <a href="https://wa.me/?text=Hola,%20me%20gustar%C3%ADa%20solicitar%20informaci%C3%B3n." class="whatsapp-widget widget-reducido" id="widget-wa" target="_blank" rel="noopener noreferrer" title="¡Contáctanos por WhatsApp!">
            <img src="../icon/whattsapp.svg" alt="WhatsApp" class="whatsapp-icon">
        </a>
        <a href="#" class="facebook-widget widget-reducido" id="widget-fb" title="¡Visítanos en nuestras redes!">
            <img src="../icon/facebk.svg" alt="Facebook" class="facebook-icon">
        </a>
        <a href="#" class="mapa-widget widget-reducido" id="widget-mapa" title="¡Ver ubicación!">
            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#FFFFFF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="mapa-icon">
                <path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/>
                <circle cx="12" cy="10" r="3"/>
            </svg>
        </a>
    </div>

    <!-- Scripts de la aplicación y Drag & Drop -->
    <script src="../js/componentes.js?v=<?php echo defined('STOCKMASTER_APP_VERSION') ? STOCKMASTER_APP_VERSION : '3.0.0'; ?>"></script>
    <script src="../js/script.js?v=<?php echo defined('STOCKMASTER_APP_VERSION') ? STOCKMASTER_APP_VERSION : '3.0.0'; ?>"></script>
    <?php if ($esAdmin): ?>
        <script src="../js/vendor/sortable.min.js?v=1.15.6" integrity="sha384-HZZ/fukV+9G8gwTNjN7zQDG0Sp7MsZy5DDN6VfY3Be7V9dvQpEpR2jF2HlyFUUjU"></script>
    <?php endif; ?>
    <script src="../js/drop.js?v=<?php echo defined('STOCKMASTER_APP_VERSION') ? STOCKMASTER_APP_VERSION : '3.0.0'; ?>"></script>
</body>
</html>
