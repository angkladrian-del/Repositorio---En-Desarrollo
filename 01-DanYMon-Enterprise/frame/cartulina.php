<?php
// Inicia sesión de forma segura.
require_once __DIR__ . '/../auth/seguridad.php';
iniciarSesionSegura();
    $esAdmin = (isset($_SESSION['usuario']) && in_array(strtolower($_SESSION['usuario']['rol'] ?? ''), ['admin', 'root']));
    $esEmbebido = isset($incluidoEnIndex) && $incluidoEnIndex;

    // Conexión centralizada a la base de datos MySQL
    $dbConectado = false;
    $productosCartulinas = [];

    if (file_exists(__DIR__ . '/../auth/conexion.php')) {
        include_once __DIR__ . '/../auth/conexion.php';
        if (isset($conexion) && !$conexion->connect_error) {
            $dbConectado = true;
        }
    }

    if ($dbConectado) {
        $sqlCartulinas = "SELECT * FROM productos 
                          WHERE (LOWER(departamento) = 'papeleria' AND (LOWER(categoria) LIKE '%cartulina%' OR LOWER(nombre) LIKE '%cartulina%')) 
                            AND estado IN ('activo', 'agotado') 
                          ORDER BY orden ASC, id_producto ASC";
        $resCartulinas = @$conexion->query($sqlCartulinas);
        if ($resCartulinas && $resCartulinas->num_rows > 0) {
            while ($p = $resCartulinas->fetch_assoc()) {
                $productosCartulinas[] = $p;
            }
        }
    }
?>
<?php if (!$esEmbebido): ?>
<!DOCTYPE html>
<html lang="es-mx">
    <head>
        <meta charset="UTF-8"> <!-- Define la codificación de caracteres como UTF-8. -->
        <meta name="viewport" content="width=device-width, initial-scale=1.0"> <!-- Asegura que la página sea responsive. -->
        <?php $archivosCss = ['styles']; include __DIR__ . '/../componentes/cargador_css.php'; ?>
        <title>Cartulinas</title> <!-- Título que aparece en la pestaña del navegador. -->
    </head>
    <body>
        <!-- Contenedor principal del contenido específico de esta vista. -->
        <main>
<?php endif; ?>                        
            <!-- Barra superior con controles para esta vista de productos. -->
            <div class="barra-herramientas" style="display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap;">
                <boton-regresar url="../index.php" texto="← Regresar a Inicio"></boton-regresar>
                <h2 class="titulo-seccion">Catálogo de Cartulinas</h2> <!-- Título de la sección actual. -->
                <div class="controles-vista" style="display: flex; align-items: center; gap: 8px;"> <!-- Contenedor para los botones de cambio de vista (grid/lista). -->
                    <?php if ($esAdmin): ?>
                        <button id="btn-toggle-reordenar" class="btn-reordenar">⇅ Activar Reordenar</button>
                    <?php endif; ?>
                    <button id="btn-grid-cuadernos" class="btn-vista activo" title="Vista en Mosaico"> <!-- Botón para activar la vista de mosaico (grid). -->
                        <img src="../icon/cuadricula.svg" alt="Vista en Mosaico" class="icono-vista"> <!-- Icono para la vista de mosaico. -->
                    </button>
                    <button id="btn-list-cuadernos" class="btn-vista" title="Vista en Lista"> <!-- Botón para activar la vista de lista. -->
                        <img src="../icon/lista.svg" alt="Vista en Lista" class="icono-vista"> <!-- Icono para la vista de lista. -->
                    </button>
                </div>
            </div>


            <!-- Contenedor que permite el scroll vertical si los productos exceden la altura. -->
            <div class="contenedor-productos-scroll">
                <!-- Contenedor grid para las tarjetas de cartulinas. -->
                <div class="products" id="contenedor-cartulinas">
                    
                    <?php if (!empty($productosCartulinas)): ?>
                        <?php foreach ($productosCartulinas as $prod): 
                            $id = intval($prod['id_producto']);
                            $nombre = htmlspecialchars($prod['nombre'] ?? 'Cartulina');
                            $marca = htmlspecialchars(!empty($prod['marca']) && $prod['marca'] !== 'General' ? $prod['marca'] : ($prod['fabricante_proveedor'] ?? 'StockMaster POS'));
                            $descripcion = htmlspecialchars($prod['descripcion'] ?? '');
                            $presentacion = htmlspecialchars($prod['presentacion_contenido'] ?? '');
                            $precio = floatval($prod['precio'] ?? 0);
                            $stock = intval($prod['stock'] ?? 0);
                            $estaAgotado = ($stock <= 0);

                            $rutaImagen = !empty($prod['imagen']) ? htmlspecialchars($prod['imagen']) : '../icon/cartulina.svg';
                        ?>
                            <!-- Tarjeta individual para un producto dinámica -->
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
                        <!-- Fallback si BD no responde -->
                        <div class="card-deslizante" data-id="401">
                            <div class="card-visible"> 
                                <div class="img-container">
                                    <img src="../icon/cartulina.svg" alt="Cartulina Blanca">
                                </div>
                                <h3 style="text-align: center;">Cartulina Blanca</h3>
                                <p style="text-align: center;">Estándar</p>
                                <div class="card-precio-tag">$8.00 <span style="font-size: 11px; font-weight: 500;">MXN</span></div>
                                <div style="display: flex; justify-content: center; width: 100%;">
                                    <span class="badge-stock badge-disponible"><span class="punto-stock"></span> En existencia: 100 pzs</span>
                                </div>
                            </div>
                            <div class="card-oculta"> 
                                <div class="card-detalles-info">
                                    <p style="text-align: left">Medida: 50x65 cm</p>
                                    <p style="text-align: left"><strong>Precio:</strong> $8.00 MXN</p>
                                    <p style="text-align: left"><strong>Disponibles:</strong> 100 pzs</p>
                                </div>
                                <div class="card-acciones-lateral">
                                    <button class="btn-carrito" data-id="401" data-nombre="Cartulina Blanca" data-precio="8" data-stock="100">Agregar al carrito</button>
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