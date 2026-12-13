<?php
// Inventario/alta_manual.php - Administración Manual por Departamento (Juguetes, Helados, Papelería)
// ACCESO EXCLUSIVO: Solo Administradores y Super Usuarios autorizados.

// Paso 1: Iniciar sesión PHP de forma segura
require_once __DIR__ . '/../auth/seguridad.php';
iniciarSesionSegura();
aplicarCabecerasAntiCacheDinamico();

// Paso 2: Verificación estricta de autenticación y rol de administrador
$esAdmin = (isset($_SESSION['usuario']) && in_array(strtolower($_SESSION['usuario']['rol'] ?? ''), ['admin', 'root']));
if (!$esAdmin) {
    // Redirigir a inicio si no es administrador
    header('Location: ../index.php');
    exit;
}

// Paso 3: Conectar a la base de datos MySQL mediante el archivo central conexion.php
$dbConectado = false;
$mensajeDb = "";
if (file_exists('../auth/conexion.php')) {
    include '../auth/conexion.php';
    if (isset($conexion) && !$conexion->connect_error) {
        $dbConectado = true;
        exigirAccesoAdmin($conexion, false, '../index.php', true); // Estado de conexión exitoso
        $mensajeDb = "Conectado a MySQL (" . $nombre_bd . ")";
    } else {
        $mensajeDb = "Error de conexión a BD"; // Mensaje de fallo de conexión
    }
}

