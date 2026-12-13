<?php
// Inventario/importar_excel.php - Importador Masivo Inteligente v3.0
// - Detecta automáticamente departamento por encabezados
// - Distingue Nuevos Insertados, Actualizados con Cambios y Sin Cambios (Omitidos)
// - Sincroniza tabla general `productos` y tablas departamentales (`juguetes`, `helados`, `papeleria`)
// ACCESO EXCLUSIVO: Solo Administradores.

require_once __DIR__ . '/../auth/seguridad.php';
iniciarSesionSegura();
aplicarCabecerasAntiCacheDinamico();

@ini_set('max_execution_time', '300');
@set_time_limit(300);
@ini_set('memory_limit', '256M');

$esAdmin = (isset($_SESSION['usuario']) && in_array(strtolower($_SESSION['usuario']['rol'] ?? ''), ['admin', 'root']));
if (!$esAdmin) {
    header('Location: ../index.php');
    exit;
}

require_once '../procesos/xlsx_engine.php';

// ── Conexión a MySQL ──────────────────────────────────────────────────────────
$dbConectado = false;
$mensajeDb   = '';
if (file_exists('../auth/conexion.php')) {
    include '../auth/conexion.php';
    if (isset($conexion) && !$conexion->connect_error) {
        $dbConectado = true;
        exigirAccesoAdmin($conexion, false, '../index.php', true);
        $mensajeDb   = 'Conectado a MySQL (' . $nombre_bd . ')';
        // Auto-crear esquema si la base de datos es nueva
        asegurarEstructuraTablas($conexion);
    } else {
        $mensajeDb = 'Error de conexión a BD';
    }
}

