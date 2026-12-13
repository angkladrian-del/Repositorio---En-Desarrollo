<?php
    // Inicia o reanuda la sesión si no está activa.
// Inicia sesiu00f3n de forma segura.
require_once __DIR__ . '/../auth/seguridad.php';
iniciarSesionSegura();
    $esAdmin = (isset($_SESSION['usuario']) && in_array(strtolower($_SESSION['usuario']['rol'] ?? ''), ['admin', 'root']));
    $esEmbebido = isset($incluidoEnIndex) && $incluidoEnIndex;

    // Conexión centralizada a la base de datos MySQL
    $dbConectado = false;
    $productosCuadernos = [];

    if (file_exists(__DIR__ . '/../auth/conexion.php')) {
        include_once __DIR__ . '/../auth/conexion.php';
        if (isset($conexion) && !$conexion->connect_error) {
            $dbConectado = true;
        }
    }

    if ($dbConectado) {
        $sqlCuadernos = "SELECT * FROM productos 
                         WHERE (LOWER(departamento) = 'papeleria' AND (LOWER(categoria) LIKE '%cuaderno%' OR LOWER(nombre) LIKE '%cuaderno%')) 
                           AND estado IN ('activo', 'agotado') 
                         ORDER BY orden ASC, id_producto ASC";
        $resCuadernos = @$conexion->query($sqlCuadernos);
        if ($resCuadernos && $resCuadernos->num_rows > 0) {
            while ($p = $resCuadernos->fetch_assoc()) {
                $productosCuadernos[] = $p;
            }
        }
    }
?>
<?php if (!$esEmbebido): ?>
<!DOCTYPE html>
<html lang="es-mx">
    <head>
        <meta charset="UTF-8"> <!-- Codificación de caracteres. -->
        <meta name="viewport" content="width=device-width, initial-scale=1.0"> <!-- Vista para móviles. -->
        <?php $archivosCss = ['styles']; include __DIR__ . '/../componentes/cargador_css.php'; ?>
        <title>Cuadernos</title> <!-- Título de la pestaña. -->
    </head>
    <body>
        <!-- Contenido principal de la página. -->
        <main>