// Paso 4: Inicializar variables de respuesta y departamento activo (por defecto: juguetes)
$mensajeResultado = "";
$tipoAlerta = "";
$deptoActivo = $_GET['depto'] ?? 'juguetes';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion_manual'])) {
    if (!validarTokenCSRF($_POST['csrf_token'] ?? null)) {
        $mensajeResultado = "Acción bloqueada: Token de seguridad CSRF no válido o expirado.";
        $tipoAlerta = "error";
    } else {
        // Captura del ID de producto (si existe > 0 se edita, si es 0 o vacío se inserta nuevo)
        $idProducto = intval($_POST['id_producto'] ?? 0);

    $deptoPost = $_POST['departamento'] ?? 'juguetes'; // Departamento enviado
    $sku = trim($_POST['sku'] ?? ''); // SKU único del producto
    $nombre = trim($_POST['nombre_producto'] ?? ''); // Nombre del producto
    $descripcion = trim($_POST['descripcion'] ?? ''); // Descripción detallada
    $categoria = trim($_POST['categoria'] ?? 'General'); // Categoría / clasificación
    $marca = trim($_POST['marca'] ?? 'General'); // Marca o licencia comercial
    $fabricante = trim($_POST['fabricante'] ?? ($_POST['marca'] ?? 'General')); // Fabricante o proveedor
    $costo = floatval($_POST['costo'] ?? 0); // Costo unitario de compra
    $precio = floatval($_POST['precio'] ?? 0); // Precio de venta al público
    $stockIn = intval($_POST['stock'] ?? 0); // Stock ingresado
    $unidadesVendidas = intval($_POST['unidades_vendidas'] ?? 0); // Unidades vendidas registradas

    // Captura de campos específicos para JUGUETES
    $edad = trim($_POST['edad'] ?? ''); // Rango de edad (ej. 3+)
    $estatusApartado = trim($_POST['estatus_apartado'] ?? 'Libre'); // Libre o Apartado
    $anticipo = floatval($_POST['anticipo'] ?? 0); // Anticipo o abono
    $observaciones = trim($_POST['observaciones'] ?? ''); // Observaciones del pago

    // Captura de campos específicos para HELADOS Y PALETAS
    $presentacion = trim($_POST['presentacion'] ?? ''); // Contenido (mL/g)
    $piezasCaja = max(1, intval($_POST['piezas_caja'] ?? 1)); // Piezas por cada caja
    $cajas = intval($_POST['cajas'] ?? 0); // Cantidad de cajas ingresadas
    $costoCaja = floatval($_POST['costo_caja'] ?? 0); // Costo total pagado por caja
    // Cálculo automático del costo calculado por pieza
    $costoPieza = ($piezasCaja > 0 && $costoCaja > 0) ? round($costoCaja / $piezasCaja, 2) : $costo;
    if ($costo <= 0 && $costoPieza > 0) $costo = $costoPieza;
    $reorden = intval($_POST['reorden'] ?? 5); // Alerta de punto de reorden
    $congelador = trim($_POST['congelador'] ?? ''); // Identificador de congelador

    // Captura de campos específicos para PAPELERÍA
    $unidad = trim($_POST['unidad'] ?? 'Pieza'); // Unidad de medida
    $precioMayoreo = floatval($_POST['precio_mayoreo'] ?? 0); // Precio mayoreo
    // Cálculo del porcentaje de margen de utilidad promedio
    $margenPct = ($costo > 0) ? ((($precio - $costo) / $costo) * 100) : 0;
    $stockMin = intval($_POST['stock_min'] ?? 10); // Límite de stock mínimo
    $saludStock = trim($_POST['salud_stock'] ?? 'Saludable'); // Estado de salud

    // Cálculos unificados según el departamento seleccionado
    if ($deptoPost === 'helados') {
        $costoReal = $costoPieza; // Costo por pieza para helados
        $gananciaU = round($precio - $costoReal, 2); // Ganancia por helado
        $piezasTotales = $stockIn; // Piezas totales
        $stockRestante = max(0, $piezasTotales - $unidadesVendidas); // Stock restante
        $stockDisponible = $stockRestante;
        $valorCosto = $stockRestante * $costoReal; // Valorización del stock a costo
    } else if ($deptoPost === 'juguetes') {
        $costoReal = $costo; // Costo unitario juguete
        $gananciaU = round($precio - $costoReal, 2); // Ganancia por juguete
        $cantInicial = $stockIn; // Cantidad inicial ingresada
        $stockRestante = max(0, $cantInicial - $unidadesVendidas); // Stock restante
        $stockDisponible = $stockRestante;
        $valorCosto = $stockRestante * $costoReal; // Valorización del stock a costo
    } else {
        $costoReal = $costo; // Costo unitario papelería
        $gananciaU = round($precio - $costoReal, 2); // Ganancia unitaria
        $stkInicial = $stockIn; // Stock inicial registrado
        $stockRestante = max(0, $stkInicial - $unidadesVendidas); // Stock disponible
        $stockDisponible = $stockRestante;
        $valorCosto = $stockRestante * $costoReal; // Valorización del stock a costo
    }

    // Validar que se haya especificado al menos el nombre del producto
    if (!empty($nombre)) {
        if ($dbConectado) {
            if ($idProducto > 0) {
                // Actualizar registro existente por ID de producto
                $stmt = $conexion->prepare("UPDATE productos SET 
                    sku=?, departamento=?, nombre=?, descripcion=?, categoria=?, marca=?, fabricante_proveedor=?, 
                    costo=?, precio=?, ganancia_unitaria=?, stock=?, unidades_vendidas=?, edad_recomendada=?, 
                    estatus_apartado=?, monto_anticipo=?, observaciones_pago=?, presentacion_contenido=?, 
                    piezas_por_caja=?, cantidad_cajas=?, costo_total_caja=?, costo_calculado_pieza=?, 
                    punto_reorden=?, numero_congelador=?, unidad_medida=?, precio_mayoreo=?, 
                    margen_promedio_pct=?, valor_stock_costo=?, stock_minimo_alerta=?, estado_salud_stock=? 
                    WHERE id_producto=?");
                if ($stmt) {
                    $stmt->bind_param("sssssssdddiissdssiidissddddisi", 
                        $sku, $deptoPost, $nombre, $descripcion, $categoria, $marca, $fabricante, 
                        $costoReal, $precio, $gananciaU, $stockDisponible, $unidadesVendidas, 
                        $edad, $estatusApartado, $anticipo, $observaciones, 
                        $presentacion, $piezasCaja, $cajas, $costoCaja, $costoPieza, $reorden, $congelador, 
                        $unidad, $precioMayoreo, $margenPct, $valorCosto, $stockMin, $saludStock,
                        $idProducto
                    );
                    $stmt->execute();
                    $stmt->close();
                }
            } else {
                // Insertar nuevo registro en la tabla general `productos`
                $stmt = $conexion->prepare("INSERT INTO productos 
                    (sku, departamento, nombre, descripcion, categoria, marca, fabricante_proveedor, costo, precio, ganancia_unitaria, stock, unidades_vendidas, edad_recomendada, estatus_apartado, monto_anticipo, observaciones_pago, presentacion_contenido, piezas_por_caja, cantidad_cajas, costo_total_caja, costo_calculado_pieza, punto_reorden, numero_congelador, unidad_medida, precio_mayoreo, margen_promedio_pct, valor_stock_costo, stock_minimo_alerta, estado_salud_stock) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE 
                    nombre=VALUES(nombre), descripcion=VALUES(descripcion), categoria=VALUES(categoria), marca=VALUES(marca), fabricante_proveedor=VALUES(fabricante_proveedor), costo=VALUES(costo), precio=VALUES(precio), ganancia_unitaria=VALUES(ganancia_unitaria), stock=VALUES(stock), unidades_vendidas=VALUES(unidades_vendidas), edad_recomendada=VALUES(edad_recomendada), estatus_apartado=VALUES(estatus_apartado), monto_anticipo=VALUES(monto_anticipo), observaciones_pago=VALUES(observaciones_pago), presentacion_contenido=VALUES(presentacion_contenido), piezas_por_caja=VALUES(piezas_por_caja), cantidad_cajas=VALUES(cantidad_cajas), costo_total_caja=VALUES(costo_total_caja), costo_calculado_pieza=VALUES(costo_calculado_pieza), punto_reorden=VALUES(punto_reorden), numero_congelador=VALUES(numero_congelador), unidad_medida=VALUES(unidad_medida), precio_mayoreo=VALUES(precio_mayoreo), margen_promedio_pct=VALUES(margen_promedio_pct), valor_stock_costo=VALUES(valor_stock_costo), stock_minimo_alerta=VALUES(stock_minimo_alerta), estado_salud_stock=VALUES(estado_salud_stock)");
                
                if ($stmt) {
                    $stmt->bind_param("sssssssdddiissdssiidissddddis", 
                        $sku, $deptoPost, $nombre, $descripcion, $categoria, $marca, $fabricante, 
                        $costoReal, $precio, $gananciaU, $stockDisponible, $unidadesVendidas, 
                        $edad, $estatusApartado, $anticipo, $observaciones, 
                        $presentacion, $piezasCaja, $cajas, $costoCaja, $costoPieza, $reorden, $congelador, 
                        $unidad, $precioMayoreo, $margenPct, $valorCosto, $stockMin, $saludStock
                    );
                    $stmt->execute();
                    $stmt->close();

                    // Recuperar el ID del producto generado
                    $resId = $conexion->query("SELECT id_producto FROM productos WHERE sku = '" . $conexion->real_escape_string($sku) . "' LIMIT 1");
                    if ($resId && $rowId = $resId->fetch_assoc()) {
                        $idProducto = intval($rowId['id_producto']);
                    }
                }
            }

            // Sincronizar tabla departamental específica según el tipo
            if ($idProducto > 0) {
                if ($deptoPost === 'juguetes') {
                    // Sincronizar tabla `juguetes`
                    $stmtJ = $conexion->prepare("INSERT INTO juguetes 
                        (id_producto, sku, producto, descripcion_detallada, marca_licencia, fabricante, categoria_clasificacion, edad_recomendada, cantidad_inicial_ingresada, unidades_vendidas, costo_unitario_adquisicion, precio_venta_publico, ganancia_unitaria, ganancia_total_proyectada, stock_restante, estatus_apartado, monto_anticipo, observaciones_pago)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE
                        sku=VALUES(sku), producto=VALUES(producto), descripcion_detallada=VALUES(descripcion_detallada), marca_licencia=VALUES(marca_licencia), fabricante=VALUES(fabricante), categoria_clasificacion=VALUES(categoria_clasificacion), edad_recomendada=VALUES(edad_recomendada), cantidad_inicial_ingresada=VALUES(cantidad_inicial_ingresada), unidades_vendidas=VALUES(unidades_vendidas), costo_unitario_adquisicion=VALUES(costo_unitario_adquisicion), precio_venta_publico=VALUES(precio_venta_publico), ganancia_unitaria=VALUES(ganancia_unitaria), ganancia_total_proyectada=VALUES(ganancia_total_proyectada), stock_restante=VALUES(stock_restante), estatus_apartado=VALUES(estatus_apartado), monto_anticipo=VALUES(monto_anticipo), observaciones_pago=VALUES(observaciones_pago)");
                    if ($stmtJ) {
                        $ganTot = $stockRestante * $gananciaU;
                        $stmtJ->bind_param("isssssssiiddddisds",
                            $idProducto, $sku, $nombre, $descripcion, $marca, $fabricante, $categoria, $edad,
                            $cantInicial, $unidadesVendidas, $costoReal, $precio, $gananciaU, $ganTot, $stockRestante,
                            $estatusApartado, $anticipo, $observaciones
                        );
                        $stmtJ->execute();
                        $stmtJ->close();
                    }
                } else if ($deptoPost === 'helados') {
                    // Sincronizar tabla `helados`
                    $stmtH = $conexion->prepare("INSERT INTO helados
                        (id_producto, sku, nombre_helado_paleta, descripcion_detallada, presentacion_contenido, piezas_por_caja, cantidad_cajas_ingresadas, costo_total_caja, costo_calculado_pieza, precio_venta_publico_pieza, ganancia_por_pieza, piezas_totales_stock, piezas_vendidas, stock_restante, punto_reorden, numero_congelador)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE
                        sku=VALUES(sku), nombre_helado_paleta=VALUES(nombre_helado_paleta), descripcion_detallada=VALUES(descripcion_detallada), presentacion_contenido=VALUES(presentacion_contenido), piezas_por_caja=VALUES(piezas_por_caja), cantidad_cajas_ingresadas=VALUES(cantidad_cajas_ingresadas), costo_total_caja=VALUES(costo_total_caja), costo_calculado_pieza=VALUES(costo_calculado_pieza), precio_venta_publico_pieza=VALUES(precio_venta_publico_pieza), ganancia_por_pieza=VALUES(ganancia_por_pieza), piezas_totales_stock=VALUES(piezas_totales_stock), piezas_vendidas=VALUES(piezas_vendidas), stock_restante=VALUES(stock_restante), punto_reorden=VALUES(punto_reorden), numero_congelador=VALUES(numero_congelador)");
                    if ($stmtH) {
                        $stmtH->bind_param("issssiiddddiiiss",
                            $idProducto, $sku, $nombre, $descripcion, $presentacion, $piezasCaja, $cajas,
                            $costoCaja, $costoPieza, $precio, $gananciaU, $piezasTotales, $unidadesVendidas, $stockRestante, $reorden, $congelador
                        );
                        $stmtH->execute();
                        $stmtH->close();
                    }
                } else if ($deptoPost === 'papeleria') {
                    // Sincronizar tabla `papeleria`
                    $stmtP = $conexion->prepare("INSERT INTO papeleria
                        (id_producto, sku, nombre_articulo, descripcion_detallada, subcategoria_especifica, marca_proveedor, unidad_medida, costo_unitario_compra, precio_venta_mayoreo, precio_venta_menudeo, margen_promedio_pct, stock_inicial_registrado, unidades_vendidas, stock_restante_disponible, valor_stock_costo, stock_minimo_alerta, estado_salud_stock)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE
                        sku=VALUES(sku), nombre_articulo=VALUES(nombre_articulo), descripcion_detallada=VALUES(descripcion_detallada), subcategoria_especifica=VALUES(subcategoria_especifica), marca_proveedor=VALUES(marca_proveedor), unidad_medida=VALUES(unidad_medida), costo_unitario_compra=VALUES(costo_unitario_compra), precio_venta_mayoreo=VALUES(precio_venta_mayoreo), precio_venta_menudeo=VALUES(precio_venta_menudeo), margen_promedio_pct=VALUES(margen_promedio_pct), stock_inicial_registrado=VALUES(stock_inicial_registrado), unidades_vendidas=VALUES(unidades_vendidas), stock_restante_disponible=VALUES(stock_restante_disponible), valor_stock_costo=VALUES(valor_stock_costo), stock_minimo_alerta=VALUES(stock_minimo_alerta), estado_salud_stock=VALUES(estado_salud_stock)");
                    if ($stmtP) {
                        $stmtP->bind_param("issssssddddiiidis",
                            $idProducto, $sku, $nombre, $descripcion, $categoria, $marca, $unidad,
                            $costoReal, $precioMayoreo, $precio, $margenPct, $stkInicial, $unidadesVendidas, $stockRestante,
                            $valorCosto, $stockMin, $saludStock
                        );
                        $stmtP->execute();
                        $stmtP->close();
                    }
                }
            }

            // Mensaje de éxito al completar la operación
            $mensajeResultado = "¡Producto '{$nombre}' ({$sku}) guardado y sincronizado correctamente en MySQL!";
            $tipoAlerta = "exito";
        }
    } else {
        // Validación de campo requerido ausente
        $mensajeResultado = "Por favor ingrese al menos el nombre del producto.";
        $tipoAlerta = "error";
    }
    // Mantener activo el departamento procesado
    $deptoActivo = $deptoPost;
    }
}


// Paso 6: Cargar catálogo de productos con JOIN departamental directamente desde MySQL ordenados por SKU ascendente
$productosLista = [];
if ($dbConectado) {
    if ($deptoActivo === 'juguetes') {
        // Consulta SQL con LEFT JOIN hacia la tabla juguetes
        $sql = "SELECT p.*, j.id_juguete, j.producto as j_producto, j.descripcion_detallada as j_desc, 
                       j.marca_licencia as j_marca, j.fabricante as j_fabricante, 
                       j.categoria_clasificacion as j_categoria, j.edad_recomendada as j_edad, 
                       j.cantidad_inicial_ingresada as j_cant_inicial, j.unidades_vendidas as j_vendidas, 
                       j.costo_unitario_adquisicion as j_costo, j.precio_venta_publico as j_precio, 
                       j.ganancia_unitaria as j_gan_u, j.ganancia_total_proyectada as j_gan_t, 
                       j.stock_restante as j_stock_restante, j.estatus_apartado as j_apartado, 
                       j.monto_anticipo as j_anticipo, j.observaciones_pago as j_obs
                FROM productos p
                LEFT JOIN juguetes j ON p.id_producto = j.id_producto
                WHERE p.departamento = 'juguetes' OR p.categoria LIKE '%juguete%'
                ORDER BY LENGTH(p.sku) ASC, p.sku ASC";
    } else if ($deptoActivo === 'helados') {
        // Consulta SQL con LEFT JOIN hacia la tabla helados
        $sql = "SELECT p.*, h.id_helado, h.nombre_helado_paleta as h_nombre, h.descripcion_detallada as h_desc,
                       h.presentacion_contenido as h_presentacion, h.piezas_por_caja as h_piezas_caja,
                       h.cantidad_cajas_ingresadas as h_cajas, h.costo_total_caja as h_costo_caja,
                       h.costo_calculado_pieza as h_costo_pieza, h.precio_venta_publico_pieza as h_precio,
                       h.ganancia_por_pieza as h_ganancia_pieza, h.piezas_totales_stock as h_stock_tot,
                       h.piezas_vendidas as h_vendidas, h.stock_restante as h_stock_restante,
                       h.punto_reorden as h_reorden, h.numero_congelador as h_congelador
                FROM productos p
                LEFT JOIN helados h ON p.id_producto = h.id_producto
                WHERE p.departamento = 'helados' OR p.categoria LIKE '%helado%'
                ORDER BY LENGTH(p.sku) ASC, p.sku ASC";
    } else {
        // Consulta SQL con LEFT JOIN hacia la tabla papeleria
        $sql = "SELECT p.*, pap.id_papeleria, pap.nombre_articulo as p_nombre, pap.descripcion_detallada as p_desc,
                       pap.subcategoria_especifica as p_subcat, pap.marca_proveedor as p_marca,
                       pap.unidad_medida as p_unidad, pap.costo_unitario_compra as p_costo,
                       pap.precio_venta_mayoreo as p_mayoreo, pap.precio_venta_menudeo as p_precio,
                       pap.margen_promedio_pct as p_margen, pap.stock_inicial_registrado as p_stk_inic,
                       pap.unidades_vendidas as p_vendidas, pap.stock_restante_disponible as p_stock_restante,
                       pap.valor_stock_costo as p_valor_costo, pap.stock_minimo_alerta as p_stock_min,
                       pap.estado_salud_stock as p_salud_stock
                FROM productos p
                LEFT JOIN papeleria pap ON p.id_producto = pap.id_producto
                WHERE p.departamento = 'papeleria' OR (p.departamento NOT IN ('juguetes', 'helados') AND p.categoria NOT LIKE '%juguete%' AND p.categoria NOT LIKE '%helado%')
                ORDER BY LENGTH(p.sku) ASC, p.sku ASC";
    }
    // Ejecutar la consulta SQL en MySQL
    $res = $conexion->query($sql);
    if ($res) {
        // Almacenar cada fila recuperada en el array de productos
        while ($r = $res->fetch_assoc()) {
            $productosLista[] = $r;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es-mx">

<head>
    <!-- Metadatos de codificación de caracteres y vista adaptativa para dispositivos móviles -->
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inventario por Departamento - StockMaster POS</title>
    <!-- Hojas de estilo generales y empresariales -->
    <?php $archivosCss = ['styles', 'app-enterprise', 'alta-manual']; include __DIR__ . '/../componentes/cargador_css.php'; ?>
    <!-- Librería externa de íconos Lucide -->
    <script src="../js/vendor/lucide.min.js?v=0.469.0" integrity="sha384-hJnF5AwidE18GSWTAGHv3ByzzvfNZ1Tcx5y1UUV3WkauuMCEzBJBMSwSt/PUPXnM"></script>
    <!-- Script de cabecera modular -->
    <script src="../js/app-header.js?v=<?php echo defined('STOCKMASTER_APP_VERSION') ? STOCKMASTER_APP_VERSION : '3.0.0'; ?>"></script>
    <!-- Controlador JavaScript para cálculos interactivos y apertura de modal -->
    <script src="../js/alta-manual.js?v=<?php echo defined('STOCKMASTER_APP_VERSION') ? STOCKMASTER_APP_VERSION : '3.0.0'; ?>"></script>
</head>

<body>

    <!-- Inclusión de la cabecera modular global -->
    <?php include __DIR__ . '/../componentes/cabecera.php'; ?>

    <!-- Contenedor estructural del layout inferior (sidebar + área de contenido) -->
    <div class="layout-inferior">
        <!-- Barra lateral de navegación modular -->
        <?php include __DIR__ . '/../componentes/sidebar.php'; ?>

        <!-- Área de trabajo principal para la tabla de inventario -->
        <main class="area-trabajo">
            <!-- Cintillo explicativo -->
            <div class="cintillo">
                <p>Módulo de Inventario - Consulte existencias y modifique stock y datos por departamento.</p>
            </div>

            <div class="contenido">

                <!-- Encabezado de sección -->
                <div class="dashboard-header" style="display: flex; justify-content: space-between; align-items: flex-start; gap: 20px; flex-wrap: wrap; margin-bottom: 20px;">
                    <div>
                        <h2>Inventario 📋</h2>
                        <p>Los cambios que se realicen aquí modifican directamente la información de su base de datos.</p>
                    </div>
                </div>

                <!-- Mensaje de confirmación o alerta tras operaciones de guardado -->
                <?php if (!empty($mensajeResultado)): ?>
                    <div style="padding: 12px 18px; border-radius: 10px; margin-bottom: 20px; font-size: 13px; font-weight: 600; background-color: <?php echo ($tipoAlerta === 'exito') ? 'rgba(16, 185, 129, 0.15)' : 'rgba(239, 68, 68, 0.15)'; ?>; color: <?php echo ($tipoAlerta === 'exito') ? '#10b981' : '#ef4444'; ?>; border: 1px solid <?php echo ($tipoAlerta === 'exito') ? '#10b981' : '#ef4444'; ?>;">
                        <?php echo htmlspecialchars($mensajeResultado); ?>
                    </div>
                <?php endif; ?>

                <!-- 1. BOTONES SELECTORES DE DEPARTAMENTO (Juguetes, Helados, Papelería) -->
                <div class="depto-btn-container">
                    <a href="alta_manual.php?depto=juguetes" class="btn-depto <?php echo ($deptoActivo === 'juguetes') ? 'active' : ''; ?>">
                        <i data-lucide="gift" style="width: 22px; height: 22px;"></i> 🧸 1. Juguetes
                    </a>
                    <a href="alta_manual.php?depto=helados" class="btn-depto <?php echo ($deptoActivo === 'helados') ? 'active' : ''; ?>">
                        <i data-lucide="ice-cream" style="width: 22px; height: 22px;"></i> 🍦 2. Helados y Paletas
                    </a>
                    <a href="alta_manual.php?depto=papeleria" class="btn-depto <?php echo ($deptoActivo === 'papeleria') ? 'active' : ''; ?>">
                        <i data-lucide="book-open" style="width: 22px; height: 22px;"></i> ✏️ 3. Papelería
                    </a>
                </div>

                <!-- 2. TABLA DE PRODUCTOS REGISTRADOS EN LA BASE DE DATOS -->
                <div class="panel-box">
                    <div style="display: flex; justify-content: space-between; align-items: center; gap: 16px; flex-wrap: wrap; margin-bottom: 16px;">
                        <div class="panel-title-text" style="font-size: 15px; font-weight: 800;">
                            <i data-lucide="database" style="width: 20px; height: 20px; color: var(--accent);"></i>
                            Productos Registrados en Base de Datos (<?php echo strtoupper($deptoActivo); ?>)
                        </div>
                        
                        <!-- Buscador en tiempo real para filtrar la tabla de registros -->
                        <div>
                            <input type="text" id="filtroTexto" placeholder="Buscar producto o SKU..." class="input-inline" style="min-width: 280px; padding: 8px 14px; background-color: var(--fondo-principal); border: 1px solid var(--color-borde); color: var(--color-texto); border-radius: 8px;">
                        </div>
                    </div>

                    <!-- Contenedor con desplazamiento horizontal para tablas anchas -->
                    <div style="overflow-x: auto;">
                        <table class="table-custom-depto" id="tablaRegistros">
                            <thead>
                                <tr>
                                    <th>SKU</th>
                                    <th>Nombre del Producto / Artículo</th>
                                    <th>Categoría / Tipo</th>
                                    <th>Marca / Proveedor</th>
                                    <th>Precio Venta ($)</th>
                                    <th>Stock Disponible</th>
                                    <th>Estado de Salud</th>
                                    <th style="text-align: center;">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($productosLista)): ?>
                                    <!-- Iterar sobre cada producto registrado -->
                                    <?php foreach ($productosLista as $item): 
                                        $idP = $item['id_producto'] ?? 0;
                                        $sku = $item['sku'] ?? $item['codigo'] ?? ('SKU-' . $idP);
                                        $nom = $item['h_nombre'] ?? $item['j_producto'] ?? $item['p_nombre'] ?? $item['nombre'] ?? $item['producto'] ?? $item['nombre_articulo'] ?? $item['nombre_helado_paleta'] ?? 'Sin Nombre';
                                        if ($nom === $sku && !empty($item['nombre_helado_paleta']) && $item['nombre_helado_paleta'] !== $sku) {
                                            $nom = $item['nombre_helado_paleta'];
                                        }
                                        $cat = $item['categoria'] ?? $item['categoria_clasificacion'] ?? $item['subcategoria_especifica'] ?? 'General';
                                        $mar = $item['marca'] ?? $item['marca_licencia'] ?? $item['marca_proveedor'] ?? 'General';
                                        $pre = floatval($item['precio'] ?? $item['precio_venta_publico'] ?? $item['precio_venta_publico_pieza'] ?? $item['precio_venta_menudeo'] ?? 0);
                                        $stk = intval($item['stock'] ?? $item['stock_restante'] ?? $item['piezas_totales_stock'] ?? 0);
                                    ?>
                                        <tr>
                                            <td style="font-weight: 800; color: var(--accent);"><?php echo htmlspecialchars($sku); ?></td>
                                            <td style="font-weight: 700;"><?php echo htmlspecialchars($nom); ?></td>
                                            <td><?php echo htmlspecialchars($cat); ?></td>
                                            <td><?php echo htmlspecialchars($mar); ?></td>
                                            <td style="font-weight: 700;">$<?php echo number_format($pre, 2); ?></td>
                                            <td style="font-weight: 800; color: <?php echo ($stk <= 5) ? '#ef4444' : '#10b981'; ?>;"><?php echo $stk; ?> unidades</td>
                                            <td>
                                                <!-- Badge dinámico de salud de stock -->
                                                <?php if ($stk <= 5): ?>
                                                    <span class="badge-status" style="background-color: rgba(239,68,68,0.2); color: #ef4444;">Crítico / Bajo</span>
                                                <?php else: ?>
                                                    <span class="badge-status" style="background-color: rgba(16,185,129,0.2); color: #10b981;">Saludable</span>
                                                <?php endif; ?>
                                            </td>
                                            <td style="text-align: center;">
                                                <!-- Botón para abrir el Modal y editar stock directamente -->
                                                <button type="button" data-edit-stock="<?php echo htmlspecialchars(json_encode($item, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8'); ?>" data-edit-depto="<?php echo htmlspecialchars($deptoActivo, ENT_QUOTES, 'UTF-8'); ?>" class="btn-primario" style="padding: 6px 12px; font-size: 12px; font-weight: 700; display: inline-flex; align-items: center; gap: 6px;">
                                                    <i data-lucide="edit-3" style="width: 14px; height: 14px;"></i> Editar Stock
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <!-- Fila en caso de que no existan registros -->
                                    <tr>
                                        <td colspan="8" style="text-align: center; padding: 35px; color: var(--color-texto-suave);">
                                            <i data-lucide="database-off" style="width: 32px; height: 32px; margin-bottom: 8px; display: block; margin-left: auto; margin-right: auto; opacity: 0.5;"></i>
                                            Sin registros en la Base de Datos para el departamento de <strong><?php echo strtoupper($deptoActivo); ?></strong>.
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

            </div>
        </main>
    </div>

    <!-- 3. MODAL ADAPTATIVO DE EDICIÓN DE STOCK / ACTUALIZACIÓN DIRECTA EN MYSQL -->
    <div id="modalFormulario" class="modal-overlay-form">
        <div class="modal-content-form">
            <!-- Encabezado del modal interactivo -->
            <div class="modal-header-form">
                <h3 id="modalTitulo">
                    <i data-lucide="edit-3" style="width: 20px; height: 20px; color: var(--accent);"></i>
                    Formulario de Registro / Edición: <?php echo strtoupper($deptoActivo); ?>
                </h3>
                <button type="button" class="modal-btn-close" data-close-modal-form="1" title="Cerrar">&times;</button>
            </div>

            <!-- Cuerpo del formulario dentro del modal -->
            <div class="modal-body-form">
                <form action="alta_manual.php?depto=<?php echo $deptoActivo; ?>" method="POST" id="formManual">
                    <input type="hidden" name="accion_manual" value="1">
                    <?php echo campoTokenCSRF(); ?>
                    <input type="hidden" name="id_producto" id="form_id_producto" value="">

                    <input type="hidden" name="departamento" value="<?php echo $deptoActivo; ?>">

                    <!-- CAMPOS ESPECÍFICOS SEGÚN EL DEPARTAMENTO SELECCIONADO -->
                    <?php if ($deptoActivo === 'juguetes'): ?>
                        <!-- FORMULARIO JUGUETES -->
                        <div class="grid-form-cols">
                            <div class="form-group-custom"><label>A) Código SKU</label><input type="text" name="sku" placeholder="Ej. J-01" required></div>
                            <div class="form-group-custom"><label>B) Producto</label><input type="text" name="nombre_producto" placeholder="Nombre del juguete" required></div>
                            <div class="form-group-custom"><label>C) Descripción Detallada</label><input type="text" name="descripcion" placeholder="Ej. Juguete para bebé"></div>
                            <div class="form-group-custom"><label>D) Marca o Licencia</label><input type="text" name="marca" placeholder="Ej. StarWars, Disney, Hasbro"></div>
                            <div class="form-group-custom"><label>E) Fabricante</label><input type="text" name="fabricante" placeholder="Ej. Mattel, Funko, PlayDoh"></div>
                            <div class="form-group-custom"><label>F) Categoría o Clasificación</label><input type="text" name="categoria" placeholder="Ej. Muñeco, Bloques, Cubos"></div>
                            <div class="form-group-custom"><label>G) Edad Recomendada</label><input type="text" name="edad" placeholder="Ej. 1+, 3+, 6+"></div>
                            <div class="form-group-custom"><label>H) Cantidad Inicial Ingresada</label><input type="number" name="stock" id="j_stock" placeholder="Ej. 1" required></div>
                            <div class="form-group-custom"><label>I) Unidades Vendidas</label><input type="number" name="unidades_vendidas" id="j_vendidas" placeholder="Ej. 0"></div>
                            <div class="form-group-custom"><label>J) Costo Unitario Adquisición ($)</label><input type="number" step="0.01" name="costo" id="j_costo" placeholder="Ej. 0.00" required></div>
                            <div class="form-group-custom"><label>K) Precio Venta Público ($)</label><input type="number" step="0.01" name="precio" id="j_precio" placeholder="Ej. 0.00" required></div>
                            <div class="form-group-custom"><label>L) Ganancia Unitaria ($)</label><input type="text" id="j_ganancia_u" readonly placeholder="$0.00" style="background-color: var(--fondo-tarjeta); color: #10b981; font-weight: 800;"></div>
                            <div class="form-group-custom"><label>M) Ganancia Total Proyectada ($)</label><input type="text" id="j_ganancia_t" readonly placeholder="$0.00" style="background-color: var(--fondo-tarjeta); color: #10b981; font-weight: 800;"></div>
                            <div class="form-group-custom"><label>N) Stock Restante Actual</label><input type="text" id="j_stock_restante" readonly placeholder="0 unidades" style="background-color: var(--fondo-tarjeta); font-weight: 800;"></div>
                            <div class="form-group-custom"><label>O) Estatus de Apartado</label><select name="estatus_apartado"><option value="Libre">Libre</option><option value="apartado">apartado</option></select></div>
                            <div class="form-group-custom"><label>P) Monto Anticipo / Abono ($)</label><input type="number" step="0.01" name="anticipo" placeholder="Ej. 0.00"></div>
                            <div class="form-group-custom" style="grid-column: 1 / -1;"><label>Q) Observaciones y Método de Pago</label><input type="text" name="observaciones" placeholder="Ej. Pago Efectivo / Transferencia"></div>
                        </div>

                    <?php elseif ($deptoActivo === 'helados'): ?>
                        <!-- FORMULARIO HELADOS Y PALETAS -->
                        <div class="grid-form-cols">
                            <div class="form-group-custom"><label>A) Código de Producto (SKU)</label><input type="text" name="sku" placeholder="Ej. H-01" required></div>
                            <div class="form-group-custom"><label>B) Nombre del Helado o Paleta</label><input type="text" name="nombre_producto" placeholder="Ej. Carlos V, Crunch, Mega" required></div>
                            <div class="form-group-custom"><label>C) Descripción Detallada</label><input type="text" name="descripcion" placeholder="Ej. Cono, Paleta de leche, Sandwich"></div>
                            <div class="form-group-custom"><label>D) Presentación / Contenido (mL/g)</label><input type="text" name="presentacion" placeholder="Ej. 100 mL, 250 g"></div>
                            <div class="form-group-custom"><label>E) Piezas por Caja o Bulto</label><input type="number" name="piezas_caja" id="h_piezas_caja" placeholder="Ej. 24"></div>
                            <div class="form-group-custom"><label>F) Cantidad de Cajas Ingresadas</label><input type="number" name="cajas" id="h_cajas" placeholder="Ej. 1"></div>
                            <div class="form-group-custom"><label>G) Costo Total por Caja ($)</label><input type="number" step="0.01" name="costo_caja" id="h_costo_caja" placeholder="Ej. 240.00"></div>
                            <div class="form-group-custom"><label>H) Costo Calculado por Pieza ($)</label><input type="text" id="h_costo_pieza" readonly placeholder="$0.00" style="background-color: var(--fondo-tarjeta); font-weight: 800;"></div>
                            <div class="form-group-custom"><label>I) Precio Venta Público por Pieza ($)</label><input type="number" step="0.01" name="precio" id="h_precio" placeholder="Ej. 15.00" required></div>
                            <div class="form-group-custom"><label>J) Ganancia por Pieza ($)</label><input type="text" id="h_ganancia_pieza" readonly placeholder="$0.00" style="background-color: var(--fondo-tarjeta); color: #10b981; font-weight: 800;"></div>
                            <div class="form-group-custom"><label>K) Piezas Totales en Stock</label><input type="number" name="stock" id="h_stock" placeholder="Ej. 24" required></div>
                            <div class="form-group-custom"><label>L) Piezas Vendidas</label><input type="number" name="unidades_vendidas" id="h_vendidas" placeholder="Ej. 0"></div>
                            <div class="form-group-custom"><label>M) Stock Restante Disponibles</label><input type="text" id="h_stock_restante" readonly placeholder="0 piezas" style="background-color: var(--fondo-tarjeta); font-weight: 800;"></div>
                            <div class="form-group-custom"><label>N) Punto de Reorden / Alerta</label><input type="number" name="reorden" placeholder="Ej. 5"></div>
                            <div class="form-group-custom"><label>O) Número de Congelador</label><input type="text" name="congelador" placeholder="Ej. Congelador #1"></div>
                        </div>

                    <?php else: ?>
                        <!-- FORMULARIO PAPELERÍA -->
                        <div class="grid-form-cols">
                            <div class="form-group-custom"><label>A) SKU / Código Interno</label><input type="text" name="sku" placeholder="Ej. PAP-750101" required></div>
                            <div class="form-group-custom"><label>B) Nombre del Artículo</label><input type="text" name="nombre_producto" placeholder="Nombre del artículo escolar/papelería" required></div>
                            <div class="form-group-custom"><label>C) Descripción Detallada del Artículo</label><input type="text" name="descripcion" placeholder="Ej. Cuaderno 100 Hojas Cuadro Chico"></div>
                            <div class="form-group-custom"><label>D) Subcategoría Específica</label><input type="text" name="categoria" placeholder="Ej. Cuadernos, Plumas, Geometría"></div>
                            <div class="form-group-custom"><label>E) Marca o Proveedor</label><input type="text" name="marca" placeholder="Ej. Scribe, Pilot, Maped, Sharpie"></div>
                            <div class="form-group-custom"><label>F) Unidad de Medida</label><input type="text" name="unidad" placeholder="Ej. Pieza, Paquete, Caja"></div>
                            <div class="form-group-custom"><label>G) Costo Unitario de Compra ($)</label><input type="number" step="0.01" name="costo" id="p_costo" placeholder="Ej. 20.00" required></div>
                            <div class="form-group-custom"><label>H) Precio Venta Mayoreo ($)</label><input type="number" step="0.01" name="precio_mayoreo" placeholder="Ej. 28.00"></div>
                            <div class="form-group-custom"><label>I) Precio Venta Público Menudeo ($)</label><input type="number" step="0.01" name="precio" id="p_precio" placeholder="Ej. 32.00" required></div>
                            <div class="form-group-custom"><label>J) Margen Promedio (%)</label><input type="text" id="p_margen" readonly placeholder="0.0%" style="background-color: var(--fondo-tarjeta); color: #10b981; font-weight: 800;"></div>
                            <div class="form-group-custom"><label>K) Stock Inicial Registrado</label><input type="number" name="stock" id="p_stock" placeholder="Ej. 100" required></div>
                            <div class="form-group-custom"><label>L) Unidades Vendidas</label><input type="number" name="unidades_vendidas" id="p_vendidas" placeholder="Ej. 0"></div>
                            <div class="form-group-custom"><label>M) Stock Restante Disponible</label><input type="text" id="p_stock_restante" readonly placeholder="0 unidades" style="background-color: var(--fondo-tarjeta); font-weight: 800;"></div>
                            <div class="form-group-custom"><label>N) Valor del Stock Restante a Costo ($)</label><input type="text" id="p_valor_costo" readonly placeholder="$0.00" style="background-color: var(--fondo-tarjeta); font-weight: 800;"></div>
                            <div class="form-group-custom"><label>O) Stock Mínimo de Alerta</label><input type="number" name="stock_min" placeholder="Ej. 10"></div>
                            <div class="form-group-custom"><label>P) Estado de Salud del Stock</label><select name="salud_stock"><option value="Saludable">Saludable</option><option value="Atención">Atención / Bajo</option><option value="Agotado">Agotado / Crítico</option></select></div>
                        </div>
                    <?php endif; ?>

                    <!-- Botones de Cancelar y Guardar dentro del Modal -->
                    <div style="margin-top: 24px; display: flex; justify-content: flex-end; gap: 12px; border-top: 1px solid var(--color-borde); padding-top: 16px;">
                        <button type="button" class="btn-secundario" data-close-modal-form="1" style="padding: 10px 20px;">✕ Cancelar</button>
                        <button type="reset" class="btn-secundario" style="padding: 10px 20px;">Limpiar</button>
                        <button type="submit" id="btnSubmitForm" class="btn-primario" style="padding: 10px 24px; font-weight: 800;">+ Guardar / Adquirir Stock en MySQL</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Pie de página con copyright -->
    <footer class="pie-pagina" style="display: flex; justify-content: space-between; align-items: center; padding: 16px 30px;">
        <p>&copy; 2026 StockMaster POS. Todos los derechos reservados.</p>
    </footer>
</body>

</html>
