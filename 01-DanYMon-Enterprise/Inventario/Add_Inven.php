<?php
// Inventario/Add_Inven.php - Alta de Nuevos Productos por Departamento (Juguetes, Helados, Papelería)
// ACCESO EXCLUSIVO: Solo Administradores y Super Usuarios autorizados.

// Paso 1: Verificar el estado de la sesión PHP e iniciarla de forma segura
require_once __DIR__ . '/../auth/seguridad.php';
iniciarSesionSegura();
aplicarCabecerasAntiCacheDinamico();

// Paso 2: Validación estricta de seguridad: rol de administrador requerido
$esAdmin = (isset($_SESSION['usuario']) && in_array(strtolower($_SESSION['usuario']['rol'] ?? ''), ['admin', 'root']));
if (!$esAdmin) {
    // Si no es administrador, redirigir a la tienda pública
    header('Location: ../index.php');
    exit;
}

// Paso 3: Conectar con la base de datos MySQL mediante el archivo central conexion.php
$dbConectado = false;
$mensajeDb = "";
if (file_exists('../auth/conexion.php')) {
    include '../auth/conexion.php';
    if (isset($conexion) && !$conexion->connect_error) {
        $dbConectado = true;
        exigirAccesoAdmin($conexion, false, '../index.php', true); // Estado de conexión exitosa
        $mensajeDb = "Conectado a MySQL (" . $nombre_bd . ")";
    } else {
        $mensajeDb = "Error de conexión a BD"; // Notificación en caso de fallo
    }
}