<?php endif; ?>                        
            <!-- Barra de herramientas con título y controles. -->
            <div class="barra-herramientas" style="display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap;">
                <boton-regresar url="../index.php" texto="← Regresar a Inicio"></boton-regresar>
                <h2 class="titulo-seccion">Catálogo de Cuadernos</h2> <!-- Título de la sección. -->
                <div class="controles-vista" style="display: flex; align-items: center; gap: 8px;"> <!-- Controles de vista (grid/lista). -->
                    <?php if ($esAdmin): ?>
                        <button id="btn-toggle-reordenar" class="btn-reordenar">⇅ Activar Reordenar</button>
                    <?php endif; ?>
                    <button id="btn-grid-cuadernos" class="btn-vista activo" title="Vista en Mosaico"> <!-- Botón para vista de mosaico. -->
                        <img src="../icon/cuadricula.svg" alt="Vista en Mosaico" class="icono-vista"> <!-- Icono de mosaico. -->
                    </button>
                    <button id="btn-list-cuadernos" class="btn-vista" title="Vista en Lista"> <!-- Botón para vista de lista. -->
                        <img src="../icon/lista.svg" alt="Vista en Lista" class="icono-vista"> <!-- Icono de lista. -->
                    </button>
                </div>
            </div>


            <!-- Contenedor con scroll para los productos. -->
            <div class="contenedor-productos-scroll">
                <!-- Contenedor de tarjetas de productos. -->
                <div class="products" id="contenedor-cuadernos">
                    
                    <?php if (!empty($productosCuadernos)): ?>
                        <?php foreach ($productosCuadernos as $prod): 
                            $id = intval($prod['id_producto']);
                            $nombre = htmlspecialchars($prod['nombre'] ?? 'Cuaderno');
                            $marca = htmlspecialchars(!empty($prod['marca']) && $prod['marca'] !== 'General' ? $prod['marca'] : ($prod['fabricante_proveedor'] ?? 'StockMaster POS'));
                            $descripcion = htmlspecialchars($prod['descripcion'] ?? '');
                            $presentacion = htmlspecialchars($prod['presentacion_contenido'] ?? '');
                            $precio = floatval($prod['precio'] ?? 0);
                            $stock = intval($prod['stock'] ?? 0);
                            $estaAgotado = ($stock <= 0);

                            $rutaImagen = !empty($prod['imagen']) ? htmlspecialchars($prod['imagen']) : '../icon/cuaderno.svg';
                        ?>
                            <!-- Tarjeta de producto deslizable dinámica vinculada a MySQL -->
                            <div class="card-deslizante <?php echo $estaAgotado ? 'producto-agotado' : ''; ?>" data-id="<?php echo $id; ?>">
                                <div class="card-visible"> 
                                    <div class="img-container">
                                        <img src="<?php echo $rutaImagen; ?>" alt="<?php echo $nombre; ?>">
                                    </div>
                                    <h3 style="text-align: center;"><?php echo $nombre; ?></h3>
                                    <p style="text-align: center; color: var(--color-texto-suave); font-size: 13px;"><?php echo $marca; ?></p>
                                    
                                    <div class="card-precio-tag">
                                        $<?php echo number_format($precio, 2); ?> <span style="font-size: 11px; font-weight: 500;">MXN</span>
                                    </div>

                                    <div style="display: flex; justify-content: center; width: 100%;">
                                        <?php if ($estaAgotado): ?>
                                            <span class="badge-stock badge-agotado" title="Producto sin existencias">
                                                <span class="punto-stock"></span> Agotado
                                            </span>
                                        <?php elseif ($stock <= 5): ?>
                                            <span class="badge-stock badge-bajo" title="Pocas existencias disponibles">
                                                <span class="punto-stock"></span> ¡Solo <?php echo $stock; ?> pzs!
                                            </span>
                                        <?php else: ?>
                                            <span class="badge-stock badge-disponible" title="Stock saludable disponible">
                                                <span class="punto-stock"></span> En existencia: <?php echo $stock; ?> pzs
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <div class="card-oculta"> 
                                    <div class="card-detalles-info">
                                        <?php if (!empty($presentacion)): ?>
                                            <p style="text-align: left"><strong>Presentación:</strong> <?php echo $presentacion; ?></p>
                                        <?php endif; ?>
                                        <?php if (!empty($descripcion)): ?>
                                            <p style="text-align: left"><strong>Detalles:</strong> <?php echo $descripcion; ?></p>
                                        <?php endif; ?>
                                        <p style="text-align: left"><strong>Precio:</strong> $<?php echo number_format($precio, 2); ?> MXN</p>
                                        <p style="text-align: left"><strong>Disponibles:</strong> <?php echo $stock > 0 ? $stock . ' pzs' : '<span style="color:#ef4444; font-weight:700;">Agotado</span>'; ?></p>
                                    </div>
                                    <div class="card-acciones-lateral">
                                        <?php if ($estaAgotado): ?>
                                            <button class="btn-carrito btn-deshabilitado" disabled title="Este producto no tiene existencias disponibles">
                                                Sin existencias
                                            </button>
                                        <?php else: ?>
                                            <!-- Selector de cantidad +/- -->
                                            <div class="selector-cantidad" style="display: flex; align-items: center; justify-content: center; gap: 8px; margin-bottom: 10px;">
                                                <button type="button" class="btn-cantidad btn-menos" data-stock="<?php echo $stock; ?>" aria-label="Restar cantidad"
                                                    style="width:32px; height:32px; border-radius:8px; border:1px solid var(--color-borde); background:var(--fondo-tarjeta); color:var(--color-texto); font-size:18px; font-weight:700; cursor:pointer; display:flex; align-items:center; justify-content:center;">−</button>
                                                <input type="number" class="input-cantidad" value="1" min="1" max="<?php echo $stock; ?>" readonly
                                                    style="width:40px; text-align:center; padding:5px 0; border-radius:6px; border:1px solid var(--color-borde); background:var(--fondo-tarjeta); color:var(--color-texto); font-size:14px; font-weight:700;">
                                                <button type="button" class="btn-cantidad btn-mas" data-stock="<?php echo $stock; ?>" aria-label="Sumar cantidad"
                                                    style="width:32px; height:32px; border-radius:8px; border:1px solid var(--color-borde); background:var(--fondo-tarjeta); color:var(--color-texto); font-size:18px; font-weight:700; cursor:pointer; display:flex; align-items:center; justify-content:center;">+</button>
                                            </div>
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
                        <!-- Fallback si BD está inaccesible -->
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
                                    <button class="btn-carrito" data-id="102" data-nombre="Cuaderno de Raya" data-precio="35" data-stock="30">Agregar al carrito</button>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                </div>
            </div>
<?php if (!$esEmbebido): ?>
        </main>

        <?php if ($esAdmin): ?>
            <script src="../js/vendor/sortable.min.js?v=1.15.6" integrity="sha384-HZZ/fukV+9G8gwTNjN7zQDG0Sp7MsZy5DDN6VfY3Be7V9dvQpEpR2jF2HlyFUUjU"></script>
        <?php endif; ?>
        <script src="../js/componentes.js?v=<?php echo defined('STOCKMASTER_APP_VERSION') ? STOCKMASTER_APP_VERSION : '3.0.0'; ?>"></script>
        <script src="../js/script.js?v=<?php echo defined('STOCKMASTER_APP_VERSION') ? STOCKMASTER_APP_VERSION : '3.0.0'; ?>"></script>
        <script src="../js/drop.js?v=<?php echo defined('STOCKMASTER_APP_VERSION') ? STOCKMASTER_APP_VERSION : '3.0.0'; ?>"></script>
    </body>
</html>
<?php endif; ?>