// ── Función: Auto-verificar y crear esquema completo si no existe ─────────────
function asegurarEstructuraTablas(mysqli $conn): void {
    $conn->query("SET FOREIGN_KEY_CHECKS = 0;");
    $conn->query("SET NAMES utf8mb4;");
    $conn->query("SET SESSION sql_mode = 'NO_AUTO_VALUE_ON_ZERO,NO_ENGINE_SUBSTITUTION';");

    // 1. categorias
    $conn->query("CREATE TABLE IF NOT EXISTS `categorias` (
      `id_categoria` int NOT NULL AUTO_INCREMENT,
      `nombre` varchar(60) NOT NULL,
      `slug` varchar(60) NOT NULL,
      `descripcion` text,
      `icono` varchar(50) DEFAULT NULL,
      `estado` enum('activa','inactiva') NOT NULL DEFAULT 'activa',
      PRIMARY KEY (`id_categoria`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

    // Insertar categorías por defecto si está vacía
    $resCat = $conn->query("SELECT COUNT(*) as t FROM `categorias`");
    if ($resCat && intval($resCat->fetch_assoc()['t']) === 0) {
        $conn->query("INSERT INTO `categorias` VALUES 
            (1,'Cuadernos y Libretas','cuadernos','Cuadernos profesionales, italianos y de dibujo.','book-open','activa'),
            (2,'Plumas, Tintas y Lapiceros','plumas','Bolígrafos de gel, plumas fuente y marcadores.','pen-tool','activa'),
            (3,'Juguetes Didácticos','juguetes','Juegos de mesa, plastilinas y juguetes educativos.','gift','activa'),
            (4,'Helados y Paletas','helados','Helados de crema, paletas de leche y sándwiches.','ice-cream','activa'),
            (5,'Manualidades y Arte','colores','Acuarelas, pinceles, cartulinas y papeles especiales.','palette','activa');");
    }

    // 2. usuarios
    $conn->query("CREATE TABLE IF NOT EXISTS `usuarios` (
      `id_usuario` int NOT NULL AUTO_INCREMENT,
      `nombre` varchar(60) DEFAULT NULL,
      `apellido` varchar(60) DEFAULT NULL,
      `correo` varchar(255) NOT NULL,
      `contrasena` varchar(255) NOT NULL,
      `rol` enum('root','admin','vendedor','standar') NOT NULL DEFAULT 'standar',
      PRIMARY KEY (`id_usuario`),
      UNIQUE KEY `Correo_UNIQUE` (`correo`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

    // Asegurar soporte de roles ampliados si la tabla ya existía
    @$conn->query("ALTER TABLE `usuarios` MODIFY COLUMN `rol` enum('root','admin','vendedor','standar') NOT NULL DEFAULT 'standar';");

    // Insertar admin por defecto si está vacía
    $resUser = $conn->query("SELECT COUNT(*) as t FROM `usuarios`");
    if ($resUser && intval($resUser->fetch_assoc()['t']) === 0) {
        $conn->query("INSERT INTO `usuarios` (id_usuario, nombre, correo, contrasena, rol) VALUES 
            (1,'Administrador','admin@demo.com','$2y$10$0Hwmsm4GvFfLREZP6djO0OmDnlUBNdtBRnrQqwQqg2ca.gjOXO3ru','admin');");
    }


    // 3. proveedores
    $conn->query("CREATE TABLE IF NOT EXISTS `proveedores` (
      `id_proveedor` int NOT NULL AUTO_INCREMENT,
      `nombre` varchar(100) NOT NULL,
      `contacto` varchar(100) DEFAULT NULL,
      `telefono` varchar(30) DEFAULT NULL,
      `correo` varchar(100) DEFAULT NULL,
      `direccion` text,
      PRIMARY KEY (`id_proveedor`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

    // 4. productos
    $conn->query("CREATE TABLE IF NOT EXISTS `productos` (
      `id_producto` int NOT NULL AUTO_INCREMENT,
      `sku` varchar(50) DEFAULT NULL,
      `departamento` enum('juguetes','helados','papeleria') NOT NULL DEFAULT 'papeleria',
      `nombre` varchar(100) NOT NULL,
      `descripcion` text,
      `categoria` varchar(50) NOT NULL DEFAULT 'General',
      `marca` varchar(100) DEFAULT NULL,
      `fabricante_proveedor` varchar(100) DEFAULT NULL,
      `id_proveedor` int DEFAULT NULL,
      `costo` decimal(10,2) NOT NULL DEFAULT '0.00',
      `precio` decimal(10,2) NOT NULL DEFAULT '0.00',
      `ganancia_unitaria` decimal(10,2) NOT NULL DEFAULT '0.00',
      `stock` int NOT NULL DEFAULT '0',
      `unidades_vendidas` int NOT NULL DEFAULT '0',
      `imagen` varchar(255) DEFAULT NULL,
      `orden` int NOT NULL DEFAULT '0',
      `estado` enum('activo','inactivo','agotado') NOT NULL DEFAULT 'activo',
      `fecha_registro` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
      `edad_recomendada` varchar(30) DEFAULT NULL,
      `estatus_apartado` varchar(50) DEFAULT 'Libre',
      `monto_anticipo` decimal(10,2) NOT NULL DEFAULT '0.00',
      `observaciones_pago` varchar(255) DEFAULT NULL,
      `presentacion_contenido` varchar(50) DEFAULT NULL,
      `piezas_por_caja` int NOT NULL DEFAULT '1',
      `cantidad_cajas` int NOT NULL DEFAULT '0',
      `costo_total_caja` decimal(10,2) NOT NULL DEFAULT '0.00',
      `costo_calculado_pieza` decimal(10,2) NOT NULL DEFAULT '0.00',
      `punto_reorden` int NOT NULL DEFAULT '5',
      `numero_congelador` varchar(50) DEFAULT NULL,
      `unidad_medida` varchar(30) DEFAULT 'Pieza',
      `precio_mayoreo` decimal(10,2) NOT NULL DEFAULT '0.00',
      `margen_promedio_pct` decimal(5,2) NOT NULL DEFAULT '0.00',
      `valor_stock_costo` decimal(10,2) NOT NULL DEFAULT '0.00',
      `stock_minimo_alerta` int NOT NULL DEFAULT '10',
      `estado_salud_stock` varchar(50) DEFAULT 'Saludable',
      PRIMARY KEY (`id_producto`),
      UNIQUE KEY `sku_unico` (`sku`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

    // 5. juguetes
    $conn->query("CREATE TABLE IF NOT EXISTS `juguetes` (
      `id_juguete` int NOT NULL AUTO_INCREMENT,
      `id_producto` int NOT NULL,
      `sku` varchar(50) DEFAULT NULL,
      `producto` varchar(100) NOT NULL,
      `descripcion_detallada` text,
      `marca_licencia` varchar(100) DEFAULT NULL,
      `fabricante` varchar(100) DEFAULT NULL,
      `categoria_clasificacion` varchar(100) DEFAULT NULL,
      `edad_recomendada` varchar(30) DEFAULT NULL,
      `cantidad_inicial_ingresada` int NOT NULL DEFAULT '1',
      `unidades_vendidas` int NOT NULL DEFAULT '0',
      `costo_unitario_adquisicion` decimal(10,2) NOT NULL DEFAULT '0.00',
      `precio_venta_publico` decimal(10,2) NOT NULL DEFAULT '0.00',
      `ganancia_unitaria` decimal(10,2) NOT NULL DEFAULT '0.00',
      `ganancia_total_proyectada` decimal(10,2) NOT NULL DEFAULT '0.00',
      `stock_restante` int NOT NULL DEFAULT '0',
      `estatus_apartado` varchar(50) DEFAULT 'Libre',
      `monto_anticipo` decimal(10,2) NOT NULL DEFAULT '0.00',
      `observaciones_pago` varchar(255) DEFAULT NULL,
      PRIMARY KEY (`id_juguete`),
      UNIQUE KEY `id_producto_unico_juguete` (`id_producto`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

    // 6. helados
    $conn->query("CREATE TABLE IF NOT EXISTS `helados` (
      `id_helado` int NOT NULL AUTO_INCREMENT,
      `id_producto` int NOT NULL,
      `sku` varchar(50) DEFAULT NULL,
      `nombre_helado_paleta` varchar(100) NOT NULL,
      `descripcion_detallada` text,
      `presentacion_contenido` varchar(50) DEFAULT NULL,
      `piezas_por_caja` int NOT NULL DEFAULT '1',
      `cantidad_cajas_ingresadas` int NOT NULL DEFAULT '0',
      `costo_total_caja` decimal(10,2) NOT NULL DEFAULT '0.00',
      `costo_calculado_pieza` decimal(10,2) NOT NULL DEFAULT '0.00',
      `precio_venta_publico_pieza` decimal(10,2) NOT NULL DEFAULT '0.00',
      `ganancia_por_pieza` decimal(10,2) NOT NULL DEFAULT '0.00',
      `piezas_totales_stock` int NOT NULL DEFAULT '0',
      `piezas_vendidas` int NOT NULL DEFAULT '0',
      `stock_restante` int NOT NULL DEFAULT '0',
      `punto_reorden` int NOT NULL DEFAULT '5',
      `numero_congelador` varchar(50) DEFAULT NULL,
      PRIMARY KEY (`id_helado`),
      UNIQUE KEY `id_producto_unico_helado` (`id_producto`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

    // 7. papeleria
    $conn->query("CREATE TABLE IF NOT EXISTS `papeleria` (
      `id_papeleria` int NOT NULL AUTO_INCREMENT,
      `id_producto` int NOT NULL,
      `sku` varchar(50) DEFAULT NULL,
      `nombre_articulo` varchar(100) NOT NULL,
      `descripcion_detallada` text,
      `subcategoria_especifica` varchar(100) DEFAULT NULL,
      `marca_proveedor` varchar(100) DEFAULT NULL,
      `unidad_medida` varchar(30) DEFAULT 'Pieza',
      `costo_unitario_compra` decimal(10,2) NOT NULL DEFAULT '0.00',
      `precio_venta_mayoreo` decimal(10,2) NOT NULL DEFAULT '0.00',
      `precio_venta_menudeo` decimal(10,2) NOT NULL DEFAULT '0.00',
      `margen_promedio_pct` decimal(5,2) NOT NULL DEFAULT '0.00',
      `stock_inicial_registrado` int NOT NULL DEFAULT '0',
      `unidades_vendidas` int NOT NULL DEFAULT '0',
      `stock_restante_disponible` int NOT NULL DEFAULT '0',
      `valor_stock_costo` decimal(10,2) NOT NULL DEFAULT '0.00',
      `stock_minimo_alerta` int NOT NULL DEFAULT '10',
      `estado_salud_stock` varchar(50) DEFAULT 'Saludable',
      PRIMARY KEY (`id_papeleria`),
      UNIQUE KEY `id_producto_unico_papeleria` (`id_producto`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

    // 8. _sync_control
    $conn->query("CREATE TABLE IF NOT EXISTS `_sync_control` (
      `id` int NOT NULL AUTO_INCREMENT,
      `ambiente` varchar(50) NOT NULL,
      `fecha_registro` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `total_tablas` int DEFAULT '0',
      `total_filas` int DEFAULT '0',
      `descripcion` varchar(255) DEFAULT '',
      `checksum` varchar(64) DEFAULT '',
      PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

    // 9. configuracion_sistema
    $conn->query("CREATE TABLE IF NOT EXISTS `configuracion_sistema` (
      `id_config` int NOT NULL AUTO_INCREMENT,
      `clave` varchar(50) NOT NULL,
      `valor` text NOT NULL,
      `descripcion` varchar(255) DEFAULT NULL,
      PRIMARY KEY (`id_config`),
      UNIQUE KEY `clave_config_unica` (`clave`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

    // 10. kardex_movimientos
    $conn->query("CREATE TABLE IF NOT EXISTS `kardex_movimientos` (
      `id_movimiento` int NOT NULL AUTO_INCREMENT,
      `id_producto` int NOT NULL,
      `tipo_movimiento` enum('entrada','salida','merma') NOT NULL,
      `cantidad` int NOT NULL,
      `motivo_ref` varchar(255) DEFAULT NULL,
      `id_usuario` int DEFAULT NULL,
      `fecha` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id_movimiento`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

    // 11. mantenimiento_logs
    $conn->query("CREATE TABLE IF NOT EXISTS `mantenimiento_logs` (
      `id_log` int NOT NULL AUTO_INCREMENT,
      `accion` varchar(100) NOT NULL,
      `detalles` text,
      `usuario` varchar(100) DEFAULT NULL,
      `resultado` enum('exitoso','error','pendiente') NOT NULL DEFAULT 'exitoso',
      `fecha` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id_log`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

    // 12. directorio_encargos (Directorio telefónico y WhatsApp exclusivo para administradores)
    $conn->query("CREATE TABLE IF NOT EXISTS `directorio_encargos` (
      `id_encargo` int NOT NULL AUTO_INCREMENT,
      `id_usuario` int DEFAULT NULL,
      `nombre_cliente` varchar(150) NOT NULL,
      `telefono` varchar(30) NOT NULL,
      `correo` varchar(150) DEFAULT NULL,
      `descripcion_encargo` text NOT NULL,
      `anticipo` decimal(10,2) DEFAULT 0.00,
      `total` decimal(10,2) DEFAULT 0.00,
      `estado` enum('pendiente','en_proceso','listo','entregado','cancelado') NOT NULL DEFAULT 'pendiente',
      `fecha_encargo` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `fecha_entrega` date DEFAULT NULL,
      `notas` text DEFAULT NULL,
      `creado_por` varchar(100) DEFAULT NULL,
      PRIMARY KEY (`id_encargo`),
      KEY `idx_telefono` (`telefono`),
      KEY `idx_usuario` (`id_usuario`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

    // 13. notificaciones_descuentos (Centro de Alertas y Notificaciones de Descuentos / Cupones)
    $conn->query("CREATE TABLE IF NOT EXISTS `notificaciones_descuentos` (
      `id_alerta` int NOT NULL AUTO_INCREMENT,
      `titulo` varchar(120) NOT NULL,
      `mensaje` text NOT NULL,
      `tipo` enum('promocion_general','nuevo_cliente','cupon_cuenta') NOT NULL DEFAULT 'promocion_general',
      `codigo_cupon` varchar(50) DEFAULT NULL,
      `descuento_porcentaje` decimal(5,2) DEFAULT NULL,
      `descuento_monto` decimal(10,2) DEFAULT NULL,
      `solo_por_cuenta` tinyint(1) NOT NULL DEFAULT 0,
      `solo_nuevos_clientes` tinyint(1) NOT NULL DEFAULT 0,
      `fecha_inicio` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `fecha_fin` datetime DEFAULT NULL,
      `estado` enum('activo','inactivo') NOT NULL DEFAULT 'activo',
      `creado_por` varchar(100) DEFAULT NULL,
      `fecha_creacion` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id_alerta`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

    // 14. cupones_historial_uso (Registro de canje de cupones por cuenta de cliente)
    $conn->query("CREATE TABLE IF NOT EXISTS `cupones_historial_uso` (
      `id_uso` int NOT NULL AUTO_INCREMENT,
      `id_alerta` int NOT NULL,
      `codigo_cupon` varchar(50) NOT NULL,
      `id_usuario` int NOT NULL,
      `fecha_canje` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id_uso`),
      KEY `idx_alerta` (`id_alerta`),
      KEY `idx_usuario` (`id_usuario`),
      UNIQUE KEY `uk_cupon_usuario` (`id_alerta`, `id_usuario`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

    // 15. notificaciones_plantillas (Plantillas de mensajería para correo y WhatsApp)
    $conn->query("CREATE TABLE IF NOT EXISTS `notificaciones_plantillas` (
      `id_notificacion` int NOT NULL AUTO_INCREMENT,
      `tipo` varchar(80) NOT NULL,
      `canal` enum('email','whatsapp','sistema') NOT NULL DEFAULT 'email',
      `asunto` varchar(150) NOT NULL,
      `cuerpo` text NOT NULL,
      `variables_disponibles` varchar(255) DEFAULT '{cliente}, {pedido}, {total}, {enlace}',
      `estado` enum('activo','inactivo') NOT NULL DEFAULT 'activo',
      `fecha_actualizacion` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id_notificacion`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

    $conn->query("SET FOREIGN_KEY_CHECKS = 1;");
}

// ── Descarga de plantilla Oficial Exacta (StockMaster POS_Control_Inventario) ─────────
if (isset($_GET['action']) && $_GET['action'] === 'download_template') {
    XLSXEngine::descargarPlantillaOficial('Plantilla_Oficial.xlsx');
    exit;
}

// ════════════════════════════════════════════════════════════════════════════════
// LÓGICA DE DETECCIÓN E IMPORTACIÓN INTELIGENTE
// ════════════════════════════════════════════════════════════════════════════════

$mensajeResultado = '';
$tipoAlerta       = '';
$resumenImport    = [];
$logAnalisis      = [];

// ── Función: Detectar departamento por encabezados ────────────────────────────
function detectarDepartamento(array $headerRow, string $sheetName): string {
    $h = strtolower(implode(' | ', $headerRow));
    $s = strtolower($sheetName);

    // Señales Juguetes
    if (
        str_contains($h, 'edad recomendada')     ||
        str_contains($h, 'marca o licencia')     ||
        str_contains($h, 'estatus de apartado')  ||
        str_contains($h, 'monto de anticipo')    ||
        str_contains($s, 'juguete')
    ) return 'juguetes';

    // Señales Helados
    if (
        str_contains($h, 'número de congelador') ||
        str_contains($h, 'numero de congelador') ||
        str_contains($h, 'piezas por caja')      ||
        str_contains($h, 'nombre del helado')    ||
        str_contains($h, 'paleta')               ||
        str_contains($h, 'congelador')            ||
        str_contains($s, 'helado')                ||
        str_contains($s, 'paleta')
    ) return 'helados';

    // Señales Papelería
    if (
        str_contains($h, 'subcategor')            ||
        str_contains($h, 'unidad de medida')      ||
        str_contains($h, 'precio de venta mayoreo') ||
        str_contains($h, 'estado de salud')       ||
        str_contains($s, 'papeler')               ||
        str_contains($s, 'hoja3')
    ) return 'papeleria';

    return 'desconocido';
}

// ── Funciones de ayuda para mapeo dinámico por encabezados ───────────────────
function obtenerIndiceColumna(array $headers, array $posiblesNombres, array $exclusiones = []): ?int {
    $cleanedHeaders = [];
    foreach ($headers as $idx => $h) {
        $cleanedHeaders[$idx] = strtolower(trim((string)$h));
    }

    // PASO 1: Búsqueda exacta (el encabezado limpio es idéntico a una de las opciones)
    foreach ($posiblesNombres as $nom) {
        $nomClean = strtolower(trim($nom));
        foreach ($cleanedHeaders as $idx => $hClean) {
            if ($hClean === $nomClean) {
                $excluido = false;
                foreach ($exclusiones as $exc) {
                    if (str_contains($hClean, strtolower($exc))) {
                        $excluido = true;
                        break;
                    }
                }
                if (!$excluido) return $idx;
            }
        }
    }

    // PASO 2: Búsqueda por subcadena (str_contains) en orden de prioridad de posiblesNombres
    foreach ($posiblesNombres as $nom) {
        $nomClean = strtolower(trim($nom));
        foreach ($cleanedHeaders as $idx => $hClean) {
            if (empty($hClean)) continue;

            if (str_contains($hClean, $nomClean)) {
                $excluido = false;
                foreach ($exclusiones as $exc) {
                    if (str_contains($hClean, strtolower($exc))) {
                        $excluido = true;
                        break;
                    }
                }
                if (!$excluido) {
                    return $idx;
                }
            }
        }
    }

    return null;
}

function limpiarNumero($val): float {
    if (is_numeric($val)) return (float)$val;
    $str = str_replace(['$', '%', ',', ' '], '', trim((string)$val));
    return (float)$str;
}

// ── Función: Normalizar SKU por departamento (H-01, J-01, PAP-001) ───────────
function normalizarSku(string $skuRaw, string $departamento): string {
    $sku = trim($skuRaw);
    if ($sku === '') return '';

    $depto = strtolower(trim($departamento));

    if ($depto === 'helados') {
        // Numérico puro: "12" -> "H-12", "1" -> "H-01"
        if (preg_match('/^\d+$/', $sku)) {
            return 'H-' . str_pad($sku, 2, '0', STR_PAD_LEFT);
        }
        // Prefijo H o H- con dígitos: "H1" o "H-1" -> "H-01"
        if (preg_match('/^H-?(\d+)$/i', $sku, $m)) {
            return 'H-' . str_pad($m[1], 2, '0', STR_PAD_LEFT);
        }
        return strtoupper($sku);
    }

    if ($depto === 'juguetes') {
        // Numérico puro: "1" -> "J-01", "12" -> "J-12"
        if (preg_match('/^\d+$/', $sku)) {
            return 'J-' . str_pad($sku, 2, '0', STR_PAD_LEFT);
        }
        // Prefijo J o J- con dígitos: "J1" o "J-1" -> "J-01"
        if (preg_match('/^J-?(\d+)$/i', $sku, $m)) {
            return 'J-' . str_pad($m[1], 2, '0', STR_PAD_LEFT);
        }
        return strtoupper($sku);
    }

    if ($depto === 'papeleria') {
        // Numérico puro: "1" -> "PAP-001", "25" -> "PAP-025"
        if (preg_match('/^\d+$/', $sku)) {
            return 'PAP-' . str_pad($sku, 3, '0', STR_PAD_LEFT);
        }
        // Prefijo PAP o PAP- con dígitos: "PAP1" o "PAP-1" -> "PAP-001"
        if (preg_match('/^PAP-?(\d+)$/i', $sku, $m)) {
            return 'PAP-' . str_pad($m[1], 3, '0', STR_PAD_LEFT);
        }
        return strtoupper($sku);
    }

    return $sku;
}

// ── Función: Mapear fila de juguetes con detección de encabezados ─────────────
function mapearJugueteDinamico(array $row, array $headers): ?array {
    $idxSku    = obtenerIndiceColumna($headers, ['código de producto', 'codigo de producto', 'código sku', 'codigo sku', 'sku', 'código', 'codigo'], ['nombre', 'descripcion', 'producto']);
    $idxNom    = obtenerIndiceColumna($headers, ['nombre del juguete', 'nombre del producto', 'producto', 'nombre juguete', 'nombre producto', 'artículo', 'articulo', 'nombre'], ['sku', 'código', 'codigo', 'id', 'número', 'numero']);
    $idxDesc   = obtenerIndiceColumna($headers, ['descripción detallada', 'descripcion detallada', 'descripción', 'descripcion', 'detalle'], ['nombre', 'marca']);
    $idxMarca  = obtenerIndiceColumna($headers, ['marca o licencia', 'marca / licencia', 'marca', 'licencia'], ['proveedor', 'fabricante']);
    $idxFab    = obtenerIndiceColumna($headers, ['fabricante o proveedor', 'fabricante / proveedor', 'fabricante', 'proveedor'], ['marca']);
    $idxCat    = obtenerIndiceColumna($headers, ['categoría o clasificación', 'categoria o clasificacion', 'categoría', 'categoria', 'clasificación', 'clasificacion'], []);
    $idxEdad   = obtenerIndiceColumna($headers, ['edad recomendada', 'edad'], []);
    $idxInic   = obtenerIndiceColumna($headers, ['cantidad inicial ingresada', 'cantidad inicial', 'stock inicial ingresado', 'stock inicial', 'ingresadas'], ['costo', 'vendidas', 'restante']);
    $idxVend   = obtenerIndiceColumna($headers, ['unidades vendidas', 'piezas vendidas', 'vendidas', 'total vendidas'], ['restante', 'inicial', 'stock']);
    $idxCosto  = obtenerIndiceColumna($headers, ['costo unitario de adquisición', 'costo unitario de adquisicion', 'costo unitario adquisición', 'costo unitario', 'costo adquisición', 'costo adquisicion', 'costo compra', 'costo'], ['total', 'precio', 'venta', 'ganancia']);
    $idxPrecio = obtenerIndiceColumna($headers, ['precio venta público', 'precio venta publico', 'precio venta', 'precio público', 'precio publico', 'precio'], ['costo', 'ganancia', 'mayoreo']);
    $idxGanU   = obtenerIndiceColumna($headers, ['ganancia unitaria', 'ganancia por pieza', 'ganancia unit'], ['total', 'proyectada']);
    $idxGanTot = obtenerIndiceColumna($headers, ['ganancia total proyectada', 'ganancia total', 'ganancia proyectada'], ['unitaria']);
    $idxStock  = obtenerIndiceColumna($headers, ['stock restante actual', 'stock restante', 'stock disponible', 'restante disponible', 'stock'], ['inicial', 'total', 'vendidas', 'costo', 'valor']);
    $idxEstat  = obtenerIndiceColumna($headers, ['estatus de apartado', 'estatus apartado', 'estatus', 'apartado'], ['observaciones', 'monto']);
    $idxAnti   = obtenerIndiceColumna($headers, ['monto de anticipo', 'monto anticipo', 'monto abono', 'anticipo', 'abono'], ['observaciones']);
    $idxObs    = obtenerIndiceColumna($headers, ['observaciones y método de pago', 'observaciones y metodo de pago', 'observaciones', 'método de pago', 'metodo de pago'], []);

    $hasIdCol = is_numeric(trim($row[0] ?? '')) && !empty($row[1]) && !preg_match('/^[A-Z0-9\-]+$/i', trim($row[0]));
    $offset   = $hasIdCol ? 1 : 0;

    $skuRaw = trim($row[$idxSku ?? (0 + $offset)] ?? '');
    $nombre = trim($row[$idxNom ?? (1 + $offset)] ?? '');
    
    // Si la columna 0 era un número de fila (#), ajustar SKU
    if (is_numeric($skuRaw) && !empty($row[1]) && preg_match('/^[A-Z0-9\-]+$/i', trim($row[1]))) {
        $skuRaw = trim($row[1]);
        if ($idxNom === 1 || $idxNom === null) $nombre = trim($row[2] ?? '');
    }

    $sku = normalizarSku($skuRaw, 'juguetes');

    if (empty($nombre) && empty($sku)) return null;
    if (empty($nombre)) $nombre = "Juguete " . $sku;

    $costo  = limpiarNumero($row[$idxCosto ?? (9 + $offset)] ?? 0);
    $precio = limpiarNumero($row[$idxPrecio ?? (10 + $offset)] ?? 0);
    $vend   = (int) limpiarNumero($row[$idxVend ?? (8 + $offset)] ?? 0);
    $cantInic = (int) limpiarNumero($row[$idxInic ?? (7 + $offset)] ?? 0);
    
    // Si viene stock restante explícito en Excel (col 13), usarlo; si no, calcular (inicial - vendidas)
    $stockRaw = $row[$idxStock ?? (13 + $offset)] ?? null;
    if ($stockRaw !== null && $stockRaw !== '') {
        $stock = (int) limpiarNumero($stockRaw);
    } else if ($cantInic > 0) {
        $stock = max(0, $cantInic - $vend);
    } else {
        $stock = 0;
    }

    $ganU = ($precio > 0 && $costo > 0) ? max(0, $precio - $costo) : 0;

    return [
        'sku'               => $sku,
        'departamento'      => 'juguetes',
        'nombre'            => $nombre,
        'descripcion'       => trim($row[$idxDesc ?? (2 + $offset)] ?? ''),
        'marca'             => trim($row[$idxMarca ?? (3 + $offset)] ?? 'General'),
        'fabricante'        => trim($row[$idxFab ?? (4 + $offset)] ?? 'General'),
        'categoria'         => trim($row[$idxCat ?? (5 + $offset)] ?? 'Juguetes'),
        'edad_recomendada'  => trim($row[$idxEdad ?? (6 + $offset)] ?? ''),
        'stock'             => $stock,
        'unidades_vendidas' => $vend,
        'costo'             => $costo,
        'precio'            => $precio,
        'ganancia_unitaria' => $ganU,
        'estatus_apartado'  => trim($row[$idxEstat ?? (14 + $offset)] ?? 'Libre') ?: 'Libre',
        'monto_anticipo'    => limpiarNumero($row[$idxAnti ?? (15 + $offset)] ?? 0),
        'observaciones_pago'=> trim($row[$idxObs ?? (16 + $offset)] ?? ''),
        'presentacion_contenido' => '',
        'piezas_por_caja'        => 0,
        'cantidad_cajas'         => 0,
        'costo_total_caja'       => 0,
        'costo_calculado_pieza'  => 0,
        'punto_reorden'          => 0,
        'numero_congelador'      => '',
        'unidad_medida'          => 'Pieza',
        'precio_mayoreo'         => 0,
        'margen_promedio_pct'    => 0,
        'valor_stock_costo'      => 0,
        'stock_minimo_alerta'    => 0,
        'estado_salud_stock'     => 'Saludable',
    ];
}

// ── Función: Mapear fila de helados con detección de encabezados ─────────────
function mapearHeladoDinamico(array $row, array $headers): ?array {
    $idxSku      = obtenerIndiceColumna($headers, ['código de producto', 'codigo de producto', 'código sku', 'codigo sku', 'sku', 'código', 'codigo'], ['nombre', 'descripcion', 'producto', 'paleta', 'helado']);
    $idxNom      = obtenerIndiceColumna($headers, ['nombre del helado o paleta', 'nombre del helado', 'nombre de paleta', 'nombre helado', 'nombre paleta', 'helado o paleta', 'nombre', 'helado', 'paleta', 'producto', 'artículo'], ['sku', 'código', 'codigo', 'id', 'número', 'numero']);
    $idxDesc     = obtenerIndiceColumna($headers, ['descripción detallada', 'descripcion detallada', 'descripción', 'descripcion', 'detalle'], ['nombre', 'presentacion', 'presentación']);
    $idxPres     = obtenerIndiceColumna($headers, ['presentación o contenido neto', 'presentacion o contenido neto', 'presentación', 'presentacion', 'contenido neto', 'contenido', 'ml', 'gramos'], ['caja', 'bulto', 'descripción', 'descripcion']);
    $idxPzCaj    = obtenerIndiceColumna($headers, ['piezas por caja o bulto', 'piezas por caja', 'piezas/caja', 'pz por caja', 'pz/caja', 'piezas caja', 'piezas bulto'], ['costo', 'total']);
    $idxCantCaj  = obtenerIndiceColumna($headers, ['cantidad de cajas ingresadas', 'cantidad de cajas', 'cantidad cajas', 'cajas ingresadas', 'cajas'], ['costo', 'piezas', 'total']);
    $idxCostCaj  = obtenerIndiceColumna($headers, ['costo total por caja', 'costo total caja', 'costo por caja', 'costo caja'], ['pieza', 'calculado', 'unitario']);
    $idxCostPz   = obtenerIndiceColumna($headers, ['costo calculado por pieza', 'costo calculado pieza', 'costo por pieza', 'costo pieza', 'costo calculado', 'costo unitario'], ['caja', 'total caja']);
    $idxPrecio   = obtenerIndiceColumna($headers, ['precio venta público por pieza', 'precio venta publico por pieza', 'precio venta público', 'precio venta publico', 'precio venta por pieza', 'precio venta', 'precio público', 'precio publico', 'precio'], ['mayoreo', 'costo', 'ganancia']);
    $idxGanPz    = obtenerIndiceColumna($headers, ['ganancia por pieza', 'ganancia pieza', 'ganancia unitaria', 'ganancia'], ['total']);
    $idxTotStock = obtenerIndiceColumna($headers, ['piezas totales en stock', 'piezas totales stock', 'piezas totales', 'total stock', 'stock total', 'stock inicial', 'total piezas'], ['restante', 'disponible', 'vendida', 'vendidas', 'alerta', 'mínimo', 'minimo']);
    $idxVend     = obtenerIndiceColumna($headers, ['piezas vendidas', 'unidades vendidas', 'total vendidas', 'vendidas', 'piezas vend'], ['restante', 'disponible', 'total stock']);
    $idxStock    = obtenerIndiceColumna($headers, ['stock restante (piezas disponibles)', 'stock restante disponible', 'stock restante', 'piezas disponibles', 'stock disponible', 'restante disponible'], ['total', 'inicial', 'minimo', 'mínimo', 'alerta', 'costo', 'valor']);
    $idxReord    = obtenerIndiceColumna($headers, ['punto de reorden / alerta', 'punto de reorden', 'punto reorden', 'reorden', 'alerta reorden', 'stock mínimo alerta', 'stock mínimo', 'stock minimo'], []);
    $idxCong     = obtenerIndiceColumna($headers, ['número de congelador', 'numero de congelador', 'número congelador', 'numero congelador', 'congelador', 'refrigerador', 'refri'], []);

    $hasIdCol = is_numeric(trim($row[0] ?? '')) && !empty($row[1]) && !preg_match('/^[A-Z0-9\-]+$/i', trim($row[0]));
    $offset   = $hasIdCol ? 1 : 0;

    $skuRaw = trim($row[$idxSku ?? (0 + $offset)] ?? '');
    $nombre = trim($row[$idxNom ?? (1 + $offset)] ?? '');
    $sku    = normalizarSku($skuRaw, 'helados');

    if (empty($nombre) && empty($sku)) return null;
    if (empty($nombre)) $nombre = "Helado " . $sku;

    $pzCaj   = max(1, (int) limpiarNumero($row[$idxPzCaj ?? (4 + $offset)] ?? 1));
    $cantCaj = (int) limpiarNumero($row[$idxCantCaj ?? (5 + $offset)] ?? 0);
    $costCaj = limpiarNumero($row[$idxCostCaj ?? (6 + $offset)] ?? 0);
    $costPz  = limpiarNumero($row[$idxCostPz ?? (7 + $offset)] ?? 0);
    $precio  = limpiarNumero($row[$idxPrecio ?? (8 + $offset)] ?? 0);
    $pTotIn  = (int) limpiarNumero($row[$idxTotStock ?? (10 + $offset)] ?? 0);
    $vend    = (int) limpiarNumero($row[$idxVend ?? (11 + $offset)] ?? 0);
    
    // Stock restante disponible: Col 12 en Excel; si no viene, calcular (pTotIn - vend)
    $stockRaw = $row[$idxStock ?? (12 + $offset)] ?? null;
    if ($stockRaw !== null && $stockRaw !== '') {
        $stock = (int) limpiarNumero($stockRaw);
    } else if ($pTotIn > 0) {
        $stock = max(0, $pTotIn - $vend);
    } else {
        $stock = 0;
    }

    $reord   = (int) limpiarNumero($row[$idxReord ?? (13 + $offset)] ?? 5);
    $cong    = trim($row[$idxCong ?? (14 + $offset)] ?? '');

    // Calcular costo unitario exacto si no viene calculado
    if ($costPz <= 0 && $costCaj > 0 && $pzCaj > 0) {
        $costPz = round($costCaj / $pzCaj, 2);
    }
    $gananciaPorPieza = round($precio - $costPz, 2);

    return [
        'sku'               => $sku,
        'departamento'      => 'helados',
        'nombre'            => $nombre,
        'descripcion'       => trim($row[$idxDesc ?? (2 + $offset)] ?? ''),
        'marca'             => 'General',
        'fabricante'        => 'General',
        'categoria'         => 'Helados y Paletas',
        'edad_recomendada'  => '',
        'stock'             => $stock,
        'unidades_vendidas' => $vend,
        'costo'             => $costPz,
        'precio'            => $precio,
        'ganancia_unitaria' => $gananciaPorPieza,
        'estatus_apartado'  => 'Libre',
        'monto_anticipo'    => 0,
        'observaciones_pago'=> '',
        'presentacion_contenido' => trim($row[$idxPres ?? (3 + $offset)] ?? ''),
        'piezas_por_caja'        => $pzCaj,
        'cantidad_cajas'         => $cantCaj,
        'costo_total_caja'       => $costCaj,
        'costo_calculado_pieza'  => $costPz,
        'punto_reorden'          => $reord ?: 5,
        'numero_congelador'      => $cong,
        'unidad_medida'          => 'Pieza',
        'precio_mayoreo'         => 0,
        'margen_promedio_pct'    => 0,
        'valor_stock_costo'      => 0,
        'stock_minimo_alerta'    => $reord ?: 5,
        'estado_salud_stock'     => ($stock <= ($reord ?: 5)) ? 'Atención / Bajo' : 'Saludable',
    ];
}

// ── Función: Mapear fila de papelería con detección de encabezados ────────────
function mapearPapeleriaDinamico(array $row, array $headers): ?array {
    $idxSku    = obtenerIndiceColumna($headers, ['sku / código interno', 'sku / codigo interno', 'código sku', 'codigo sku', 'sku', 'código interno', 'codigo interno', 'código', 'codigo'], ['nombre', 'articulo', 'artículo', 'descripcion', 'descripción']);
    $idxNom    = obtenerIndiceColumna($headers, ['nombre del artículo', 'nombre del articulo', 'nombre del producto', 'nombre artículo', 'nombre articulo', 'artículo escolar', 'articulo escolar', 'artículo', 'articulo', 'producto', 'nombre'], ['sku', 'código', 'codigo', 'id', 'número', 'numero']);
    $idxDesc   = obtenerIndiceColumna($headers, ['descripción detallada del artículo', 'descripción detallada', 'descripcion detallada', 'descripción', 'descripcion', 'detalle'], ['nombre', 'subcategoría', 'subcategoria']);
    $idxCat    = obtenerIndiceColumna($headers, ['subcategoría específica', 'subcategoria especifica', 'subcategoría', 'subcategoria', 'categoría', 'categoria', 'clasificación'], ['artículo', 'articulo', 'descripción']);
    $idxMarca  = obtenerIndiceColumna($headers, ['marca o proveedor', 'marca / proveedor', 'marca', 'proveedor', 'fabricante'], ['subcategoría']);
    $idxUni    = obtenerIndiceColumna($headers, ['unidad de medida', 'unidad', 'medida', 'presentación'], ['costo', 'precio']);
    $idxCosto  = obtenerIndiceColumna($headers, ['costo unitario de compra', 'costo unitario compra', 'costo unitario', 'costo de compra', 'costo compra', 'costo'], ['total', 'precio', 'venta', 'mayoreo', 'menudeo', 'valor']);
    $idxMay    = obtenerIndiceColumna($headers, ['precio de venta mayoreo', 'precio venta mayoreo', 'precio mayoreo', 'mayoreo'], ['menudeo', 'costo']);
    $idxMen    = obtenerIndiceColumna($headers, ['precio venta público menudeo', 'precio venta publico menudeo', 'precio venta menudeo', 'precio venta público', 'precio venta publico', 'precio menudeo', 'menudeo', 'precio venta', 'precio'], ['mayoreo', 'costo']);
    $idxMarg   = obtenerIndiceColumna($headers, ['margen promedio (%)', 'margen promedio', 'margen pct', 'margen %', 'margen'], []);
    $idxInic   = obtenerIndiceColumna($headers, ['stock inicial registrado', 'stock inicial', 'cantidad inicial'], ['restante', 'disponible', 'vendidas', 'valor', 'mínimo']);
    $idxVend   = obtenerIndiceColumna($headers, ['unidades vendidas', 'piezas vendidas', 'total vendidas', 'vendidas'], ['restante', 'disponible', 'inicial', 'stock']);
    $idxStock  = obtenerIndiceColumna($headers, ['stock restante disponible', 'stock restante', 'stock disponible', 'restante disponible', 'stock actual'], ['inicial', 'total', 'vendidas', 'costo', 'valor', 'mínimo']);
    $idxVal    = obtenerIndiceColumna($headers, ['valor del stock restante a costo', 'valor stock restante costo', 'valor stock costo', 'valor stock', 'valor del stock'], []);
    $idxMin    = obtenerIndiceColumna($headers, ['stock mínimo de alerta', 'stock minimo de alerta', 'stock mínimo alerta', 'stock minimo alerta', 'stock mínimo', 'stock minimo', 'alerta'], ['inicial', 'restante', 'valor']);
    $idxSalud  = obtenerIndiceColumna($headers, ['estado de salud del stock', 'estado de salud stock', 'estado de salud', 'salud stock', 'salud'], []);

    $hasIdCol = is_numeric(trim($row[0] ?? '')) && !empty($row[1]) && !preg_match('/^[A-Z0-9\-]+$/i', trim($row[0]));
    $offset   = $hasIdCol ? 1 : 0;

    $skuRaw = trim($row[$idxSku ?? (0 + $offset)] ?? '');
    $nombre = trim($row[$idxNom ?? (1 + $offset)] ?? '');
    $sku    = normalizarSku($skuRaw, 'papeleria');

    if (empty($nombre) && empty($sku)) return null;
    if (empty($nombre)) $nombre = "Artículo " . $sku;

    $costo  = limpiarNumero($row[$idxCosto ?? (6 + $offset)] ?? 0);
    $precio = limpiarNumero($row[$idxMen ?? (8 + $offset)] ?? 0);
    $vend   = (int) limpiarNumero($row[$idxVend ?? (11 + $offset)] ?? 0);
    $stkInic = (int) limpiarNumero($row[$idxInic ?? (10 + $offset)] ?? 0);
    
    // Stock restante disponible: Col 12; si no viene, calcular (stkInic - vend)
    $stockRaw = $row[$idxStock ?? (12 + $offset)] ?? null;
    if ($stockRaw !== null && $stockRaw !== '') {
        $stock = (int) limpiarNumero($stockRaw);
    } else if ($stkInic > 0) {
        $stock = max(0, $stkInic - $vend);
    } else {
        $stock = 0;
    }

    $pMay = limpiarNumero($row[$idxMay ?? (7 + $offset)] ?? 0);
    $mPct = ($costo > 0 && $precio > 0) ? round((($precio - $costo) / $costo) * 100, 1) : limpiarNumero($row[$idxMarg ?? (9 + $offset)] ?? 0);
    $valC = limpiarNumero($row[$idxVal ?? (13 + $offset)] ?? ($stock * $costo));
    $sMin = (int) limpiarNumero($row[$idxMin ?? (14 + $offset)] ?? 10) ?: 10;
    $salud = trim($row[$idxSalud ?? (15 + $offset)] ?? '') ?: (($stock <= $sMin) ? 'Atención / Bajo' : 'Saludable');

    return [
        'sku'               => $sku,
        'departamento'      => 'papeleria',
        'nombre'            => $nombre,
        'descripcion'       => trim($row[$idxDesc ?? (2 + $offset)] ?? ''),
        'marca'             => trim($row[$idxMarca ?? (4 + $offset)] ?? 'General'),
        'fabricante'        => trim($row[$idxMarca ?? (4 + $offset)] ?? 'General'),
        'categoria'         => trim($row[$idxCat ?? (3 + $offset)] ?? 'Papelería'),
        'edad_recomendada'  => '',
        'stock'             => $stock,
        'unidades_vendidas' => $vend,
        'costo'             => $costo,
        'precio'            => $precio,
        'ganancia_unitaria' => max(0, $precio - $costo),
        'estatus_apartado'  => 'Libre',
        'monto_anticipo'    => 0,
        'observaciones_pago'=> '',
        'presentacion_contenido' => '',
        'piezas_por_caja'        => 0,
        'cantidad_cajas'         => 0,
        'costo_total_caja'       => 0,
        'costo_calculado_pieza'  => 0,
        'punto_reorden'          => 0,
        'numero_congelador'      => '',
        'unidad_medida'          => trim($row[$idxUni ?? (5 + $offset)] ?? 'Pieza') ?: 'Pieza',
        'precio_mayoreo'         => $pMay,
        'margen_promedio_pct'    => $mPct,
        'valor_stock_costo'      => $valC,
        'stock_minimo_alerta'    => $sMin,
        'estado_salud_stock'     => $salud,
    ];
}

// ── Función: Guardar Inteligente (Evita duplicados y distingue Nuevos/Actualizados/Sin Cambios) ──
function guardarProductoInteligente(mysqli $conn, array $p): string {
    $depto  = strtolower(trim($p['departamento']));
    $skuRaw = trim($p['sku']);
    $sku    = normalizarSku($skuRaw, $depto);
    $nombre = trim($p['nombre']);
    $desc   = trim($p['descripcion']);
    $cat    = trim($p['categoria']);
    $mar    = trim($p['marca']);
    $fab    = trim($p['fabricante']);
    $costo  = floatval($p['costo']);
    $precio = floatval($p['precio']);
    $stock  = intval($p['stock']);
    $vend   = intval($p['unidades_vendidas']);
    
    // Para helados: ganancia = precio_venta - costo_calculado_pieza
    // Para otros:   ganancia = precio_venta - costo_unitario
    $cPzTmp = floatval($p['costo_calculado_pieza'] ?? 0);
    if ($depto === 'helados' && $cPzTmp > 0) {
        $ganU = $precio - $cPzTmp;
    } else {
        $ganU = $precio - $costo;
    }

    $edad   = $p['edad_recomendada'] ?? '';
    $estat  = ($p['estatus_apartado'] ?? '') ?: 'Libre';
    $anti   = floatval($p['monto_anticipo'] ?? 0);
    $obs    = $p['observaciones_pago'] ?? '';
    $pres   = $p['presentacion_contenido'] ?? '';
    $pzCaj  = intval($p['piezas_por_caja'] ?? 1);
    $cant   = intval($p['cantidad_cajas'] ?? 0);
    $cCaj   = floatval($p['costo_total_caja'] ?? 0);
    $cPz    = floatval($p['costo_calculado_pieza'] ?? 0);
    $reord  = intval($p['punto_reorden'] ?? 5);
    $cong   = $p['numero_congelador'] ?? '';
    $uni    = ($p['unidad_medida'] ?? '') ?: 'Pieza';
    $pMay   = floatval($p['precio_mayoreo'] ?? 0);
    $mPct   = floatval($p['margen_promedio_pct'] ?? 0);
    $valC   = floatval($p['valor_stock_costo'] ?? 0);
    $sMin   = intval($p['stock_minimo_alerta'] ?? 10);
    $salud  = ($p['estado_salud_stock'] ?? '') ?: 'Saludable';

    // 1. Búsqueda inteligente del producto para evitar duplicaciones
    // Reunimos variantes posibles del SKU (con prefijo, sin prefijo, con ceros, sin ceros)
    $candidatosSku = array_values(array_unique(array_filter([$sku, $skuRaw])));
    if (preg_match('/\d+/', $sku, $mNum)) {
        $num = ltrim($mNum[0], '0');
        $candidatosSku[] = $num;
        $candidatosSku[] = (string)$mNum[0];
        if ($depto === 'helados') {
            $candidatosSku[] = 'H-' . $num;
            $candidatosSku[] = 'H-' . str_pad($num, 2, '0', STR_PAD_LEFT);
        } elseif ($depto === 'juguetes') {
            $candidatosSku[] = 'J-' . $num;
            $candidatosSku[] = 'J-' . str_pad($num, 2, '0', STR_PAD_LEFT);
        } elseif ($depto === 'papeleria') {
            $candidatosSku[] = 'PAP-' . $num;
            $candidatosSku[] = 'PAP-' . str_pad($num, 3, '0', STR_PAD_LEFT);
        }
    }
    $candidatosSku = array_values(array_unique(array_filter($candidatosSku)));

    // Construir consulta: Buscar por cualquiera de los SKUs candidatos O por Nombre exacto en el departamento
    $inSku = implode(',', array_fill(0, count($candidatosSku), '?'));
    $sqlFind = "SELECT id_producto, sku, departamento, nombre, descripcion, categoria, marca, costo, precio, stock, unidades_vendidas 
                FROM productos 
                WHERE sku IN ($inSku) 
                   OR (departamento = ? AND LOWER(TRIM(nombre)) = LOWER(TRIM(?)))
                ORDER BY (sku = ?) DESC, (LOWER(TRIM(nombre)) = LOWER(TRIM(?))) DESC, id_producto ASC 
                LIMIT 1";

    $stmtFind = $conn->prepare($sqlFind);
    if (!$stmtFind) {
        asegurarEstructuraTablas($conn);
        $stmtFind = $conn->prepare($sqlFind);
        if (!$stmtFind) return 'error';
    }

    $types = str_repeat('s', count($candidatosSku)) . 'ssss';
    $bindParams = array_merge($candidatosSku, [$depto, $nombre, $sku, $nombre]);
    $stmtFind->bind_param($types, ...$bindParams);
    $stmtFind->execute();
    $res = $stmtFind->get_result();
    $existente = ($res && $res->num_rows > 0) ? $res->fetch_assoc() : null;
    $stmtFind->close();

    if ($existente) {
        $idProd = intval($existente['id_producto']);
        // Usar el SKU normalizado si el existente tenía formato numérico o viejo
        $skuFinal = !empty($sku) ? $sku : ($existente['sku'] ?: $skuRaw);

        // 2. Verificar si hay cambios en los datos o cantidades
        $hayCambios = (
            trim($existente['sku']) !== $skuFinal ||
            trim($existente['nombre']) !== $nombre ||
            trim($existente['descripcion']) !== $desc ||
            trim($existente['categoria']) !== $cat ||
            trim($existente['marca']) !== $mar ||
            abs(floatval($existente['costo']) - $costo) > 0.009 ||
            abs(floatval($existente['precio']) - $precio) > 0.009 ||
            intval($existente['stock']) !== $stock ||
            intval($existente['unidades_vendidas']) !== $vend
        );

        // Si los datos son idénticos a los de la base de datos, omitir la carga
        if (!$hayCambios) {
            return 'sin_cambios';
        }

        // 3. Si hay cambios reales, actualizar en MySQL
        $stmtUp = $conn->prepare("UPDATE productos SET 
            sku=?, nombre=?, descripcion=?, categoria=?, marca=?, fabricante_proveedor=?, 
            costo=?, precio=?, ganancia_unitaria=?, stock=?, unidades_vendidas=?,
            edad_recomendada=?, estatus_apartado=?, monto_anticipo=?, observaciones_pago=?,
            presentacion_contenido=?, piezas_por_caja=?, cantidad_cajas=?, costo_total_caja=?, costo_calculado_pieza=?, punto_reorden=?, numero_congelador=?,
            unidad_medida=?, precio_mayoreo=?, margen_promedio_pct=?, valor_stock_costo=?, stock_minimo_alerta=?, estado_salud_stock=?
            WHERE id_producto = ?");
        
        if (!$stmtUp) {
            return 'error';
        }

        $stmtUp->bind_param("ssssssdddiissdssiidissddddisi",
            $skuFinal, $nombre, $desc, $cat, $mar, $fab,
            $costo, $precio, $ganU, $stock, $vend,
            $edad, $estat, $anti, $obs,
            $pres, $pzCaj, $cant, $cCaj, $cPz, $reord, $cong,
            $uni, $pMay, $mPct, $valC, $sMin, $salud,
            $idProd
        );
        $ok = $stmtUp->execute();
        $stmtUp->close();

        // Actualizar o sincronizar tabla departamental correspondiente
        if ($depto === 'juguetes') {
            $cantInic = $stock + $vend;
            $ganTot = $stock * $ganU;
            $chk = $conn->query("SELECT id_juguete FROM juguetes WHERE id_producto = $idProd LIMIT 1");
            if ($chk && $chk->num_rows > 0) {
                $conn->query("UPDATE juguetes SET 
                    sku='".$conn->real_escape_string($skuFinal)."',
                    producto='".$conn->real_escape_string($nombre)."',
                    descripcion_detallada='".$conn->real_escape_string($desc)."',
                    marca_licencia='".$conn->real_escape_string($mar)."',
                    fabricante='".$conn->real_escape_string($fab)."',
                    categoria_clasificacion='".$conn->real_escape_string($cat)."',
                    edad_recomendada='".$conn->real_escape_string($edad)."',
                    cantidad_inicial_ingresada=$cantInic,
                    unidades_vendidas=$vend,
                    costo_unitario_adquisicion=$costo,
                    precio_venta_publico=$precio,
                    ganancia_unitaria=$ganU,
                    ganancia_total_proyectada=$ganTot,
                    stock_restante=$stock,
                    estatus_apartado='".$conn->real_escape_string($estat)."',
                    monto_anticipo=$anti,
                    observaciones_pago='".$conn->real_escape_string($obs)."'
                    WHERE id_producto=$idProd");
            } else {
                $conn->query("INSERT INTO juguetes (id_producto, sku, producto, descripcion_detallada, marca_licencia, fabricante, categoria_clasificacion, edad_recomendada, cantidad_inicial_ingresada, unidades_vendidas, costo_unitario_adquisicion, precio_venta_publico, ganancia_unitaria, ganancia_total_proyectada, stock_restante, estatus_apartado, monto_anticipo, observaciones_pago)
                    VALUES ($idProd, '".$conn->real_escape_string($skuFinal)."', '".$conn->real_escape_string($nombre)."', '".$conn->real_escape_string($desc)."', '".$conn->real_escape_string($mar)."', '".$conn->real_escape_string($fab)."', '".$conn->real_escape_string($cat)."', '".$conn->real_escape_string($edad)."', $cantInic, $vend, $costo, $precio, $ganU, $ganTot, $stock, '".$conn->real_escape_string($estat)."', $anti, '".$conn->real_escape_string($obs)."')");
            }
        } else if ($depto === 'helados') {
            $pTot = $stock + $vend;
            $chk = $conn->query("SELECT id_helado FROM helados WHERE id_producto = $idProd LIMIT 1");
            if ($chk && $chk->num_rows > 0) {
                $conn->query("UPDATE helados SET 
                    sku='".$conn->real_escape_string($skuFinal)."',
                    nombre_helado_paleta='".$conn->real_escape_string($nombre)."',
                    descripcion_detallada='".$conn->real_escape_string($desc)."',
                    presentacion_contenido='".$conn->real_escape_string($pres)."',
                    piezas_por_caja=$pzCaj,
                    cantidad_cajas_ingresadas=$cant,
                    costo_total_caja=$cCaj,
                    costo_calculado_pieza=$cPz,
                    precio_venta_publico_pieza=$precio,
                    ganancia_por_pieza=$ganU,
                    piezas_totales_stock=$pTot,
                    piezas_vendidas=$vend,
                    stock_restante=$stock,
                    punto_reorden=$reord,
                    numero_congelador='".$conn->real_escape_string($cong)."'
                    WHERE id_producto=$idProd");
            } else {
                $conn->query("INSERT INTO helados (id_producto, sku, nombre_helado_paleta, descripcion_detallada, presentacion_contenido, piezas_por_caja, cantidad_cajas_ingresadas, costo_total_caja, costo_calculado_pieza, precio_venta_publico_pieza, ganancia_por_pieza, piezas_totales_stock, piezas_vendidas, stock_restante, punto_reorden, numero_congelador)
                    VALUES ($idProd, '".$conn->real_escape_string($skuFinal)."', '".$conn->real_escape_string($nombre)."', '".$conn->real_escape_string($desc)."', '".$conn->real_escape_string($pres)."', $pzCaj, $cant, $cCaj, $cPz, $precio, $ganU, $pTot, $vend, $stock, $reord, '".$conn->real_escape_string($cong)."')");
            }
        } else if ($depto === 'papeleria') {
            $stkInic = $stock + $vend;
            $chk = $conn->query("SELECT id_papeleria FROM papeleria WHERE id_producto = $idProd LIMIT 1");
            if ($chk && $chk->num_rows > 0) {
                $conn->query("UPDATE papeleria SET 
                    sku='".$conn->real_escape_string($skuFinal)."',
                    nombre_articulo='".$conn->real_escape_string($nombre)."',
                    descripcion_detallada='".$conn->real_escape_string($desc)."',
                    subcategoria_especifica='".$conn->real_escape_string($cat)."',
                    marca_proveedor='".$conn->real_escape_string($mar)."',
                    unidad_medida='".$conn->real_escape_string($uni)."',
                    costo_unitario_compra=$costo,
                    precio_venta_mayoreo=$pMay,
                    precio_venta_menudeo=$precio,
                    margen_promedio_pct=$mPct,
                    stock_inicial_registrado=$stkInic,
                    unidades_vendidas=$vend,
                    stock_restante_disponible=$stock,
                    valor_stock_costo=$valC,
                    stock_minimo_alerta=$sMin,
                    estado_salud_stock='".$conn->real_escape_string($salud)."'
                    WHERE id_producto=$idProd");
            } else {
                $conn->query("INSERT INTO papeleria (id_producto, sku, nombre_articulo, descripcion_detallada, subcategoria_especifica, marca_proveedor, unidad_medida, costo_unitario_compra, precio_venta_mayoreo, precio_venta_menudeo, margen_promedio_pct, stock_inicial_registrado, unidades_vendidas, stock_restante_disponible, valor_stock_costo, stock_minimo_alerta, estado_salud_stock)
                    VALUES ($idProd, '".$conn->real_escape_string($skuFinal)."', '".$conn->real_escape_string($nombre)."', '".$conn->real_escape_string($desc)."', '".$conn->real_escape_string($cat)."', '".$conn->real_escape_string($mar)."', '".$conn->real_escape_string($uni)."', $costo, $pMay, $precio, $mPct, $stkInic, $vend, $stock, $valC, $sMin, '".$conn->real_escape_string($salud)."')");
            }
        }

        return $ok ? 'actualizado' : 'error';

    } else {
        // 4. Inserción de Producto Nuevo en MySQL (con SKU normalizado)
        $skuFinal = !empty($sku) ? $sku : $skuRaw;
        $stmtIns = $conn->prepare("INSERT INTO productos
            (sku, departamento, nombre, descripcion, categoria, marca, fabricante_proveedor,
             costo, precio, ganancia_unitaria, stock, unidades_vendidas,
             edad_recomendada, estatus_apartado, monto_anticipo, observaciones_pago,
             presentacion_contenido, piezas_por_caja, cantidad_cajas, costo_total_caja,
             costo_calculado_pieza, punto_reorden, numero_congelador,
             unidad_medida, precio_mayoreo, margen_promedio_pct,
             valor_stock_costo, stock_minimo_alerta, estado_salud_stock)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
        
        if (!$stmtIns) {
            return 'error';
        }

        $stmtIns->bind_param("sssssssdddiissdssiidissddddis",
            $skuFinal, $depto, $nombre, $desc, $cat, $mar, $fab,
            $costo, $precio, $ganU, $stock, $vend,
            $edad, $estat, $anti, $obs,
            $pres, $pzCaj, $cant, $cCaj, $cPz, $reord, $cong,
            $uni, $pMay, $mPct, $valC, $sMin, $salud
        );
        $ok = $stmtIns->execute();
        $newId = $conn->insert_id;
        $stmtIns->close();

        if ($ok && $newId > 0) {
            if ($depto === 'juguetes') {
                $cantInic = $stock + $vend; $ganTot = $stock * $ganU;
                $conn->query("INSERT INTO juguetes (id_producto, sku, producto, descripcion_detallada, marca_licencia, fabricante, categoria_clasificacion, edad_recomendada, cantidad_inicial_ingresada, unidades_vendidas, costo_unitario_adquisicion, precio_venta_publico, ganancia_unitaria, ganancia_total_proyectada, stock_restante, estatus_apartado, monto_anticipo, observaciones_pago)
                    VALUES ($newId, '".$conn->real_escape_string($skuFinal)."', '".$conn->real_escape_string($nombre)."', '".$conn->real_escape_string($desc)."', '".$conn->real_escape_string($mar)."', '".$conn->real_escape_string($fab)."', '".$conn->real_escape_string($cat)."', '".$conn->real_escape_string($edad)."', $cantInic, $vend, $costo, $precio, $ganU, $ganTot, $stock, '".$conn->real_escape_string($estat)."', $anti, '".$conn->real_escape_string($obs)."')");
            } else if ($depto === 'helados') {
                $pTot = $stock + $vend;
                $conn->query("INSERT INTO helados (id_producto, sku, nombre_helado_paleta, descripcion_detallada, presentacion_contenido, piezas_por_caja, cantidad_cajas_ingresadas, costo_total_caja, costo_calculado_pieza, precio_venta_publico_pieza, ganancia_por_pieza, piezas_totales_stock, piezas_vendidas, stock_restante, punto_reorden, numero_congelador)
                    VALUES ($newId, '".$conn->real_escape_string($skuFinal)."', '".$conn->real_escape_string($nombre)."', '".$conn->real_escape_string($desc)."', '".$conn->real_escape_string($pres)."', $pzCaj, $cant, $cCaj, $cPz, $precio, $ganU, $pTot, $vend, $stock, $reord, '".$conn->real_escape_string($cong)."')");
            } else if ($depto === 'papeleria') {
                $stkInic = $stock + $vend;
                $conn->query("INSERT INTO papeleria (id_producto, sku, nombre_articulo, descripcion_detallada, subcategoria_especifica, marca_proveedor, unidad_medida, costo_unitario_compra, precio_venta_mayoreo, precio_venta_menudeo, margen_promedio_pct, stock_inicial_registrado, unidades_vendidas, stock_restante_disponible, valor_stock_costo, stock_minimo_alerta, estado_salud_stock)
                    VALUES ($newId, '".$conn->real_escape_string($skuFinal)."', '".$conn->real_escape_string($nombre)."', '".$conn->real_escape_string($desc)."', '".$conn->real_escape_string($cat)."', '".$conn->real_escape_string($mar)."', '".$conn->real_escape_string($uni)."', $costo, $pMay, $precio, $mPct, $stkInic, $vend, $stock, $valC, $sMin, '".$conn->real_escape_string($salud)."')");
            }
            return 'insertado';
        }
        return 'error';
    }
}

// ════════════════════════════════════════════════════════════════════════════════
// PROCESAMIENTO DEL FORMULARIO POST
// ════════════════════════════════════════════════════════════════════════════════
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['archivo_excel'])) {
    if (!validarTokenCSRF($_POST['csrf_token'] ?? null)) {
        $mensajeResultado = '❌ Acción bloqueada: Token de seguridad CSRF no válido o expirado.';
        $tipoAlerta       = 'error';
    } else {
        $archivoTmp      = $_FILES['archivo_excel']['tmp_name'];
        $nombreOriginal  = $_FILES['archivo_excel']['name'];
    $extension       = strtolower(pathinfo($nombreOriginal, PATHINFO_EXTENSION));

    if (empty($archivoTmp) || !is_uploaded_file($archivoTmp)) {
        $mensajeResultado = 'Por favor selecciona un archivo Excel (.xlsx) o CSV válido.';
        $tipoAlerta       = 'error';

    } elseif (!in_array($extension, ['xlsx', 'csv', 'xls', 'txt'])) {
        $mensajeResultado = 'Formato no compatible. Sube un archivo .xlsx, .xls o .csv.';
        $tipoAlerta       = 'error';

    } else {

        // ── PASO 1: Leer el archivo ───────────────────────────────────────────
        if ($extension === 'xlsx' || $extension === 'xls') {
            $hojas = XLSXEngine::leerXLSXTodasLasHojas($archivoTmp);
        } else {
            $hojas = [];
            $handle = fopen($archivoTmp, 'r');
            if ($handle) {
                $filasCsv = [];
                while (($row = fgetcsv($handle, 2000, ',')) !== false) {
                    $filasCsv[] = $row;
                }
                fclose($handle);
                $hojas['csv'] = $filasCsv;
            }
        }

        if (empty($hojas)) {
            $mensajeResultado = 'No se pudo leer el archivo. Verifica que sea un Excel (.xlsx) válido.';
            $tipoAlerta       = 'error';
        } else {

            $totNuevos = 0;
            $totActualizados = 0;
            $totSinCambios = 0;
            $totErrores = 0;

            // ── PASO 2: Analizar cada hoja y determinar departamento ──────────
            foreach ($hojas as $sheetName => $filasRaw) {

                if (empty($filasRaw)) continue;

                $headerRow    = array_values($filasRaw[0]);
                $departamento = detectarDepartamento($headerRow, $sheetName);

                $logAnalisis[] = [
                    'hoja'   => $sheetName,
                    'depto'  => $departamento,
                    'filas'  => count($filasRaw) - 1,
                    'cols'   => count($headerRow),
                    'header' => implode(', ', array_slice($headerRow, 0, 4)) . '...',
                ];

                if ($departamento === 'desconocido') continue;

                // ── PASO 3: Procesar filas de manera inteligente ──────────────
                $contDep = ['nuevos' => 0, 'actualizados' => 0, 'sin_cambios' => 0, 'omitidos' => 0, 'errores' => 0];

                for ($i = 1; $i < count($filasRaw); $i++) {
                    $row = array_values($filasRaw[$i]);

                    // Fila vacía o encabezado duplicado
                    $skuCell = strtolower(trim($row[0] ?? ''));
                    $nomCell = strtolower(trim($row[1] ?? ''));
                    if (empty($skuCell) && empty($nomCell)) {
                        $contDep['omitidos']++;
                        continue;
                    }
                    $esEncabezado = (str_contains($skuCell, 'sku') || str_contains($skuCell, 'código') || str_contains($skuCell, 'codigo')) &&
                                    (str_contains($nomCell, 'nombre') || str_contains($nomCell, 'producto') || str_contains($nomCell, 'artículo') || str_contains($nomCell, 'articulo'));
                    if ($esEncabezado) {
                        $contDep['omitidos']++;
                        continue;
                    }

                    $producto = null;
                    switch ($departamento) {
                        case 'juguetes':  $producto = mapearJugueteDinamico($row, $headerRow);   break;
                        case 'helados':   $producto = mapearHeladoDinamico($row, $headerRow);    break;
                        case 'papeleria': $producto = mapearPapeleriaDinamico($row, $headerRow); break;
                    }

                    if ($producto === null) {
                        $contDep['omitidos']++;
                        continue;
                    }

                    if ($dbConectado) {
                        $resAccion = guardarProductoInteligente($conexion, $producto);
                        if ($resAccion === 'insertado') {
                            $contDep['nuevos']++;
                            $totNuevos++;
                        } else if ($resAccion === 'actualizado') {
                            $contDep['actualizados']++;
                            $totActualizados++;
                        } else if ($resAccion === 'sin_cambios') {
                            $contDep['sin_cambios']++;
                            $totSinCambios++;
                        } else {
                            $contDep['errores']++;
                            $totErrores++;
                        }
                    } else {
                        $contDep['nuevos']++;
                        $totNuevos++;
                    }
                }

                $resumenImport[] = [
                    'hoja'        => $sheetName,
                    'departamento'=> $departamento,
                    'nuevos'      => $contDep['nuevos'],
                    'actualizados'=> $contDep['actualizados'],
                    'sin_cambios' => $contDep['sin_cambios'],
                    'omitidos'    => $contDep['omitidos'],
                    'errores'     => $contDep['errores'],
                ];
            }

            $totalProcesados = $totNuevos + $totActualizados + $totSinCambios;
            if ($totalProcesados > 0) {
                if ($totNuevos === 0 && $totActualizados === 0 && $totSinCambios > 0) {
                    $mensajeResultado = "✅ El archivo fue analizado: Todos los {$totSinCambios} productos ya estaban actualizados e idénticos en MySQL (Omitidos sin cambios redundantes).";
                } else {
                    $mensajeResultado = "✅ Carga completada en MySQL: {$totNuevos} nuevos agregados, {$totActualizados} actualizados con cambios, {$totSinCambios} omitidos sin cambios." .
                        ($totErrores > 0 ? " ⚠️ ({$totErrores} filas con error)." : "");
                }
                $tipoAlerta = 'exito';
            } else {
                $mensajeResultado = 'No se encontraron filas de productos válidas en el archivo subido.';
                $tipoAlerta = 'error';
            }
        }
    }
    }
}
?>
<!DOCTYPE html>
<html lang="es-mx">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Importación Masiva desde Excel - StockMaster POS</title>
    <!-- Hojas de estilos del sistema -->
    <?php $archivosCss = ['styles', 'app-enterprise', 'importar-excel']; include __DIR__ . '/../componentes/cargador_css.php'; ?>
    <!-- Hoja de estilos modular para la importación desde Excel -->
    <!-- Librería externa de íconos Lucide -->
    <script src="../js/vendor/lucide.min.js?v=0.469.0" integrity="sha384-hJnF5AwidE18GSWTAGHv3ByzzvfNZ1Tcx5y1UUV3WkauuMCEzBJBMSwSt/PUPXnM"></script>
    <!-- Script de cabecera -->
    <script src="../js/app-header.js?v=<?php echo defined('STOCKMASTER_APP_VERSION') ? STOCKMASTER_APP_VERSION : '3.0.0'; ?>"></script>
</head>
<body>
    <?php include __DIR__ . '/../componentes/cabecera.php'; ?>

    <div class="layout-inferior">
        <!-- Barra lateral de navegación modular -->
        <?php include __DIR__ . '/../componentes/sidebar.php'; ?>

        <main class="area-trabajo">
            <div class="cintillo">
                <p>Importación Masiva Inteligente — Detecta automáticamente Juguetes, Helados o Papelería, actualiza existencias y omite datos repetidos.</p>
            </div>

            <div class="contenido">

                <!-- Encabezado -->
                <div class="dashboard-header" style="display:flex;justify-content:space-between;align-items:flex-start;gap:20px;flex-wrap:wrap;margin-bottom:24px;">
                    <div>
                        <h2>Importación Masiva desde Excel 📥</h2>
                        <p>Sube un archivo <strong>.xlsx</strong> con una o varias hojas. El sistema actualiza cantidades modificadas y omite registros ya existentes sin cambios.</p>
                    </div>
                </div>

                <!-- Resultado de importación -->
                <?php if (!empty($mensajeResultado)): ?>
                <div style="padding:14px 20px;border-radius:12px;margin-bottom:20px;font-size:14px;font-weight:600;
                            background:<?php echo ($tipoAlerta === 'exito') ? 'rgba(16,185,129,.15)' : 'rgba(239,68,68,.15)'; ?>;
                            color:<?php echo ($tipoAlerta === 'exito') ? '#10b981' : '#ef4444'; ?>;
                            border:1px solid <?php echo ($tipoAlerta === 'exito') ? '#10b981' : '#ef4444'; ?>;">
                    <?php echo htmlspecialchars($mensajeResultado); ?>
                </div>
                <?php endif; ?>

                <!-- Log de análisis de hojas -->
                <?php if (!empty($logAnalisis)): ?>
                <div class="panel-box" style="margin-bottom:20px;">
                    <div class="panel-title">
                        <div class="panel-title-text"><i data-lucide="search" style="width:18px;height:18px;color:var(--accent);"></i> Análisis del Archivo Subido</div>
                        <span class="badge-status"><?php echo count($logAnalisis); ?> hoja(s) detectadas</span>
                    </div>
                    <table class="resumen-tabla" style="margin-top:10px;">
                        <thead>
                            <tr>
                                <th>Hoja / Pestaña</th>
                                <th>Departamento Detectado</th>
                                <th>Columnas</th>
                                <th>Filas de Datos</th>
                                <th>Encabezados (primeros 4)</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($logAnalisis as $log): ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($log['hoja']); ?></strong></td>
                                <td>
                                    <?php
                                    $icono = ['juguetes' => '🧸', 'helados' => '🍦', 'papeleria' => '✏️', 'desconocido' => '❓'];
                                    $ic = $icono[$log['depto']] ?? '❓';
                                    ?>
                                    <span class="depto-badge badge-<?php echo $log['depto']; ?>">
                                        <?php echo $ic . ' ' . ucfirst($log['depto']); ?>
                                    </span>
                                </td>
                                <td><?php echo (int)$log['cols']; ?></td>
                                <td><?php echo (int)$log['filas']; ?></td>
                                <td style="color:var(--color-texto-suave);font-size:11px;"><?php echo htmlspecialchars($log['header']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>

                <!-- Reporte Detallado de Importación Inteligente -->
                <?php if (!empty($resumenImport)): ?>
                <div class="panel-box" style="margin-bottom:20px;">
                    <div class="panel-title">
                        <div class="panel-title-text"><i data-lucide="check-circle-2" style="width:18px;height:18px;color:#10b981;"></i> Reporte de Carga en MySQL</div>
                    </div>
                    <table class="resumen-tabla" style="margin-top:10px;">
                        <thead>
                            <tr>
                                <th>Departamento</th>
                                <th style="color:#10b981;">🆕 Nuevos Insertados</th>
                                <th style="color:#f59e0b;">🔄 Cantidades Actualizadas</th>
                                <th style="color:var(--color-texto-suave);">⏭️ Sin Cambios (Omitidos)</th>
                                <th style="color:var(--color-texto-suave);">📋 Filas Vacías Omitidas</th>
                                <th style="color:#ef4444;">❌ Errores</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($resumenImport as $res): ?>
                            <tr>
                                <td>
                                    <?php
                                    $icono = ['juguetes' => '🧸', 'helados' => '🍦', 'papeleria' => '✏️'];
                                    $ic = $icono[$res['departamento']] ?? '📦';
                                    echo $ic . ' <strong>' . ucfirst(htmlspecialchars($res['departamento'])) . '</strong>';
                                    echo '<br><small style="color:var(--color-texto-suave);">Hoja: ' . htmlspecialchars($res['hoja']) . '</small>';
                                    ?>
                                </td>
                                <td style="color:#10b981;font-weight:700;"><?php echo (int)$res['nuevos']; ?></td>
                                <td style="color:#f59e0b;font-weight:700;"><?php echo (int)$res['actualizados']; ?></td>
                                <td style="color:var(--color-texto-suave);"><?php echo (int)$res['sin_cambios']; ?></td>
                                <td style="color:var(--color-texto-suave);"><?php echo (int)$res['omitidos']; ?></td>
                                <td style="color:#ef4444;"><?php echo (int)$res['errores']; ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>

                <!-- Panel principal: upload + cómo funciona -->
                <div class="import-grid">

                    <!-- Zona de carga -->
                    <div class="panel-box">
                        <div class="panel-title">
                            <div class="panel-title-text"><i data-lucide="file-up" style="width:20px;height:20px;color:var(--accent);"></i> Seleccionar Archivo Excel</div>
                            <span class="badge-status">Formato .XLSX / CSV</span>
                        </div>

                        <form action="importar_excel.php" method="POST" enctype="multipart/form-data" style="margin-top:14px;">
                            <?php echo campoTokenCSRF(); ?>
                            <div class="upload-zone" id="upload-zone-excel">
                                <i data-lucide="file-spreadsheet" style="width:48px;height:48px;color:var(--accent);margin-bottom:12px;"></i>
                                <p style="font-size:14px;font-weight:700;color:var(--color-texto);margin-bottom:6px;">Arrastra tu archivo aquí</p>
                                <p style="font-size:12px;color:var(--color-texto-suave);">o haz clic para seleccionar desde tu equipo</p>
                                <input type="file" id="inp-excel" name="archivo_excel" accept=".xlsx,.xls,.csv,.txt" required>
                                <div id="file-name-label" style="display:none;"></div>
                            </div>

                            <!-- Badges de capacidad -->
                            <div style="margin:16px 0;padding:12px 14px;background:rgba(255,255,255,.03);border-radius:10px;border:1px solid var(--color-borde);">
                                <p style="font-size:11px;font-weight:700;color:var(--color-texto-suave);margin-bottom:8px;text-transform:uppercase;letter-spacing:.5px;">El importador detecta automáticamente:</p>
                                <div style="display:flex;flex-wrap:wrap;gap:6px;">
                                    <span class="depto-badge badge-juguetes">🧸 Juguetes</span>
                                    <span class="depto-badge badge-helados">🍦 Helados</span>
                                    <span class="depto-badge badge-papeleria">✏️ Papelería</span>
                                    <span class="depto-badge" style="background:rgba(16,185,129,.15);color:#10b981;">📋 Multi-hoja</span>
                                </div>
                            </div>

                            <button type="submit" id="btn-submit-import" class="btn-primario" style="width:100%;padding:13px;font-size:14px;font-weight:700;display:flex;align-items:center;justify-content:center;gap:8px;">
                                <i data-lucide="database" style="width:18px;height:18px;"></i> Analizar e Importar a MySQL
                            </button>
                        </form>
                    </div>

                    <!-- Cómo funciona -->
                    <div class="panel-box">
                        <div class="panel-title">
                            <div class="panel-title-text"><i data-lucide="zap" style="width:20px;height:20px;color:#f59e0b;"></i> ¿Cómo funciona?</div>
                            <span class="badge-status" style="color:#f59e0b;">Detección Automática</span>
                        </div>
                        <div style="margin-top:14px;">
                            <div class="step-box">
                                <div class="step-num">1</div>
                                <div class="step-txt">
                                    <h4>Análisis de Encabezados</h4>
                                    <p>El sistema lee los títulos de las columnas de cada hoja y determina si contiene Juguetes, Helados o Papelería. El orden no importa.</p>
                                </div>
                            </div>
                            <div class="step-box">
                                <div class="step-num">2</div>
                                <div class="step-txt">
                                    <h4>Comparación Inteligente con BD</h4>
                                    <p>Compara las existencias y precios con los de MySQL. Si el producto no tiene cambios, se omite para evitar duplicados.</p>
                                </div>
                            </div>
                            <div class="step-box">
                                <div class="step-num">3</div>
                                <div class="step-txt">
                                    <h4>Actualización de Cantidades</h4>
                                    <p>Si cambiaste el stock o precio en el Excel, se actualiza de inmediato en MySQL tanto en la tabla general como en la departamental.</p>
                                </div>
                            </div>
                            <div class="step-box">
                                <div class="step-num">4</div>
                                <div class="step-txt">
                                    <h4>Reporte Detallado</h4>
                                    <p>Al terminar verás cuántos productos fueron insertados como nuevos, cuántos actualizados y cuántos omitidos sin cambios.</p>
                                </div>
                            </div>
                        </div>
                        <a href="importar_excel.php?action=download_template" class="btn-secundario"
                           style="display:flex;align-items:center;justify-content:center;gap:8px;text-decoration:none;padding:10px;font-size:13px;font-weight:600;margin-top:14px;">
                            <i data-lucide="download" style="width:16px;height:16px;"></i> Descargar Plantilla Oficial (.xlsx)
                        </a>
                    </div>

                </div>

                <!-- ════════════════════════════════════════════════════════════════ -->
                <!-- BARRAS DE PROGRESO EJECUTIVAS (JUGUETES, HELADOS, PAPELERÍA)    -->
                <!-- ════════════════════════════════════════════════════════════════ -->
                <div id="progress-container" class="panel-box" style="display:none; margin-top:20px; border:1px solid rgba(204,255,0,0.35); background: linear-gradient(180deg, rgba(15,23,42,0.95) 0%, rgba(15,23,42,0.85) 100%); box-shadow: 0 16px 36px rgba(0,0,0,0.5); backdrop-filter: blur(14px);">
                    
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:18px; border-bottom:1px solid rgba(255,255,255,0.08); padding-bottom:14px; flex-wrap:wrap; gap:10px;">
                        <div style="display:flex; align-items:center; gap:12px;">
                            <div class="pulse-indicator"></div>
                            <div>
                                <h3 style="margin:0; font-size:15px; font-weight:700; color:#f8fafc; letter-spacing:0.3px;">
                                    Procesando Archivo e Importación en MySQL
                                </h3>
                                <p style="margin:2px 0 0 0; font-size:12px; color:#94a3b8;" id="progress-general-status">
                                    Analizando estructura, validando existencias y sincronizando registros...
                                </p>
                            </div>
                        </div>
                        <span class="badge-status" style="background:rgba(204,255,0,0.15); color:#ccff00; border:1px solid rgba(204,255,0,0.3); font-weight:700; display:inline-flex; align-items:center; gap:6px; padding:5px 12px;">
                            <i data-lucide="loader-2" class="lucide-spin" style="width:13px; height:13px;"></i> En ejecución
                        </span>
                    </div>

                    <div style="display:flex; flex-direction:column; gap:14px;">
                        
                        <!-- 1. Juguetes -->
                        <div class="depto-progress-item">
                            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px;">
                                <div style="display:flex; align-items:center; gap:8px;">
                                    <span style="font-size:16px;">🧸</span>
                                    <span style="font-size:13px; font-weight:700; color:#f8fafc;">Departamento de Juguetes</span>
                                    <span id="txt-status-juguetes" style="font-size:11px; color:#c084fc; font-weight:600; background:rgba(168,85,247,0.15); padding:2px 8px; border-radius:4px; border:1px solid rgba(168,85,247,0.3);">En espera...</span>
                                </div>
                                <span id="pct-juguetes" style="font-size:12px; font-weight:700; color:#cbd5e1; font-family:monospace;">0%</span>
                            </div>
                            <div class="exec-progress-track">
                                <div id="bar-juguetes" class="exec-progress-bar bar-juguetes-bg" style="width: 0%;"></div>
                            </div>
                        </div>

                        <!-- 2. Helados -->
                        <div class="depto-progress-item">
                            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px;">
                                <div style="display:flex; align-items:center; gap:8px;">
                                    <span style="font-size:16px;">🍦</span>
                                    <span style="font-size:13px; font-weight:700; color:#f8fafc;">Departamento de Helados y Paletas</span>
                                    <span id="txt-status-helados" style="font-size:11px; color:#38bdf8; font-weight:600; background:rgba(56,189,248,0.15); padding:2px 8px; border-radius:4px; border:1px solid rgba(56,189,248,0.3);">En espera...</span>
                                </div>
                                <span id="pct-helados" style="font-size:12px; font-weight:700; color:#cbd5e1; font-family:monospace;">0%</span>
                            </div>
                            <div class="exec-progress-track">
                                <div id="bar-helados" class="exec-progress-bar bar-helados-bg" style="width: 0%;"></div>
                            </div>
                        </div>

                        <!-- 3. Papelería -->
                        <div class="depto-progress-item">
                            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px;">
                                <div style="display:flex; align-items:center; gap:8px;">
                                    <span style="font-size:16px;">✏️</span>
                                    <span style="font-size:13px; font-weight:700; color:#f8fafc;">Departamento de Papelería y Arte</span>
                                    <span id="txt-status-papeleria" style="font-size:11px; color:#fbbf24; font-weight:600; background:rgba(245,158,11,0.15); padding:2px 8px; border-radius:4px; border:1px solid rgba(245,158,11,0.3);">En espera...</span>
                                </div>
                                <span id="pct-papeleria" style="font-size:12px; font-weight:700; color:#cbd5e1; font-family:monospace;">0%</span>
                            </div>
                            <div class="exec-progress-track">
                                <div id="bar-papeleria" class="exec-progress-bar bar-papeleria-bg" style="width: 0%;"></div>
                            </div>
                        </div>

                    </div>
                </div>

            </div>
        </main>
    </div>

    <footer class="pie-pagina" style="display:flex;justify-content:space-between;align-items:center;padding:16px 30px;">
        <p>&copy; <?php echo date('Y'); ?> StockMaster POS. Todos los derechos reservados.</p>
    </footer>

    <!-- Controlador JavaScript modular para Importación desde Excel -->
    <script src="../js/importar-excel.js?v=<?php echo defined('STOCKMASTER_APP_VERSION') ? STOCKMASTER_APP_VERSION : '3.0.0'; ?>"></script>
</body>
</html>