// Paso 4: Inicializar variables de retroalimentación para la interfaz de usuario
$mensajeAlerta = "";
$tipoAlerta = "";
// Detectar departamento seleccionado mediante parámetro GET (por defecto: juguetes)
$deptoActivo = $_GET['depto'] ?? 'juguetes';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion_alta'])) {
    if (!validarTokenCSRF($_POST['csrf_token'] ?? null)) {
        $mensajeAlerta = "Acción bloqueada: Token de seguridad CSRF no válido o expirado.";
        $tipoAlerta = "error";
    } else {
        // Captura y sanitización de datos generales comunes
        $deptoPost = $_POST['departamento'] ?? 'juguetes'; // Departamento enviado

    $sku = trim($_POST['sku'] ?? ''); // Código SKU único
    $nombre = trim($_POST['nombre_producto'] ?? ''); // Nombre comercial del producto
    $descripcion = trim($_POST['descripcion'] ?? ''); // Descripción del producto
    $categoria = trim($_POST['categoria'] ?? 'General'); // Categoría / Clasificación
    $marca = trim($_POST['marca'] ?? 'General'); // Marca o licencia comercial
    $fabricante = trim($_POST['fabricante'] ?? ($_POST['marca'] ?? 'General')); // Proveedor / Fabricante
    $costo = max(0.0, floatval($_POST['costo'] ?? 0)); // Costo unitario base
    $precio = max(0.0, floatval($_POST['precio'] ?? 0)); // Precio de venta al público
    $stockIn = max(0, intval($_POST['stock'] ?? 0)); // Stock inicial o piezas ingresadas
    $unidadesVendidas = max(0, intval($_POST['unidades_vendidas'] ?? 0)); // Unidades vendidas iniciales

    // Captura de campos específicos para el departamento de JUGUETES
    $edad = trim($_POST['edad'] ?? ''); // Rango de edad recomendada (ej. 3+)
    $estatusApartado = trim($_POST['estatus_apartado'] ?? 'Libre'); // Estatus: Libre o Apartado
    $anticipo = max(0.0, floatval($_POST['anticipo'] ?? 0)); // Monto dejado como abono/anticipo
    $observaciones = trim($_POST['observaciones'] ?? ''); // Observaciones del pago / método

    // Captura de campos específicos para el departamento de HELADOS Y PALETAS
    $presentacion = trim($_POST['presentacion'] ?? ''); // Presentación o contenido (mL/g)
    $piezasCaja = max(1, intval($_POST['piezas_caja'] ?? 1)); // Piezas por caja
    $cajas = max(0, intval($_POST['cajas'] ?? 0)); // Cantidad de cajas ingresadas
    $costoCaja = max(0.0, floatval($_POST['costo_caja'] ?? 0)); // Costo total pagado por cada caja
    // Cálculo automático del costo individual por pieza
    $costoPieza = ($piezasCaja > 0 && $costoCaja > 0) ? round($costoCaja / $piezasCaja, 2) : $costo;
    if ($costo <= 0 && $costoPieza > 0) $costo = $costoPieza;
    $reorden = max(0, intval($_POST['reorden'] ?? 5)); // Punto de reorden para reabastecimiento
    $congelador = trim($_POST['congelador'] ?? ''); // Ubicación física en congelador

    // Captura de campos específicos para el departamento de PAPELERÍA
    $unidad = trim($_POST['unidad'] ?? 'Pieza'); // Unidad de medida (Pieza, Paquete, etc.)
    $precioMayoreo = max(0.0, floatval($_POST['precio_mayoreo'] ?? 0)); // Precio especial para mayoreo
    // Cálculo del margen de ganancia porcentual promedio
    $margenPct = ($costo > 0) ? ((($precio - $costo) / $costo) * 100) : 0;
    $stockMin = max(0, intval($_POST['stock_min'] ?? 10)); // Límite de stock mínimo para alertas
    $saludStock = trim($_POST['salud_stock'] ?? 'Saludable'); // Estado de salud (Saludable, Bajo, Agotado)

    // Cálculos unificados de Stock restante, Ganancia Unitaria y Valorización a Costo
    if ($deptoPost === 'helados') {
        $costoReal = $costoPieza; // Para helados el costo real es por pieza
        $gananciaU = round($precio - $costoReal, 2); // Ganancia por pieza
        $piezasTotales = $stockIn; // Total de piezas
        $stockRestante = max(0, $piezasTotales - $unidadesVendidas); // Stock restante
        $stockDisponible = $stockRestante;
        $valorCosto = $stockRestante * $costoReal; // Valorización del stock a costo
    } else if ($deptoPost === 'juguetes') {
        $costoReal = $costo; // Costo por juguete
        $gananciaU = round($precio - $costoReal, 2); // Ganancia por juguete
        $cantInicial = $stockIn; // Cantidad inicial registrada
        $stockRestante = max(0, $cantInicial - $unidadesVendidas); // Stock restante
        $stockDisponible = $stockRestante;
        $valorCosto = $stockRestante * $costoReal; // Valorización del stock a costo
    } else {
        $costoReal = $costo; // Costo unitario papelería
        $gananciaU = round($precio - $costoReal, 2); // Ganancia unitaria
        $stkInicial = $stockIn; // Stock inicial papelería
        $stockRestante = max(0, $stkInicial - $unidadesVendidas); // Stock disponible
        $stockDisponible = $stockRestante;
        $valorCosto = $stockRestante * $costoReal; // Valorización del stock a costo
    }

    // Validar que se haya proporcionado al menos el nombre del producto
    if (!empty($nombre)) {
        if ($dbConectado) {
            // Inserción segura con sentencia preparada en la tabla general `productos`
            $stmt = $conexion->prepare("INSERT INTO productos 
                (sku, departamento, nombre, descripcion, categoria, marca, fabricante_proveedor, costo, precio, ganancia_unitaria, stock, unidades_vendidas, edad_recomendada, estatus_apartado, monto_anticipo, observaciones_pago, presentacion_contenido, piezas_por_caja, cantidad_cajas, costo_total_caja, costo_calculado_pieza, punto_reorden, numero_congelador, unidad_medida, precio_mayoreo, margen_promedio_pct, valor_stock_costo, stock_minimo_alerta, estado_salud_stock) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE 
                nombre=VALUES(nombre), descripcion=VALUES(descripcion), categoria=VALUES(categoria), marca=VALUES(marca), fabricante_proveedor=VALUES(fabricante_proveedor), costo=VALUES(costo), precio=VALUES(precio), ganancia_unitaria=VALUES(ganancia_unitaria), stock=VALUES(stock), unidades_vendidas=VALUES(unidades_vendidas), edad_recomendada=VALUES(edad_recomendada), estatus_apartado=VALUES(estatus_apartado), monto_anticipo=VALUES(monto_anticipo), observaciones_pago=VALUES(observaciones_pago), presentacion_contenido=VALUES(presentacion_contenido), piezas_por_caja=VALUES(piezas_por_caja), cantidad_cajas=VALUES(cantidad_cajas), costo_total_caja=VALUES(costo_total_caja), costo_calculado_pieza=VALUES(costo_calculado_pieza), punto_reorden=VALUES(punto_reorden), numero_congelador=VALUES(numero_congelador), unidad_medida=VALUES(unidad_medida), precio_mayoreo=VALUES(precio_mayoreo), margen_promedio_pct=VALUES(margen_promedio_pct), valor_stock_costo=VALUES(valor_stock_costo), stock_minimo_alerta=VALUES(stock_minimo_alerta), estado_salud_stock=VALUES(estado_salud_stock)");
            
            if ($stmt) {
                // Vinculación de parámetros para prevenir inyecciones SQL
                $stmt->bind_param("sssssssdddiissdssiidissddddis", 
                    $sku, $deptoPost, $nombre, $descripcion, $categoria, $marca, $fabricante, 
                    $costoReal, $precio, $gananciaU, $stockDisponible, $unidadesVendidas, 
                    $edad, $estatusApartado, $anticipo, $observaciones, 
                    $presentacion, $piezasCaja, $cajas, $costoCaja, $costoPieza, $reorden, $congelador, 
                    $unidad, $precioMayoreo, $margenPct, $valorCosto, $stockMin, $saludStock
                );
                // Ejecutar la inserción
                $stmt->execute();
                // Cerrar el statement preparado
                $stmt->close();

                // Obtener el ID del producto generado para sincronizar la tabla departamental específica
                $idProducto = 0;
                $resId = $conexion->query("SELECT id_producto FROM productos WHERE sku = '" . $conexion->real_escape_string($sku) . "' LIMIT 1");
                if ($resId && $rowId = $resId->fetch_assoc()) {
                    $idProducto = intval($rowId['id_producto']);
                }

                // Sincronizar la tabla departamental correspondiente
                if ($idProducto > 0) {
                    if ($deptoPost === 'juguetes') {
                        // Sincronización en tabla especializada `juguetes`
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
                        // Sincronización en tabla especializada `helados`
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
                        // Sincronización en tabla especializada `papeleria`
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

                // Notificación visual de éxito al usuario
                $mensajeAlerta = "¡Producto '{$nombre}' ({$sku}) registrado con éxito en MySQL y sincronizado en el departamento de " . strtoupper($deptoPost) . "!";
                $tipoAlerta = "exito";
            } else {
                // Notificación de error en la preparación SQL
                $mensajeAlerta = "Error al preparar la consulta MySQL: " . $conexion->error;
                $tipoAlerta = "error";
            }
        }
    } else {
        // Validación de campo requerido ausente
        $mensajeAlerta = "Por favor ingrese al menos el nombre del producto.";
        $tipoAlerta = "error";
    }
    // Mantener activo el departamento que se acaba de procesar
    $deptoActivo = $deptoPost;
    }
}

?>
<!DOCTYPE html>
<html lang="es-mx">

<head>
    <!-- Metadatos de codificación de caracteres y vista móvil -->
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Alta de Productos por Departamento - StockMaster POS</title>
    <!-- Enlace a estilos CSS principales del sistema -->
    <?php $archivosCss = ['styles', 'app-enterprise', 'alta-manual']; include __DIR__ . '/../componentes/cargador_css.php'; ?>
    <!-- Enlace a estilos empresariales y diseño oscuro moderno -->
    <!-- Enlace a estilos específicos del módulo de alta manual y formularios -->
    <!-- Íconos vectoriales Lucide -->
    <script src="../js/vendor/lucide.min.js?v=0.469.0" integrity="sha384-hJnF5AwidE18GSWTAGHv3ByzzvfNZ1Tcx5y1UUV3WkauuMCEzBJBMSwSt/PUPXnM"></script>
    <!-- Script de cabecera modular -->
    <script src="../js/app-header.js?v=<?php echo defined('STOCKMASTER_APP_VERSION') ? STOCKMASTER_APP_VERSION : '3.0.0'; ?>"></script>
    <!-- Script de cálculos en tiempo real y dinamismo de campos -->
    <script src="../js/alta-manual.js?v=<?php echo defined('STOCKMASTER_APP_VERSION') ? STOCKMASTER_APP_VERSION : '3.0.0'; ?>"></script>
</head>

<body>

    <!-- Inclusión de la barra de navegación superior modular -->
    <?php include __DIR__ . '/../componentes/cabecera.php'; ?>

    <!-- Contenedor estructural del layout inferior -->
    <div class="layout-inferior">
        <!-- Barra lateral de navegación modular -->
        <?php include __DIR__ . '/../componentes/sidebar.php'; ?>

        <!-- Área principal de trabajo del formulario de alta -->
        <main class="area-trabajo">
            <!-- Cintillo explicativo -->
            <div class="cintillo">
                <p>Módulo de Alta de Productos - Registre artículos en la base de datos según su departamento oficial.</p>
            </div>

            <!-- Contenido principal del módulo -->
            <div class="contenido">

                <!-- Encabezado con título -->
                <div class="dashboard-header" style="display: flex; justify-content: space-between; align-items: flex-start; gap: 20px; flex-wrap: wrap; margin-bottom: 20px;">
                    <div>
                        <h2>Alta de Nuevos Productos ➕</h2>
                        <p>Seleccione el departamento para registrar el producto con todas las columnas correspondientes en MySQL.</p>
                    </div>
                </div>

                <!-- Mensaje de alerta visual tras enviar el formulario (Éxito o Error) -->
                <?php if (!empty($mensajeAlerta)): ?>
                    <div style="padding: 14px 20px; border-radius: 12px; margin-bottom: 20px; font-size: 14px; font-weight: 600; background-color: <?php echo ($tipoAlerta === 'exito') ? 'rgba(16, 185, 129, 0.15)' : 'rgba(239, 68, 68, 0.15)'; ?>; color: <?php echo ($tipoAlerta === 'exito') ? '#10b981' : '#ef4444'; ?>; border: 1px solid <?php echo ($tipoAlerta === 'exito') ? '#10b981' : '#ef4444'; ?>;">
                        <?php echo htmlspecialchars($mensajeAlerta); ?>
                    </div>
                <?php endif; ?>

                <!-- BOTONES SELECTORES DE DEPARTAMENTO (Juguetes, Helados, Papelería) -->
                <div class="depto-btn-container">
                    <a href="Add_Inven.php?depto=juguetes" class="btn-depto <?php echo ($deptoActivo === 'juguetes') ? 'active' : ''; ?>">
                        <i data-lucide="gift" style="width: 22px; height: 22px;"></i> 🧸 1. Juguetes
                    </a>
                    <a href="Add_Inven.php?depto=helados" class="btn-depto <?php echo ($deptoActivo === 'helados') ? 'active' : ''; ?>">
                        <i data-lucide="ice-cream" style="width: 22px; height: 22px;"></i> 🍦 2. Helados y Paletas
                    </a>
                    <a href="Add_Inven.php?depto=papeleria" class="btn-depto <?php echo ($deptoActivo === 'papeleria') ? 'active' : ''; ?>">
                        <i data-lucide="book-open" style="width: 22px; height: 22px;"></i> ✏️ 3. Papelería
                    </a>
                </div>

                <!-- FORMULARIO DE ALTA SEGÚN DEPARTAMENTO ACTIVO -->
                <div class="panel-box">
                    <div class="panel-title" style="margin-bottom: 18px; border-bottom: 1px solid var(--color-borde); padding-bottom: 14px;">
                        <div class="panel-title-text" style="font-size: 16px; font-weight: 800;">
                            <i data-lucide="plus-square" style="width: 20px; height: 20px; color: var(--accent);"></i>
                            Formulario de Registro / Alta de Producto: <?php echo strtoupper($deptoActivo); ?>
                        </div>
                        <span class="badge-status" style="color: #10b981;">MySQL Activo</span>
                    </div>

                    <!-- Inicio de la etiqueta form con método POST -->
                    <form action="Add_Inven.php?depto=<?php echo $deptoActivo; ?>" method="POST" id="formManual">
                        <input type="hidden" name="accion_alta" value="1">
                        <?php echo campoTokenCSRF(); ?>
                        <input type="hidden" name="departamento" value="<?php echo $deptoActivo; ?>">


                        <!-- CAMPOS ESPECÍFICOS SEGÚN EL DEPARTAMENTO SELECCIONADO -->
                        <?php if ($deptoActivo === 'juguetes'): ?>
                            <!-- FORMULARIO JUGUETES (Columnas A a Q) -->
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
                            <!-- FORMULARIO HELADOS Y PALETAS (Columnas A a O) -->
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
                            <!-- FORMULARIO PAPELERÍA (Columnas A a P) -->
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

                        <!-- Botones de Acción del Formulario -->
                        <div style="margin-top: 24px; display: flex; justify-content: flex-end; gap: 12px; border-top: 1px solid var(--color-borde); padding-top: 16px;">
                            <button type="reset" class="btn-secundario" style="padding: 10px 20px;">Limpiar Formulario</button>
                            <button type="submit" class="btn-primario" style="padding: 12px 28px; font-weight: 800; font-size: 14px;">+ Guardar Producto en MySQL</button>
                            <a href="alta_manual.php?depto=<?php echo $deptoActivo; ?>" class="btn-secundario" style="padding: 10px 20px; text-decoration: none; display: inline-flex; align-items: center;">Ver en Inventario →</a>
                        </div>
                    </form>
                </div>

            </div>
        </main>
    </div>

    <!-- Pie de página con derechos de autor -->
    <footer class="pie-pagina" style="display: flex; justify-content: space-between; align-items: center; padding: 16px 30px;">
        <p>&copy; 2026 StockMaster POS. Todos los derechos reservados.</p>
    </footer>
</body>

</html>
