<?php
require_once __DIR__ . '/../auth/seguridad.php';
iniciarSesionSegura();
    $esAdmin = (isset($_SESSION['usuario']) && in_array(strtolower($_SESSION['usuario']['rol'] ?? ''), ['admin', 'root']));

    // Conexión centralizada a la base de datos MySQL
    $dbConectado = false;
    $productosPapeleria = [];

    if (file_exists(__DIR__ . '/../auth/conexion.php')) {
        include_once __DIR__ . '/../auth/conexion.php';
        if (isset($conexion) && !$conexion->connect_error) {
            $dbConectado = true;
        }
    }

    if ($dbConectado) {
        // Consulta dinámica: obtiene todos los productos del departamento papelería activos
        $sqlPapeleria = "SELECT * FROM productos 
                         WHERE (LOWER(departamento) = 'papeleria' 
                                OR LOWER(categoria) IN ('cuadernos', 'plumas', 'colores', 'cartulinas', 'cartulina', 'lapices')) 
                           AND estado = 'activo' 
                         ORDER BY orden ASC, id_producto ASC";
        $resPapeleria = @$conexion->query($sqlPapeleria);
        if ($resPapeleria && $resPapeleria->num_rows > 0) {
            while ($p = $resPapeleria->fetch_assoc()) {
                $productosPapeleria[] = $p;
            }
        }
    }
