<?php
// Inventario/promos.php - Centro de Control Comercial: Promociones y Códigos de Descuento.
// ACCESO EXCLUSIVO: Solo Administradores y Super Administradores (rol: admin, root, superadmin).

// 1. Iniciar sesión segura de PHP
require_once __DIR__ . '/../auth/seguridad.php';
iniciarSesionSegura();
aplicarCabecerasAntiCacheDinamico();

// 2. Validación estricta de privilegios de Administrador
$rolActual = strtolower($_SESSION['usuario']['rol'] ?? '');
$esAdmin = in_array($rolActual, ['admin', 'root', 'superadmin', 'super_admin']);

if (!$esAdmin) {
    header('Location: ../index.php');
    exit;
}

$nombreAdmin = $_SESSION['usuario']['nombre'] ?? 'Administrador';

// 3. Conexión a la base de datos MySQL
$dbConectado = false;
$mensajeAlerta = '';
$tipoAlerta = 'success';

if (file_exists(__DIR__ . '/../auth/conexion.php')) {
    include_once __DIR__ . '/../auth/conexion.php';
    if (isset($conexion) && !$conexion->connect_error) {
        $dbConectado = true;
        exigirAccesoAdmin($conexion, false, '../index.php', true);
    }
}

// 4. Auto-aprovisionamiento defensivo de tablas y columnas (Self-Healing Schema)
if ($dbConectado) {
    // Columnas ampliadas en promociones
    $colsPromos = [
        "precio_original" => "DECIMAL(10,2) NULL",
        "precio_promocional" => "DECIMAL(10,2) NULL",
        "descuento_porcentaje" => "DECIMAL(5,2) NULL",
        "tipo_promocion" => "ENUM('precio_fijo', 'porcentaje', '2x1', 'liquidacion') NOT NULL DEFAULT 'precio_fijo'",
        "fecha_inicio" => "DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP",
        "fecha_fin" => "DATETIME NULL",
        "limite_por_cuenta" => "TINYINT(1) NOT NULL DEFAULT 1",
        "stock_promo" => "INT NULL",
        "usos_actuales" => "INT NOT NULL DEFAULT 0"
    ];
    foreach ($colsPromos as $col => $tipo) {
        $chk = $conexion->query("SHOW COLUMNS FROM promociones LIKE '$col'");
        if ($chk && $chk->num_rows == 0) {
            @$conexion->query("ALTER TABLE promociones ADD COLUMN `$col` $tipo");
        }
    }

    // Tabla de auditoría antifraude (1 canje por cuenta)
    @$conexion->query("CREATE TABLE IF NOT EXISTS `promociones_historial_uso` (
        `id_uso` INT AUTO_INCREMENT PRIMARY KEY,
        `id_promocion` INT NOT NULL,
        `id_usuario` INT NOT NULL,
        `fecha_canje` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        `ip_origen` VARCHAR(45) NULL,
        UNIQUE KEY `uk_promo_usuario` (`id_promocion`, `id_usuario`),
        KEY `idx_promo` (`id_promocion`),
        KEY `idx_usuario` (`id_usuario`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

    // Asegurar notificaciones_descuentos para cupones
    @$conexion->query("CREATE TABLE IF NOT EXISTS `notificaciones_descuentos` (
        `id_alerta` INT NOT NULL AUTO_INCREMENT,
        `titulo` VARCHAR(120) NOT NULL,
        `mensaje` TEXT NOT NULL,
        `tipo` ENUM('promocion_general','nuevo_cliente','cupon_cuenta') NOT NULL DEFAULT 'promocion_general',
        `codigo_cupon` VARCHAR(50) DEFAULT NULL,
        `descuento_porcentaje` DECIMAL(5,2) DEFAULT NULL,
        `descuento_monto` DECIMAL(10,2) DEFAULT NULL,
        `solo_por_cuenta` TINYINT(1) NOT NULL DEFAULT 0,
        `solo_nuevos_clientes` TINYINT(1) NOT NULL DEFAULT 0,
        `fecha_inicio` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `fecha_fin` DATETIME DEFAULT NULL,
        `estado` ENUM('activo','inactivo') NOT NULL DEFAULT 'activo',
        `creado_por` VARCHAR(100) DEFAULT NULL,
        `fecha_creacion` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id_alerta`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");
}

// 5. Procesamiento de Solicitudes POST (CRUD y Acciones Rápidas)
$tabActiva = (isset($_GET['tab']) && $_GET['tab'] === 'cupones') ? 'cupones' : 'promos';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $dbConectado) {
    if (!validarTokenCSRF($_POST['csrf_token'] ?? null)) {
        $mensajeAlerta = "❌ Acción bloqueada: Token de seguridad CSRF no válido o expirado.";
        $tipoAlerta = 'danger';
    } else {
        $action = $_POST['action'] ?? '';

        // A. CREAR O EDITAR PROMOCIÓN DE CATÁLOGO
    if ($action === 'crear_promocion' || $action === 'editar_promocion') {
        $idPromo = intval($_POST['id_promocion'] ?? 0);
        $idProd = intval($_POST['id_producto'] ?? 0);
        $titulo = trim($_POST['titulo'] ?? '');
        $descripcion = trim($_POST['descripcion'] ?? '');
        $precioPromo = floatval($_POST['precio_promocional'] ?? 0);
        $pctDesc = floatval($_POST['descuento_porcentaje'] ?? 0);
        $fechaInicio = !empty($_POST['fecha_inicio']) ? str_replace('T', ' ', $_POST['fecha_inicio']) . ':00' : date('Y-m-d H:i:s');
        $fechaFin = !empty($_POST['fecha_fin']) ? str_replace('T', ' ', $_POST['fecha_fin']) . ':00' : null;
        $limiteCuenta = isset($_POST['limite_por_cuenta']) ? 1 : 0;
        $dispararAlerta = isset($_POST['disparar_alerta']);

        // Obtener datos del producto (imagen y precio original)
        $rProd = $conexion->query("SELECT nombre, precio, imagen FROM productos WHERE id_producto = $idProd LIMIT 1");
        $precioOriginal = 0.00;
        $imagenProd = 'Pictures/placeholder.svg';
        if ($rProd && $rowP = $rProd->fetch_assoc()) {
            $precioOriginal = floatval($rowP['precio']);
            if (!empty($rowP['imagen'])) $imagenProd = $rowP['imagen'];
            if (empty($titulo)) $titulo = $rowP['nombre'];
        }

        // Si no se proporcionó precio promocional pero sí porcentaje
        if ($precioPromo <= 0 && $pctDesc > 0 && $precioOriginal > 0) {
            $precioPromo = round($precioOriginal * (1 - ($pctDesc / 100)), 2);
        } elseif ($precioPromo > 0 && $precioOriginal > 0 && $pctDesc <= 0) {
            $pctDesc = round((($precioOriginal - $precioPromo) / $precioOriginal) * 100, 2);
        }

        if ($action === 'crear_promocion') {
            $stmt = $conexion->prepare("INSERT INTO promociones 
                (id_producto, titulo, descripcion, imagen, orden, activo, precio_original, precio_promocional, descuento_porcentaje, fecha_inicio, fecha_fin, limite_por_cuenta) 
                VALUES (?, ?, ?, ?, 0, 1, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("isssdddssi", $idProd, $titulo, $descripcion, $imagenProd, $precioOriginal, $precioPromo, $pctDesc, $fechaInicio, $fechaFin, $limiteCuenta);
            if ($stmt->execute()) {
                $nuevoId = $stmt->insert_id;
                $mensajeAlerta = "¡Promoción #$nuevoId creada con éxito!";
                $tipoAlerta = 'success';

                // Disparar alerta automática a la campana
                if ($dispararAlerta) {
                    $tituloNotif = "🔥 ¡Oferta Especial: $titulo!";
                    $msgNotif = "Aprovecha $titulo con -$pctDesc% de descuento (Antes: $$precioOriginal | Ahora: $$precioPromo). Válido por tiempo limitado.";
                    $stmtNotif = $conexion->prepare("INSERT INTO notificaciones_descuentos 
                        (titulo, mensaje, tipo, descuento_porcentaje, fecha_inicio, fecha_fin, estado, creado_por) 
                        VALUES (?, ?, 'promocion_general', ?, ?, ?, 'activo', ?)");
                    $stmtNotif->bind_param("ssdsss", $tituloNotif, $msgNotif, $pctDesc, $fechaInicio, $fechaFin, $nombreAdmin);
                    @$stmtNotif->execute();
                }
            } else {
                $mensajeAlerta = "Error al crear la promoción: " . $conexion->error;
                $tipoAlerta = 'danger';
            }
        } else {
            // Editar promoción existente
            $stmt = $conexion->prepare("UPDATE promociones SET 
                id_producto = ?, titulo = ?, descripcion = ?, precio_original = ?, precio_promocional = ?, 
                descuento_porcentaje = ?, fecha_inicio = ?, fecha_fin = ?, limite_por_cuenta = ?, imagen = ? 
                WHERE id_promocion = ?");
            $stmt->bind_param("issdddssisi", $idProd, $titulo, $descripcion, $precioOriginal, $precioPromo, $pctDesc, $fechaInicio, $fechaFin, $limiteCuenta, $imagenProd, $idPromo);
            if ($stmt->execute()) {
                $mensajeAlerta = "Promoción #$idPromo actualizada correctamente.";
                $tipoAlerta = 'success';
            } else {
                $mensajeAlerta = "Error al actualizar la promoción: " . $conexion->error;
                $tipoAlerta = 'danger';
            }
        }
        $tabActiva = 'promos';
    }

    // B. TOGGLE ACTIVAR / PAUSAR PROMOCIÓN
    if ($action === 'toggle_promocion') {
        $idPromo = intval($_POST['id_promocion'] ?? 0);
        $estadoActual = intval($_POST['estado_actual'] ?? 0);
        $nuevoEstado = $estadoActual === 1 ? 0 : 1;
        $conexion->query("UPDATE promociones SET activo = $nuevoEstado WHERE id_promocion = $idPromo");
        $mensajeAlerta = "Estado de la promoción actualizado.";
        $tabActiva = 'promos';
    }

    // C. RENOVAR VIGENCIA (+30 DÍAS)
    if ($action === 'renovar_promocion') {
        $idPromo = intval($_POST['id_promocion'] ?? 0);
        $conexion->query("UPDATE promociones SET activo = 1, fecha_fin = DATE_ADD(NOW(), INTERVAL 30 DAY) WHERE id_promocion = $idPromo");
        $mensajeAlerta = "Vigencia de la promoción renovada por 30 días adicionales.";
        $tabActiva = 'promos';
    }

    // D. ELIMINAR PROMOCIÓN
    if ($action === 'eliminar_promocion') {
        $idPromo = intval($_POST['id_promocion'] ?? 0);
        $conexion->query("DELETE FROM promociones WHERE id_promocion = $idPromo");
        $mensajeAlerta = "Promoción eliminada.";
        $tabActiva = 'promos';
    }

    // E. CREAR CÓDIGO DE DESCUENTO (ZONA 2)
    if ($action === 'crear_cupon') {
        $codigo = strtoupper(trim($_POST['codigo_cupon'] ?? ''));
        $titulo = trim($_POST['titulo'] ?? '');
        $tipoDesc = trim($_POST['tipo_descuento'] ?? 'porcentaje');
        $valorDesc = floatval($_POST['valor_descuento'] ?? 0);
        $fechaInicio = !empty($_POST['fecha_inicio']) ? str_replace('T', ' ', $_POST['fecha_inicio']) . ':00' : date('Y-m-d H:i:s');
        $fechaFin = !empty($_POST['fecha_fin']) ? str_replace('T', ' ', $_POST['fecha_fin']) . ':00' : null;
        $soloCuenta = isset($_POST['solo_por_cuenta']) ? 1 : 0;
        $notificarCampana = isset($_POST['notificar_campana']);

        if (empty($codigo)) {
            $mensajeAlerta = "El código de descuento no puede estar vacío.";
            $tipoAlerta = 'danger';
        } else {
            $pct = ($tipoDesc === 'porcentaje') ? $valorDesc : null;
            $monto = ($tipoDesc === 'monto') ? $valorDesc : null;
            $msg = !empty($titulo) ? $titulo : "Código exclusivo: $codigo (" . ($pct ? "$pct% OFF" : "$$monto MXN") . ")";

            $stmt = $conexion->prepare("INSERT INTO notificaciones_descuentos 
                (titulo, mensaje, tipo, codigo_cupon, descuento_porcentaje, descuento_monto, solo_por_cuenta, fecha_inicio, fecha_fin, estado, creado_por) 
                VALUES (?, ?, 'cupon_cuenta', ?, ?, ?, ?, ?, ?, 'activo', ?)");
            $stmt->bind_param("sssddisss", $titulo, $msg, $codigo, $pct, $monto, $soloCuenta, $fechaInicio, $fechaFin, $nombreAdmin);
            if ($stmt->execute()) {
                $mensajeAlerta = "¡Código de descuento <strong>$codigo</strong> creado con éxito!";
                $tipoAlerta = 'success';
            } else {
                $mensajeAlerta = "Error al crear el código: " . $conexion->error;
                $tipoAlerta = 'danger';
            }
        }
        $tabActiva = 'cupones';
    }

    // F. ELIMINAR CÓDIGO DE DESCUENTO
    if ($action === 'eliminar_cupon') {
        $idAlerta = intval($_POST['id_alerta'] ?? 0);
        $conexion->query("DELETE FROM notificaciones_descuentos WHERE id_alerta = $idAlerta");
        $mensajeAlerta = "Código de descuento eliminado.";
        $tabActiva = 'cupones';
    }
    }
}

// 6. Consultas para Métricas y Listados
$kpiVigentes = 0;
$kpiProximas = 0;
$kpiCaducadas = 0;
$kpiPausadas = 0;
$kpiCupones = 0;

$promosLista = [];
$cuponesLista = [];
$productosDisponibles = [];

if ($dbConectado) {
    // A. Conteo de Métricas Rápidas
    $rK1 = $conexion->query("SELECT COUNT(*) as t FROM promociones WHERE activo = 1 AND fecha_inicio <= NOW() AND (fecha_fin IS NULL OR fecha_fin >= NOW())");
    if ($rK1) $kpiVigentes = intval($rK1->fetch_assoc()['t'] ?? 0);

    $rK2 = $conexion->query("SELECT COUNT(*) as t FROM promociones WHERE activo = 1 AND fecha_inicio > NOW()");
    if ($rK2) $kpiProximas = intval($rK2->fetch_assoc()['t'] ?? 0);

    $rK3 = $conexion->query("SELECT COUNT(*) as t FROM promociones WHERE activo = 1 AND fecha_fin < NOW()");
    if ($rK3) $kpiCaducadas = intval($rK3->fetch_assoc()['t'] ?? 0);

    $rK4 = $conexion->query("SELECT COUNT(*) as t FROM promociones WHERE activo = 0");
    if ($rK4) $kpiPausadas = intval($rK4->fetch_assoc()['t'] ?? 0);

    $rK5 = $conexion->query("SELECT COUNT(*) as t FROM notificaciones_descuentos WHERE codigo_cupon IS NOT NULL AND codigo_cupon != '' AND estado = 'activo'");
    if ($rK5) $kpiCupones = intval($rK5->fetch_assoc()['t'] ?? 0);

    // B. Listado Completo de Promociones con Productos
    $sqlP = "SELECT p.*, prod.nombre as nombre_prod, prod.categoria as cat_prod 
             FROM promociones p 
             LEFT JOIN productos prod ON p.id_producto = prod.id_producto 
             ORDER BY p.activo DESC, p.id_promocion DESC";
    $resP = $conexion->query($sqlP);
    if ($resP) {
        while ($r = $resP->fetch_assoc()) $promosLista[] = $r;
    }

    // C. Listado de Códigos de Descuento (Zona 2)
    $sqlC = "SELECT * FROM notificaciones_descuentos 
             WHERE codigo_cupon IS NOT NULL AND codigo_cupon != '' 
             ORDER BY id_alerta DESC";
    $resC = $conexion->query($sqlC);
    if ($resC) {
        while ($r = $resC->fetch_assoc()) $cuponesLista[] = $r;
    }

    // D. Listado de Productos Activos para Select en Modal
    $resProds = $conexion->query("SELECT id_producto, nombre, precio, imagen FROM productos WHERE estado = 'activo' ORDER BY nombre ASC");
    if ($resProds) {
        while ($r = $resProds->fetch_assoc()) $productosDisponibles[] = $r;
    }
}
?>
<!DOCTYPE html>
<html lang="es-mx">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Centro de Promociones y Descuentos - StockMaster POS</title>
    <!-- Estilos generales y empresariales -->
    <?php $archivosCss = ['styles', 'app-enterprise', 'promos']; include __DIR__ . '/../componentes/cargador_css.php'; ?>
    <!-- Lucide Icons -->
    <script src="../js/vendor/lucide.min.js?v=0.469.0" integrity="sha384-hJnF5AwidE18GSWTAGHv3ByzzvfNZ1Tcx5y1UUV3WkauuMCEzBJBMSwSt/PUPXnM"></script>
    <script src="../js/app-header.js?v=<?php echo defined('STOCKMASTER_APP_VERSION') ? STOCKMASTER_APP_VERSION : '3.0.0'; ?>" defer></script>
    <script src="../js/promos.js?v=<?php echo defined('STOCKMASTER_APP_VERSION') ? STOCKMASTER_APP_VERSION : '3.0.0'; ?>" defer></script>
</head>

<body>
    <!-- Cabecera Global -->
    <?php include __DIR__ . '/../componentes/cabecera.php'; ?>

    <!-- Contenedor estructural del layout estándar -->
    <div class="layout-inferior">
        <!-- Barra Lateral -->
        <?php include __DIR__ . '/../componentes/sidebar.php'; ?>

        <!-- Contenido Principal -->
        <main class="area-trabajo">
            <!-- Cintillo Institucional -->
            <div class="cintillo">
                <p>Centro Comercial StockMaster POS: Gestión integral de ofertas de vitrina y claves de descuento personalizadas.</p>
            </div>

            <div class="contenido">
                <!-- Encabezado de Página Estándar del Sistema -->
                <div class="dashboard-header" style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 24px; flex-wrap: wrap; gap: 16px;">
                    <div>
                        <h2 style="display: flex; align-items: center; gap: 10px; margin: 0 0 6px; font-size: 22px;">
                            <i data-lucide="tag" style="color: var(--accent);"></i> Promociones y Códigos de Descuento
                        </h2>
                        <p style="margin: 0; font-size: 13.5px; color: var(--color-texto-suave);">
                            Controla campañas de vitrina en tiempo real y gestiona claves promocionales para clientes.
                        </p>
                    </div>
                    <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
                        <button type="button" class="btn-primario" data-promo-action="abrir-promo" style="display: inline-flex; align-items: center; gap: 8px; padding: 10px 18px; font-size: 13.5px; font-weight: 700;">
                            <i data-lucide="plus-circle" style="width: 16px; height: 16px;"></i> + Nueva Promoción
                        </button>
                        <button type="button" class="btn-primario" data-promo-action="abrir-cupon" style="display: inline-flex; align-items: center; gap: 8px; padding: 10px 18px; font-size: 13.5px; font-weight: 700; background-color: #10b981; border-color: #10b981; color: #ffffff !important;">
                            <i data-lucide="ticket" style="width: 16px; height: 16px;"></i> + Crear Código
                        </button>
                    </div>
                </div>

                <!-- Mensaje de Alerta Flash si existe -->
                <?php if (!empty($mensajeAlerta)): ?>
                    <div style="display: flex; align-items: center; gap: 10px; padding: 12px 18px; border-radius: 8px; margin-bottom: 20px; font-size: 14px;
                         background-color: <?php echo $tipoAlerta === 'success' ? 'rgba(16,185,129,0.12)' : 'rgba(239,68,68,0.12)'; ?>;
                         border: 1px solid <?php echo $tipoAlerta === 'success' ? 'rgba(16,185,129,0.35)' : 'rgba(239,68,68,0.35)'; ?>;
                         color: <?php echo $tipoAlerta === 'success' ? '#065f46' : '#991b1b'; ?>;">
                        <i data-lucide="<?php echo $tipoAlerta === 'success' ? 'check-circle-2' : 'alert-circle'; ?>" style="width: 20px; height: 20px; flex-shrink: 0;"></i>
                        <span><?php echo $mensajeAlerta; ?></span>
                    </div>
                <?php endif; ?>

                <!-- Grilla de Métricas Rápidas Estilo Corporativo -->
                <div class="promos-kpi-grid">
                    <div class="promos-kpi-card">
                        <div>
                            <div class="kpi-num" style="color: #10b981;"><?php echo $kpiVigentes; ?></div>
                            <div class="kpi-lbl">Vigentes (En Vivo)</div>
                        </div>
                        <div class="kpi-icon-wrap" style="background: rgba(16, 185, 129, 0.14); color: #10b981;">
                            <i data-lucide="tag" style="width: 22px; height: 22px;"></i>
                        </div>
                    </div>
                    <div class="promos-kpi-card">
                        <div>
                            <div class="kpi-num" style="color: #0284c7;"><?php echo $kpiProximas; ?></div>
                            <div class="kpi-lbl">Programadas</div>
                        </div>
                        <div class="kpi-icon-wrap" style="background: rgba(2, 132, 199, 0.14); color: #0284c7;">
                            <i data-lucide="calendar" style="width: 22px; height: 22px;"></i>
                        </div>
                    </div>
                    <div class="promos-kpi-card">
                        <div>
                            <div class="kpi-num" style="color: var(--color-texto-suave);"><?php echo $kpiCaducadas; ?></div>
                            <div class="kpi-lbl">Caducadas</div>
                        </div>
                        <div class="kpi-icon-wrap" style="background: rgba(100, 116, 139, 0.14); color: var(--color-texto-suave);">
                            <i data-lucide="clock" style="width: 22px; height: 22px;"></i>
                        </div>
                    </div>
                    <div class="promos-kpi-card">
                        <div>
                            <div class="kpi-num" style="color: #ef4444;"><?php echo $kpiPausadas; ?></div>
                            <div class="kpi-lbl">Pausadas</div>
                        </div>
                        <div class="kpi-icon-wrap" style="background: rgba(239, 68, 68, 0.14); color: #ef4444;">
                            <i data-lucide="pause-circle" style="width: 22px; height: 22px;"></i>
                        </div>
                    </div>
                    <div class="promos-kpi-card">
                        <div>
                            <div class="kpi-num" style="color: var(--accent);"><?php echo $kpiCupones; ?></div>
                            <div class="kpi-lbl">Códigos Activos</div>
                        </div>
                        <div class="kpi-icon-wrap" style="background: rgba(245, 166, 35, 0.14); color: var(--accent);">
                            <i data-lucide="ticket" style="width: 22px; height: 22px;"></i>
                        </div>
                    </div>
                </div>

                <!-- Selector de Pestañas de Navegación (Doble Zona) -->
                <div class="promos-tabs">
                    <button type="button" class="promos-tab-btn <?php echo $tabActiva === 'promos' ? 'activo' : ''; ?>" data-tab="tab-promos">
                        <i data-lucide="package"></i> Promociones de Catálogo
                        <span class="promos-tab-badge"><?php echo count($promosLista); ?></span>
                    </button>
                    <button type="button" class="promos-tab-btn <?php echo $tabActiva === 'cupones' ? 'activo' : ''; ?>" data-tab="tab-cupones">
                        <i data-lucide="ticket"></i> Códigos de Descuento & Cupones
                        <span class="promos-tab-badge"><?php echo count($cuponesLista); ?></span>
                    </button>
                </div>

                <!-- ══════════════════════════════════════════════════════════════════
                     ZONA 1: PROMOCIONES DE CATÁLOGO / VITRINA
                     ══════════════════════════════════════════════════════════════════ -->
                <div id="tab-promos" class="promos-tab-content" style="<?php echo $tabActiva === 'promos' ? 'display: block;' : 'display: none;'; ?>">
                    <!-- Barra de herramientas con buscador -->
                    <div class="promos-toolbar">
                        <div class="promos-search-box">
                            <i data-lucide="search" class="promos-search-icon"></i>
                            <input type="text" id="search-promos-input" placeholder="Buscar por producto, título o categoría...">
                        </div>
                    </div>

                    <!-- Tabla de Promociones de Catálogo -->
                    <div class="tabla-contenedor">
                        <table class="tabla-enterprise">
                            <thead>
                                <tr>
                                    <th style="width: 28%;">Producto / Promoción</th>
                                    <th style="width: 18%;">Precios & Ahorro</th>
                                    <th style="width: 20%;">Vigencia</th>
                                    <th style="width: 14%;">Regla</th>
                                    <th style="width: 10%;">Estado</th>
                                    <th style="width: 10%; text-align: right;">Acciones</th>
                                </tr>
                            </thead>
                            <tbody id="tabla-promos-body">
                                <?php if (!empty($promosLista)): ?>
                                    <?php foreach ($promosLista as $pr):
                                        $ahora = time();
                                        $fIni = !empty($pr['fecha_inicio']) ? strtotime($pr['fecha_inicio']) : 0;
                                        $fFin = !empty($pr['fecha_fin']) ? strtotime($pr['fecha_fin']) : null;
                                        $estaActivo = intval($pr['activo']) === 1;

                                        // Determinar estado semántico
                                        $estadoClase = 'vigente';
                                        $estadoTexto = 'Vigente';
                                        $esCaducada = false;

                                        if (!$estaActivo) {
                                            $estadoClase = 'pausada';
                                            $estadoTexto = 'Pausada';
                                        } elseif ($fIni > $ahora) {
                                            $estadoClase = 'por-vencer';
                                            $estadoTexto = 'Programada';
                                        } elseif ($fFin && $fFin < $ahora) {
                                            $estadoClase = 'caducada';
                                            $estadoTexto = 'Caducada';
                                            $esCaducada = true;
                                        } elseif ($fFin && ($fFin - $ahora) <= 172800) { // Menos de 48 hrs
                                            $estadoClase = 'por-vencer';
                                            $estadoTexto = 'Expira pronto';
                                        }

                                        $imgUrl = !empty($pr['imagen']) ? $pr['imagen'] : '../Pictures/placeholder.svg';
                                        if (substr($imgUrl, 0, 3) !== '../' && substr($imgUrl, 0, 4) !== 'http') {
                                            $imgUrl = '../' . $imgUrl;
                                        }
                                    ?>
                                        <tr>
                                            <td>
                                                <div class="promo-prod-cell">
                                                    <img src="<?php echo htmlspecialchars($imgUrl, ENT_QUOTES, 'UTF-8'); ?>" alt="Miniatura" class="promo-thumb" data-fallback-img="../Pictures/placeholder.svg">
                                                    <div>
                                                        <div class="promo-prod-title"><?php echo htmlspecialchars($pr['titulo']); ?></div>
                                                        <div class="promo-prod-sub">
                                                            Producto: <?php echo htmlspecialchars($pr['nombre_prod'] ?? 'ID #' . $pr['id_producto']); ?>
                                                        </div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td>
                                                <div class="precio-stack">
                                                    <span class="precio-original">$<?php echo number_format($pr['precio_original'] ?? 0, 2); ?></span>
                                                    <span class="precio-oferta">$<?php echo number_format($pr['precio_promocional'] ?? 0, 2); ?></span>
                                                    <span class="badge-descuento">-<?php echo round($pr['descuento_porcentaje'] ?? 0); ?>% OFF</span>
                                                </div>
                                            </td>
                                            <td>
                                                <div style="font-size: 12px; font-weight: 600;">
                                                    <?php echo !empty($pr['fecha_inicio']) ? date('d/m/Y', $fIni) : 'Inmediata'; ?>
                                                    al
                                                    <?php echo $fFin ? date('d/m/Y H:i', $fFin) : 'Permanente'; ?>
                                                </div>
                                                <?php if ($fFin && !$esCaducada && $estaActivo):
                                                    $diasRest = ceil(($fFin - $ahora) / 86400);
                                                ?>
                                                    <div style="font-size: 11px; color: var(--color-texto-suave);">
                                                        <?php echo $diasRest > 0 ? "Quedan $diasRest día" . ($diasRest > 1 ? 's' : '') : 'Vence hoy'; ?>
                                                    </div>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if (intval($pr['limite_por_cuenta']) === 1): ?>
                                                    <span class="badge-status" style="font-size: 11px; color: var(--accent);">👤 1 por cuenta</span>
                                                <?php else: ?>
                                                    <span class="badge-status" style="font-size: 11px;">Ilimitado</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="badge-estado-promo <?php echo $estadoClase; ?>">
                                                    ● <?php echo $estadoTexto; ?>
                                                </span>
                                            </td>
                                            <td>
                                                <div class="acciones-fila" style="justify-content: flex-end;">
                                                    <!-- Switch Toggle Rápido Activar/Pausar -->
                                                    <form method="post" style="display: inline;">
                                                        <?php echo campoTokenCSRF(); ?>
                                                        <input type="hidden" name="action" value="toggle_promocion">
                                                        <input type="hidden" name="id_promocion" value="<?php echo $pr['id_promocion']; ?>">
                                                        <input type="hidden" name="estado_actual" value="<?php echo $estaActivo ? 1 : 0; ?>">
                                                        <button type="submit" class="btn-accion-icono" title="<?php echo $estaActivo ? 'Pausar promoción' : 'Activar promoción'; ?>">
                                                            <i data-lucide="<?php echo $estaActivo ? 'pause' : 'play'; ?>" style="width: 15px; height: 15px; color: <?php echo $estaActivo ? '#f59e0b' : '#10b981'; ?>;"></i>
                                                        </button>
                                                    </form>

                                                    <!-- Botón de Renovación Rápida si está caducada o expira pronto -->
                                                    <?php if ($esCaducada || $estadoClase === 'por-vencer'): ?>
                                                        <form method="post" style="display: inline;">
                                                            <?php echo campoTokenCSRF(); ?>
                                                            <input type="hidden" name="action" value="renovar_promocion">
                                                            <input type="hidden" name="id_promocion" value="<?php echo $pr['id_promocion']; ?>">
                                                            <button type="submit" class="btn-renovar-quick" title="Renovar vigencia por 30 días">
                                                                +30 días
                                                            </button>
                                                        </form>
                                                    <?php endif; ?>

                                                    <!-- Botón Editar -->
                                                    <button type="button" class="btn-accion-icono" data-promo-editar="<?php echo htmlspecialchars(json_encode($pr, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8'); ?>" title="Editar detalles">
                                                        <i data-lucide="edit-3" style="width: 15px; height: 15px;"></i>
                                                    </button>

                                                    <!-- Botón Eliminar -->
                                                    <form method="post" style="display: inline;" data-confirm-submit="¿Seguro que deseas eliminar esta promoción?">
                                                        <?php echo campoTokenCSRF(); ?>
                                                        <input type="hidden" name="action" value="eliminar_promocion">
                                                        <input type="hidden" name="id_promocion" value="<?php echo $pr['id_promocion']; ?>">
                                                        <button type="submit" class="btn-accion-icono btn-danger" title="Eliminar promoción">
                                                            <i data-lucide="trash-2" style="width: 15px; height: 15px; color: #ef4444;"></i>
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="6" style="text-align: center; padding: 32px; color: var(--color-texto-suave);">
                                            <em>No hay promociones de catálogo registradas. Crea tu primera oferta con el botón superior.</em>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- ══════════════════════════════════════════════════════════════════
                     ZONA 2: CÓDIGOS DE DESCUENTO & CUPONES (MINI-PROYECTO)
                     ══════════════════════════════════════════════════════════════════ -->
                <div id="tab-cupones" class="promos-tab-content" style="<?php echo $tabActiva === 'cupones' ? 'display: block;' : 'display: none;'; ?>">
                    <div class="promos-toolbar">
                        <div class="promos-search-box">
                            <i data-lucide="search" class="promos-search-icon"></i>
                            <input type="text" id="search-cupones-input" placeholder="Buscar código o descripción...">
                        </div>
                    </div>

                    <div class="tabla-contenedor">
                        <table class="tabla-enterprise">
                            <thead>
                                <tr>
                                    <th style="width: 20%;">Código de Descuento</th>
                                    <th style="width: 15%;">Beneficio</th>
                                    <th style="width: 27%;">Descripción / Asunto</th>
                                    <th style="width: 18%;">Vigencia</th>
                                    <th style="width: 12%;">Regla de Uso</th>
                                    <th style="width: 8%; text-align: right;">Acciones</th>
                                </tr>
                            </thead>
                            <tbody id="tabla-cupones-body">
                                <?php if (!empty($cuponesLista)): ?>
                                    <?php foreach ($cuponesLista as $cp):
                                        $fIniC = !empty($cp['fecha_inicio']) ? strtotime($cp['fecha_inicio']) : 0;
                                        $fFinC = !empty($cp['fecha_fin']) ? strtotime($cp['fecha_fin']) : null;
                                        $esVencido = $fFinC && $fFinC < time();
                                    ?>
                                        <tr>
                                            <td>
                                                <div style="display: flex; align-items: center; gap: 8px;">
                                                    <span class="codigo-pill"><?php echo htmlspecialchars($cp['codigo_cupon']); ?></span>
                                                    <button type="button" class="btn-accion-icono btn-copiar-codigo" data-codigo="<?php echo htmlspecialchars($cp['codigo_cupon']); ?>" title="Copiar código al portapapeles">
                                                        <i data-lucide="copy" style="width: 14px; height: 14px;"></i>
                                                    </button>
                                                </div>
                                            </td>
                                            <td>
                                                <?php if (!empty($cp['descuento_porcentaje']) && floatval($cp['descuento_porcentaje']) > 0): ?>
                                                    <span class="badge-descuento"><?php echo floatval($cp['descuento_porcentaje']); ?>% OFF</span>
                                                <?php elseif (!empty($cp['descuento_monto']) && floatval($cp['descuento_monto']) > 0): ?>
                                                    <span class="badge-descuento" style="background: rgba(2, 132, 199, 0.15); color: #0284c7; border-color: rgba(2, 132, 199, 0.35);">
                                                        $<?php echo number_format($cp['descuento_monto'], 2); ?> MXN
                                                    </span>
                                                <?php else: ?>
                                                    <span class="badge-status">Especial</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div style="font-weight: 600; color: var(--color-texto);">
                                                    <?php echo htmlspecialchars($cp['titulo'] ?: 'Cupón Promocional'); ?>
                                                </div>
                                                <div style="font-size: 11px; color: var(--color-texto-suave);">
                                                    <?php echo htmlspecialchars(mb_strimwidth($cp['mensaje'], 0, 60, '...')); ?>
                                                </div>
                                            </td>
                                            <td>
                                                <div style="font-size: 12px;">
                                                    <?php echo $fFinC ? date('d/m/Y', $fFinC) : 'Sin caducidad'; ?>
                                                </div>
                                                <?php if ($esVencido): ?>
                                                    <span class="badge-estado-promo caducada">Vencido</span>
                                                <?php else: ?>
                                                    <span class="badge-estado-promo vigente">Activo</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if (intval($cp['solo_por_cuenta']) === 1): ?>
                                                    <span class="badge-status" style="font-size: 11px; color: #10b981;">👤 1 por cuenta</span>
                                                <?php else: ?>
                                                    <span class="badge-status" style="font-size: 11px;">Múltiple</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div class="acciones-fila" style="justify-content: flex-end;">
                                                    <form method="post" style="display: inline;" data-confirm-submit="¿Deseas eliminar este código de descuento?">
                                                        <?php echo campoTokenCSRF(); ?>
                                                        <input type="hidden" name="action" value="eliminar_cupon">
                                                        <input type="hidden" name="id_alerta" value="<?php echo $cp['id_alerta']; ?>">
                                                        <button type="submit" class="btn-accion-icono btn-danger" title="Eliminar código">
                                                            <i data-lucide="trash-2" style="width: 15px; height: 15px; color: #ef4444;"></i>
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="6" style="text-align: center; padding: 32px; color: var(--color-texto-suave);">
                                            <em>No hay códigos de descuento creados todavía. Utiliza el botón "Crear Código" para redactar tu primera clave a mano o generarla aleatoriamente.</em>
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

    <!-- ══════════════════════════════════════════════════════════════════
         MODAL 1: CREAR O EDITAR PROMOCIÓN DE CATÁLOGO
         ══════════════════════════════════════════════════════════════════ -->
    <div id="modal-crear-promo" class="modal-overlay">
        <div class="modal-promos-box">
            <div class="modal-promos-header">
                <h3 id="promo-modal-titulo"><i data-lucide="tag" style="color: var(--accent);"></i> Nueva Promoción de Catálogo</h3>
                <button type="button" class="btn-cerrar-modal" data-promo-action="cerrar-promo">&times;</button>
            </div>

            <form method="post" action="promos.php" id="form-promo">
                <?php echo campoTokenCSRF(); ?>
                <input type="hidden" name="action" id="promo-action" value="crear_promocion">
                <input type="hidden" name="id_promocion" id="promo-id" value="">

                <div class="modal-promos-body">
                    <!-- Selector de Producto Activo -->
                    <div class="form-campo">
                        <label for="promo-select-producto">Seleccionar Producto del Catálogo *</label>
                        <select name="id_producto" id="promo-select-producto" required>
                            <option value="">-- Elige un producto de la base de datos --</option>
                            <?php foreach ($productosDisponibles as $p):
                                $imgR = !empty($p['imagen']) ? $p['imagen'] : 'Pictures/placeholder.svg';
                            ?>
                                <option value="<?php echo $p['id_producto']; ?>" 
                                        data-nombre="<?php echo htmlspecialchars($p['nombre']); ?>"
                                        data-precio="<?php echo $p['precio']; ?>" 
                                        data-imagen="<?php echo htmlspecialchars($imgR); ?>">
                                    <?php echo htmlspecialchars($p['nombre']); ?> - $<?php echo number_format($p['precio'], 2); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Título y Miniatura Previa -->
                    <div class="form-fila-2" style="align-items: center;">
                        <div class="form-campo" style="flex: 1;">
                            <label for="promo-titulo">Título de la Oferta *</label>
                            <input type="text" name="titulo" id="promo-titulo" placeholder="Ej. Cuadernos Norma Regreso a Clases" required>
                        </div>
                        <div style="display: flex; align-items: center; gap: 8px; justify-content: center; padding-top: 14px;">
                            <img id="promo-preview-img" src="../Pictures/placeholder.svg" alt="Previa" style="width: 50px; height: 50px; border-radius: 8px; border: 1px solid var(--color-borde); object-fit: cover; background: #fff;" data-fallback-img="../Pictures/placeholder.svg">
                        </div>
                    </div>

                    <!-- Descripción breve -->
                    <div class="form-campo">
                        <label for="promo-desc">Descripción Promocional (Opcional)</label>
                        <input type="text" name="descripcion" id="promo-desc" placeholder="Ej. Descuento exclusivo del 20% en toda la línea cosida.">
                    </div>

                    <!-- Precios y Descuento con Cálculo Bidireccional -->
                    <div class="form-fila-2">
                        <div class="form-campo">
                            <label for="promo-precio-orig">Precio Regular de Lista ($ MXN)</label>
                            <input type="number" id="promo-precio-orig" step="0.50" placeholder="0.00" readonly style="opacity: 0.8; cursor: not-allowed;">
                        </div>
                        <div class="form-campo">
                            <label for="promo-precio-promo">Precio Promocional de Oferta ($) *</label>
                            <input type="number" name="precio_promocional" id="promo-precio-promo" step="0.50" placeholder="0.00" required>
                        </div>
                    </div>

                    <div class="form-campo">
                        <label for="promo-pct-desc">Porcentaje de Descuento (%)</label>
                        <input type="number" name="descuento_porcentaje" id="promo-pct-desc" step="0.1" min="1" max="99" placeholder="20">
                    </div>

                    <!-- Fechas de Vigencia -->
                    <div class="form-fila-2">
                        <div class="form-campo">
                            <label for="promo-fecha-inicio">Fecha de Inicio *</label>
                            <input type="datetime-local" name="fecha_inicio" id="promo-fecha-inicio" value="<?php echo date('Y-m-d\TH:i'); ?>" required>
                        </div>
                        <div class="form-campo">
                            <label for="promo-fecha-fin">Fecha de Expiración (Límite)</label>
                            <input type="datetime-local" name="fecha_fin" id="promo-fecha-fin" value="<?php echo date('Y-m-d\TH:i', strtotime('+30 days')); ?>">
                        </div>
                    </div>

                    <!-- Reglas y Alertas -->
                    <label class="check-container">
                        <input type="checkbox" name="limite_por_cuenta" id="promo-limite-cuenta" value="1" checked>
                        <div>
                            <div class="check-info">Válido solo una vez por cuenta (1 por cliente)</div>
                            <div class="check-desc">Impide que una misma cuenta abuse de la promoción más de una vez mediante el motor antifraude.</div>
                        </div>
                    </label>

                    <label class="check-container">
                        <input type="checkbox" name="disparar_alerta" id="promo-disparar-alerta" value="1" checked>
                        <div>
                            <div class="check-info">Disparar alerta automática a la campana</div>
                            <div class="check-desc">Crea un aviso en tiempo real en la cabecera para que los clientes vean la novedad al ingresar a la tienda.</div>
                        </div>
                    </label>
                </div>

                <div class="modal-promos-footer">
                    <button type="button" class="btn-secundario" data-promo-action="cerrar-promo">Cancelar</button>
                    <button type="submit" class="btn-primario">Guardar Promoción</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ══════════════════════════════════════════════════════════════════
         MODAL 2: CREAR CÓDIGO DE DESCUENTO MANUAL O ALEATORIO (ZONA 2)
         ══════════════════════════════════════════════════════════════════ -->
    <div id="modal-crear-cupon" class="modal-overlay">
        <div class="modal-promos-box">
            <div class="modal-promos-header">
                <h3><i data-lucide="ticket" style="color: #10b981;"></i> Crear Código de Descuento (Cupón)</h3>
                <button type="button" class="btn-cerrar-modal" data-promo-action="cerrar-cupon">&times;</button>
            </div>

            <form method="post" action="promos.php" id="form-cupon">
                <?php echo campoTokenCSRF(); ?>
                <input type="hidden" name="action" value="crear_cupon">

                <div class="modal-promos-body">
                    <!-- Código Manual o Generado -->
                    <div class="form-campo">
                        <label for="cupon-codigo">Código de Descuento (Escribe a mano o genera uno) *</label>
                        <div style="display: flex; gap: 8px;">
                            <input type="text" name="codigo_cupon" id="cupon-codigo" placeholder="Ej. REGRESO2026, CLIENTEVIP10" style="text-transform: uppercase; font-weight: 700; flex: 1;" required>
                            <button type="button" id="btn-generar-cupon" class="btn-secundario" style="white-space: nowrap; font-size: 12px; font-weight: 700;">
                                🎲 Generar Aleatorio
                            </button>
                        </div>
                    </div>

                    <!-- Título / Concepto -->
                    <div class="form-campo">
                        <label for="cupon-titulo">Concepto o Nombre de Campaña</label>
                        <input type="text" name="titulo" id="cupon-titulo" placeholder="Ej. Campaña Regreso a Clases 2026">
                    </div>

                    <!-- Tipo y Monto -->
                    <div class="form-fila-2">
                        <div class="form-campo">
                            <label for="cupon-tipo-desc">Tipo de Beneficio</label>
                            <select name="tipo_descuento" id="cupon-tipo-desc">
                                <option value="porcentaje">Porcentaje (% de descuento)</option>
                                <option value="monto">Monto Fijo ($ MXN de descuento)</option>
                            </select>
                        </div>
                        <div class="form-campo">
                            <label for="cupon-valor">Valor del Descuento *</label>
                            <input type="number" name="valor_descuento" id="cupon-valor" step="0.50" min="1" placeholder="Ej. 15 o 50.00" required>
                        </div>
                    </div>

                    <!-- Vigencia -->
                    <div class="form-fila-2">
                        <div class="form-campo">
                            <label for="cupon-fecha-ini">Fecha de Inicio *</label>
                            <input type="datetime-local" name="fecha_inicio" id="cupon-fecha-ini" value="<?php echo date('Y-m-d\TH:i'); ?>" required>
                        </div>
                        <div class="form-campo">
                            <label for="cupon-fecha-fin">Fecha de Expiración</label>
                            <input type="datetime-local" name="fecha_fin" id="cupon-fecha-fin" value="<?php echo date('Y-m-d\TH:i', strtotime('+30 days')); ?>">
                        </div>
                    </div>

                    <!-- Reglas -->
                    <label class="check-container">
                        <input type="checkbox" name="solo_por_cuenta" value="1" checked>
                        <div>
                            <div class="check-info">Solo 1 canje por cuenta de usuario</div>
                            <div class="check-desc">Cada cliente solo podrá canjear esta clave una única vez.</div>
                        </div>
                    </label>

                    <label class="check-container">
                        <input type="checkbox" name="notificar_campana" value="1" checked>
                        <div>
                            <div class="check-info">Publicar en campana de notificaciones</div>
                            <div class="check-desc">Envía el aviso del cupón al menú de notificaciones de la cabecera.</div>
                        </div>
                    </label>
                </div>

                <div class="modal-promos-footer">
                    <button type="button" class="btn-secundario" data-promo-action="cerrar-cupon">Cancelar</button>
                    <button type="submit" class="btn-primario" style="background-color: #10b981; border-color: #10b981; color: #ffffff;">Guardar Código</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Pie de página -->
    <footer class="pie-pagina" style="display: flex; justify-content: space-between; align-items: center; padding: 16px 30px; flex-wrap: wrap; gap: 10px;">
        <p>&copy; 2026 StockMaster POS. Todos los derechos reservados.</p>
    </footer>
</body>

</html>