?>
<!DOCTYPE html>
<html lang="es-mx">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>StockMaster POS - Papelería</title>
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

        <!-- Área principal de contenido para la categoría Papelería -->
        <main class="area-trabajo">
            <div class="cintillo">
                <p>Bienvenido a StockMaster POS - Catálogo de Papelería.</p>
            </div>

            <div class="contenido">
                
                <!-- Barra de herramientas con botón regresar y controles de vista -->
                <div class="barra-herramientas" style="display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap;">
                    <boton-regresar url="../index.php" texto="← Regresar a Inicio"></boton-regresar>
                    <h2 class="titulo-seccion">Catálogo de Papelería</h2>
                    <div class="controles-vista" style="display: flex; align-items: center; gap: 8px;">
                        <?php if ($esAdmin): ?>
                            <button id="btn-toggle-reordenar" class="btn-reordenar">⇅ Activar Reordenar</button>
                        <?php endif; ?>
                        <button id="btn-grid-cuadernos" class="btn-vista activo" title="Vista en Mosaico">
                            <img src="../icon/cuadricula.svg" alt="Vista en Mosaico" class="icono-vista">
                        </button>
                        <button id="btn-list-cuadernos" class="btn-vista" title="Vista en Lista">
                            <img src="../icon/lista.svg" alt="Vista en Lista" class="icono-vista">
                        </button>
                    </div>
                </div>

                <!-- Contenedor con scroll optimizado para todos los productos de papelería -->
                <div class="contenedor-productos-scroll">
                    <div class="products" id="contenedor-papeleria">
                        
                        <?php if (!empty($productosPapeleria)): ?>
                            <?php foreach ($productosPapeleria as $prod): 
                                $id = intval($prod['id_producto']);
                                $nombre = htmlspecialchars($prod['nombre'] ?? 'Artículo');
                                $marca = htmlspecialchars(!empty($prod['marca']) && $prod['marca'] !== 'General' ? $prod['marca'] : ($prod['fabricante_proveedor'] ?? 'StockMaster POS'));
                                $descripcion = htmlspecialchars($prod['descripcion'] ?? '');
                                $categoria = htmlspecialchars($prod['categoria'] ?? '');
                                $presentacion = htmlspecialchars($prod['presentacion_contenido'] ?? '');
                                $precio = floatval($prod['precio'] ?? 0);
                                $stock = intval($prod['stock'] ?? 0);
                                $estaAgotado = ($stock <= 0);

                                // Determinar imagen o fallback adecuado
                                $rutaImagen = !empty($prod['imagen']) ? htmlspecialchars($prod['imagen']) : '../icon/cuaderno.svg';
                            ?>
                                <!-- Tarjeta de producto deslizable dinámica vinculada a MySQL -->
                                <div class="card-deslizante <?php echo $estaAgotado ? 'producto-agotado' : ''; ?>" data-id="<?php echo $id; ?>">
                                    <!-- Parte siempre visible de la tarjeta -->
                                    <div class="card-visible"> 
                                        <div class="img-container">
                                            <img src="<?php echo $rutaImagen; ?>" alt="<?php echo $nombre; ?>">
                                        </div>
                                        <h3 style="text-align: center;"><?php echo $nombre; ?></h3>
                                        <p style="text-align: center; color: var(--color-texto-suave); font-size: 13px;"><?php echo $marca; ?></p>
                                        
                                        <!-- Precio visible en tarjeta -->
                                        <div class="card-precio-tag">
                                            $<?php echo number_format($precio, 2); ?> <span style="font-size: 11px; font-weight: 500;">MXN</span>
                                        </div>

                                        <!-- Insignia de Stock en Vivo con Semáforo -->
                                        <div style="display: flex; justify-content: center; width: 100%;">
                                            <?php if ($estaAgotado): ?>
                                                <span class="badge-stock badge-agotado" title="Producto sin existencias en almacén">
                                                    <span class="punto-stock"></span> Agotado
                                                </span>
                                            <?php elseif ($stock <= 5): ?>
                                                <span class="badge-stock badge-bajo" title="Pocas existencias disponibles en almacén">
                                                    <span class="punto-stock"></span> ¡Solo <?php echo $stock; ?> pzs!
                                                </span>
                                            <?php else: ?>
                                                <span class="badge-stock badge-disponible" title="Stock saludable disponible">
                                                    <span class="punto-stock"></span> En existencia: <?php echo $stock; ?> pzs
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    </div>

                                    <!-- Parte oculta que se desliza con detalles y acciones -->
                                    <div class="card-oculta"> 
                                        <div class="card-detalles-info">
                                            <?php if (!empty($categoria)): ?>
                                                <p style="text-align: left"><strong>Categoría:</strong> <?php echo $categoria; ?></p>
                                            <?php endif; ?>
                                            <?php if (!empty($presentacion)): ?>
                                                <p style="text-align: left"><strong>Presentación:</strong> <?php echo $presentacion; ?></p>
                                            <?php endif; ?>
                                            <?php if (!empty($descripcion)): ?>
                                                <p style="text-align: left"><strong>Detalles:</strong> <?php echo $descripcion; ?></p>
                                            <?php endif; ?>
                                            <p style="text-align: left"><strong>Precio:</strong> $<?php echo number_format($precio, 2); ?> MXN</p>
                                            <p style="text-align: left"><strong>Disponibles:</strong> <?php echo $stock > 0 ? $stock . ' pzs' : '<span style="color:#ef4444; font-weight:700;">Agotado</span>'; ?></p>
                                        </div>
                                        
                                        <!-- Acciones de la tarjeta: Bloqueo estricto cuando stock = 0 -->
                                        <div class="card-acciones-lateral">
                                            <?php if ($estaAgotado): ?>
                                                <button class="btn-carrito btn-deshabilitado" disabled title="Este producto no tiene existencias disponibles en almacén">
                                                    Sin existencias
                                                </button>
                                            <?php else: ?>
                                                <button class="btn-carrito" 
                                                        data-id="<?php echo $id; ?>" 
                                                        data-nombre="<?php echo $nombre; ?>" 
                                                        data-precio="<?php echo $precio; ?>" 
                                                        data-stock="<?php echo $stock; ?>">
                                                    Agregar al carrito
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>

                        <?php else: ?>
                            <!-- Fallback defensivo si la base de datos estuviera inaccesible -->
                            <div class="card-deslizante" data-id="101">
                                <div class="card-visible"> 
                                    <div class="img-container">
                                        <img src="../Pictures/producto_1.svg" alt="Cuaderno Profesional">
                                    </div>
                                    <h3 style="text-align: center;">Cuaderno Profesional</h3>
                                    <p style="text-align: center;">ClassicNote</p>
                                    <div class="card-precio-tag">$28.00 <span style="font-size: 11px; font-weight: 500;">MXN</span></div>
                                    <div style="display: flex; justify-content: center; width: 100%;">
                                        <span class="badge-stock badge-disponible"><span class="punto-stock"></span> En existencia: 45 pzs</span>
                                    </div>
                                </div>
                                <div class="card-oculta"> 
                                    <div class="card-detalles-info">
                                        <p style="text-align: left">Número de Hojas: 100</p>
                                        <p style="text-align: left"><strong>Precio:</strong> $28.00 MXN</p>
                                        <p style="text-align: left"><strong>Disponibles:</strong> 45 pzs</p>
                                    </div>
                                    <div class="card-acciones-lateral">
                                        <button class="btn-carrito" data-id="101" data-nombre="Cuaderno Profesional" data-precio="28" data-stock="45">Agregar al carrito</button>
                                    </div>
                                </div>
                            </div>

                            <div class="card-deslizante" data-id="102">
                                <div class="card-visible"> 
                                    <div class="img-container">
                                        <img src="../Pictures/producto_1.svg" alt="Cuaderno de Dibujo">
                                    </div>
                                    <h3 style="text-align: center;">Cuaderno de Dibujo</h3>
                                    <p style="text-align: center;">ClassicNote</p>
                                    <div class="card-precio-tag">$35.00 <span style="font-size: 11px; font-weight: 500;">MXN</span></div>
                                    <div style="display: flex; justify-content: center; width: 100%;">
                                        <span class="badge-stock badge-disponible"><span class="punto-stock"></span> En existencia: 30 pzs</span>
                                    </div>
                                </div>
                                <div class="card-oculta"> 
                                    <div class="card-detalles-info">
                                        <p style="text-align: left">Número de Hojas: 100</p>
                                        <p style="text-align: left"><strong>Precio:</strong> $35.00 MXN</p>
                                        <p style="text-align: left"><strong>Disponibles:</strong> 30 pzs</p>
                                    </div>
                                    <div class="card-acciones-lateral">
                                        <button class="btn-carrito" data-id="102" data-nombre="Cuaderno de Dibujo" data-precio="35" data-stock="30">Agregar al carrito</button>
                                    </div>
                                </div>
                            </div>

                            <div class="card-deslizante" data-id="201">
                                <div class="card-visible">
                                    <div class="img-container">
                                        <img src="../icon/plu_fue.svg" alt="Pluma Fuente Clásica">
                                    </div>
                                    <h3 style="text-align: center;">Pluma Fuente Clásica</h3>
                                    <p style="text-align: center;">Parker</p>
                                    <div class="card-precio-tag">$220.00 <span style="font-size: 11px; font-weight: 500;">MXN</span></div>
                                    <div style="display: flex; justify-content: center; width: 100%;">
                                        <span class="badge-stock badge-bajo"><span class="punto-stock"></span> ¡Solo 3 pzs!</span>
                                    </div>
                                </div>
                                <div class="card-oculta">
                                    <div class="card-detalles-info">
                                        <p style="text-align: left">Punta de Acero Inoxidable</p>
                                        <p style="text-align: left">Tinta Negra Incluida</p>
                                        <p style="text-align: left"><strong>Precio:</strong> $220.00 MXN</p>
                                        <p style="text-align: left"><strong>Disponibles:</strong> 3 pzs</p>
                                    </div>
                                    <div class="card-acciones-lateral">
                                        <button class="btn-carrito" data-id="201" data-nombre="Pluma Fuente Clásica" data-precio="220" data-stock="3">Agregar al carrito</button>
                                    </div>
                                </div>
                            </div>

                            <div class="card-deslizante producto-agotado" data-id="502">
                                <div class="card-visible"> 
                                    <div class="img-container">
                                        <img src="../icon/colores.svg" alt="Lápices de colores 24 pzs">
                                    </div>
                                    <h3 style="text-align: center;">Lápices de Colores 24 pzs</h3>
                                    <p style="text-align: center;">Prismacolor</p>
                                    <div class="card-precio-tag">$195.00 <span style="font-size: 11px; font-weight: 500;">MXN</span></div>
                                    <div style="display: flex; justify-content: center; width: 100%;">
                                        <span class="badge-stock badge-agotado"><span class="punto-stock"></span> Agotado</span>
                                    </div>
                                </div>
                                <div class="card-oculta"> 
                                    <div class="card-detalles-info">
                                        <p style="text-align: left">24 Colores Pastel</p>
                                        <p style="text-align: left">Soft Core</p>
                                        <p style="text-align: left"><strong>Precio:</strong> $195.00 MXN</p>
                                        <p style="text-align: left"><strong>Disponibles:</strong> <span style="color:#ef4444; font-weight:700;">Agotado</span></p>
                                    </div>
                                    <div class="card-acciones-lateral">
                                        <button class="btn-carrito btn-deshabilitado" disabled title="Este producto no tiene existencias disponibles">Sin existencias</button>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>

                    </div>
                </div>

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
