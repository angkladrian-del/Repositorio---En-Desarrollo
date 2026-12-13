<?php
// Inventario/notificaciones.php - Centro de Alertas, Descuentos y Plantillas.
// ACCESO EXCLUSIVO: Solo Administradores del Sistema (admin, root).

// Paso 1: Iniciar sesión segura
require_once __DIR__ . '/../auth/seguridad.php';
iniciarSesionSegura();
aplicarCabecerasAntiCacheDinamico();

// Paso 2: Validación estricta de seguridad
$rolUsuario = strtolower($_SESSION['usuario']['rol'] ?? '');
$esAdmin = (isset($_SESSION['usuario']) && in_array($rolUsuario, ['admin', 'root', 'superadmin', 'super_admin']));
if (!$esAdmin) {
    header('Location: ../index.php');
    exit;
}

// Paso 3: Conectar a la base de datos MySQL y asegurar tablas
$dbConectado = false;
$mensajeDb = "";
if (file_exists('../auth/conexion.php')) {
    include '../auth/conexion.php';
    if (isset($conexion) && !$conexion->connect_error) {
        $dbConectado = true;
        exigirAccesoAdmin($conexion, false, '../index.php', true);
        $mensajeDb = "Conectado a MySQL (" . ($nombre_bd ?? 'stockmaster_db') . ")";

        // Asegurar estructura de tabla notificaciones_descuentos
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

        // Asegurar estructura de tabla cupones_historial_uso
        @$conexion->query("CREATE TABLE IF NOT EXISTS `cupones_historial_uso` (
          `id_uso` INT NOT NULL AUTO_INCREMENT,
          `id_alerta` INT NOT NULL,
          `codigo_cupon` VARCHAR(50) NOT NULL,
          `id_usuario` INT NOT NULL,
          `fecha_canje` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id_uso`),
          KEY `idx_alerta` (`id_alerta`),
          KEY `idx_usuario` (`id_usuario`),
          UNIQUE KEY `uk_cupon_usuario` (`id_alerta`, `id_usuario`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

        // Asegurar estructura de tabla notificaciones_plantillas
        @$conexion->query("CREATE TABLE IF NOT EXISTS `notificaciones_plantillas` (
          `id_notificacion` INT NOT NULL AUTO_INCREMENT,
          `tipo` VARCHAR(80) NOT NULL,
          `canal` ENUM('email','whatsapp','sistema') NOT NULL DEFAULT 'email',
          `asunto` VARCHAR(150) NOT NULL,
          `cuerpo` TEXT NOT NULL,
          `variables_disponibles` VARCHAR(255) DEFAULT '{cliente}, {pedido}, {total}, {enlace}',
          `estado` ENUM('activo','inactivo') NOT NULL DEFAULT 'activo',
          `fecha_actualizacion` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`id_notificacion`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");
    } else {
        $mensajeDb = "Error de conexión a BD";
    }
}

// Paso 4: Procesamiento de Acciones CRUD (POST)
$mensajeAccion = '';
$tipoMensajeAccion = '';

// Determinar pestaña activa (vía GET o default 'alertas')
$tabActiva = 'alertas';
if (isset($_GET['tab']) && in_array($_GET['tab'], ['alertas', 'stock', 'plantillas'])) {
    $tabActiva = $_GET['tab'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $dbConectado) {
    if (!validarTokenCSRF($_POST['csrf_token'] ?? null)) {
        $mensajeAccion = '❌ Acción bloqueada: Token de seguridad CSRF no válido o expirado.';
        $tipoMensajeAccion = 'error';
    } else {
        require_once __DIR__ . '/../logs/logger.php';
        $action = $_POST['action'];
    $adminId = intval($_SESSION['usuario']['id'] ?? $_SESSION['usuario']['id_usuario'] ?? 0);
    $adminNombre = $_SESSION['usuario']['nombre'] ?? 'Administrador';

    // ── GESTIÓN DE ALERTAS DE DESCUENTOS Y CUPONES (MANUALES) ────────────────
    if ($action === 'crear_alerta_descuento') {
        $tabActiva = 'alertas';
        $titulo = trim($_POST['titulo'] ?? '');
        $tipo = trim($_POST['tipo'] ?? 'promocion_general');
        if (!in_array($tipo, ['promocion_general', 'nuevo_cliente', 'cupon_cuenta'])) $tipo = 'promocion_general';
        $mensaje = trim($_POST['mensaje'] ?? '');
        
        $codigoCupon = trim($_POST['codigo_cupon'] ?? '');
        $codigoCupon = !empty($codigoCupon) ? strtoupper($codigoCupon) : null;

        $tipoBeneficio = $_POST['tipo_beneficio'] ?? 'porcentaje';
        $valorBeneficio = floatval($_POST['valor_beneficio'] ?? 0);
        $descPorcentaje = ($tipoBeneficio === 'porcentaje' && $valorBeneficio > 0) ? $valorBeneficio : null;
        $descMonto = ($tipoBeneficio === 'monto' && $valorBeneficio > 0) ? $valorBeneficio : null;

        $soloPorCuenta = isset($_POST['solo_por_cuenta']) ? 1 : 0;
        $soloNuevos = isset($_POST['solo_nuevos_clientes']) ? 1 : 0;

        $fechaInicio = !empty($_POST['fecha_inicio']) ? str_replace('T', ' ', $_POST['fecha_inicio']) : date('Y-m-d H:i:s');
        $fechaFin = !empty($_POST['fecha_fin']) ? str_replace('T', ' ', $_POST['fecha_fin']) : null;
        $estado = ($_POST['estado'] ?? 'activo') === 'inactivo' ? 'inactivo' : 'activo';

        if (empty($titulo) || empty($mensaje)) {
            $mensajeAccion = 'El título y el mensaje descriptivo son obligatorios.';
            $tipoMensajeAccion = 'error';
        } else {
            $stmt = $conexion->prepare("INSERT INTO notificaciones_descuentos 
                (titulo, mensaje, tipo, codigo_cupon, descuento_porcentaje, descuento_monto, solo_por_cuenta, solo_nuevos_clientes, fecha_inicio, fecha_fin, estado, creado_por) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("ssssddiissss", $titulo, $mensaje, $tipo, $codigoCupon, $descPorcentaje, $descMonto, $soloPorCuenta, $soloNuevos, $fechaInicio, $fechaFin, $estado, $adminNombre);
            
            if ($stmt->execute()) {
                $idNueva = $conexion->insert_id;
                StockMasterLogger::user('Centro de Alertas', 'Alerta de descuento creada', [
                    'id_alerta' => $idNueva,
                    'titulo' => $titulo,
                    'tipo' => $tipo,
                    'codigo_cupon' => $codigoCupon,
                    'solo_por_cuenta' => $soloPorCuenta,
                    'solo_nuevos_clientes' => $soloNuevos,
                    'admin_id' => $adminId
                ]);
                $mensajeAccion = 'Alerta de descuento <strong>' . htmlspecialchars($titulo) . '</strong> activada y visible en el Centro de Alertas.';
                $tipoMensajeAccion = 'exito';
            } else {
                $mensajeAccion = 'Error al registrar la alerta: ' . $conexion->error;
                $tipoMensajeAccion = 'error';
            }
            $stmt->close();
        }

    } elseif ($action === 'editar_alerta_descuento') {
        $tabActiva = 'alertas';
        $idAlerta = intval($_POST['id_alerta'] ?? 0);
        $titulo = trim($_POST['titulo'] ?? '');
        $tipo = trim($_POST['tipo'] ?? 'promocion_general');
        if (!in_array($tipo, ['promocion_general', 'nuevo_cliente', 'cupon_cuenta'])) $tipo = 'promocion_general';
        $mensaje = trim($_POST['mensaje'] ?? '');
        
        $codigoCupon = trim($_POST['codigo_cupon'] ?? '');
        $codigoCupon = !empty($codigoCupon) ? strtoupper($codigoCupon) : null;

        $tipoBeneficio = $_POST['tipo_beneficio'] ?? 'porcentaje';
        $valorBeneficio = floatval($_POST['valor_beneficio'] ?? 0);
        $descPorcentaje = ($tipoBeneficio === 'porcentaje' && $valorBeneficio > 0) ? $valorBeneficio : null;
        $descMonto = ($tipoBeneficio === 'monto' && $valorBeneficio > 0) ? $valorBeneficio : null;

        $soloPorCuenta = isset($_POST['solo_por_cuenta']) ? 1 : 0;
        $soloNuevos = isset($_POST['solo_nuevos_clientes']) ? 1 : 0;

        $fechaInicio = !empty($_POST['fecha_inicio']) ? str_replace('T', ' ', $_POST['fecha_inicio']) : date('Y-m-d H:i:s');
        $fechaFin = !empty($_POST['fecha_fin']) ? str_replace('T', ' ', $_POST['fecha_fin']) : null;
        $estado = ($_POST['estado'] ?? 'activo') === 'inactivo' ? 'inactivo' : 'activo';

        if ($idAlerta <= 0 || empty($titulo) || empty($mensaje)) {
            $mensajeAccion = 'Datos incompletos para actualizar la alerta.';
            $tipoMensajeAccion = 'error';
        } else {
            $stmt = $conexion->prepare("UPDATE notificaciones_descuentos SET 
                titulo = ?, mensaje = ?, tipo = ?, codigo_cupon = ?, descuento_porcentaje = ?, descuento_monto = ?, 
                solo_por_cuenta = ?, solo_nuevos_clientes = ?, fecha_inicio = ?, fecha_fin = ?, estado = ? 
                WHERE id_alerta = ?");
            $stmt->bind_param("ssssddiisssi", $titulo, $mensaje, $tipo, $codigoCupon, $descPorcentaje, $descMonto, $soloPorCuenta, $soloNuevos, $fechaInicio, $fechaFin, $estado, $idAlerta);

            if ($stmt->execute()) {
                StockMasterLogger::user('Centro de Alertas', 'Alerta de descuento actualizada', [
                    'id_alerta' => $idAlerta,
                    'titulo' => $titulo,
                    'tipo' => $tipo,
                    'estado' => $estado,
                    'admin_id' => $adminId
                ]);
                $mensajeAccion = 'Alerta <strong>' . htmlspecialchars($titulo) . '</strong> actualizada correctamente.';
                $tipoMensajeAccion = 'exito';
            } else {
                $mensajeAccion = 'Error al actualizar la alerta: ' . $conexion->error;
                $tipoMensajeAccion = 'error';
            }
            $stmt->close();
        }

    } elseif ($action === 'toggle_alerta_descuento') {
        $tabActiva = 'alertas';
        $idAlerta = intval($_POST['id_alerta'] ?? 0);
        if ($idAlerta > 0) {
            $stmtT = $conexion->prepare("UPDATE notificaciones_descuentos SET estado = IF(estado = 'activo', 'inactivo', 'activo') WHERE id_alerta = ?");
            $stmtT->bind_param("i", $idAlerta);
            if ($stmtT->execute()) {
                StockMasterLogger::user('Centro de Alertas', 'Estado de alerta alternado', ['id_alerta' => $idAlerta, 'admin_id' => $adminId]);
                $mensajeAccion = 'El estado de la alerta de descuento fue modificado con éxito.';
                $tipoMensajeAccion = 'exito';
            }
            $stmtT->close();
        }

    } elseif ($action === 'eliminar_alerta_descuento') {
        $tabActiva = 'alertas';
        $idAlerta = intval($_POST['id_alerta'] ?? 0);
        if ($idAlerta > 0) {
            $stmtD = $conexion->prepare("DELETE FROM notificaciones_descuentos WHERE id_alerta = ?");
            $stmtD->bind_param("i", $idAlerta);
            if ($stmtD->execute()) {
                StockMasterLogger::user('Centro de Alertas', 'Alerta de descuento eliminada', ['id_alerta' => $idAlerta, 'admin_id' => $adminId]);
                $mensajeAccion = 'Alerta de descuento eliminada correctamente.';
                $tipoMensajeAccion = 'exito';
            } else {
                $mensajeAccion = 'Error al eliminar la alerta: ' . $conexion->error;
                $tipoMensajeAccion = 'error';
            }
            $stmtD->close();
        }

    // ── CONFIGURACIÓN DE ALERTAS AUTOMÁTICAS DE STOCK (SISTEMA) ──────────────
    } elseif ($action === 'guardar_umbral_stock') {
        $tabActiva = 'stock';
        $nuevoUmbral = max(1, intval($_POST['umbral_stock'] ?? 5));
        $stmtU = $conexion->prepare("INSERT INTO configuracion_sistema (clave, valor, descripcion) 
            VALUES ('stock_umbral_alerta_automatica', ?, 'Umbral global de existencias mínimas para alertas automáticas a administradores')
            ON DUPLICATE KEY UPDATE valor = VALUES(valor)");
        $valStr = strval($nuevoUmbral);
        $stmtU->bind_param("s", $valStr);
        if ($stmtU->execute()) {
            StockMasterLogger::user('Centro de Alertas', 'Umbral automático de existencias actualizado', [
                'nuevo_umbral' => $nuevoUmbral,
                'admin_id' => $adminId
            ]);
            $mensajeAccion = 'Umbral global de existencias mínimas actualizado a <strong>' . $nuevoUmbral . ' unidades</strong>.';
            $tipoMensajeAccion = 'exito';
        } else {
            $mensajeAccion = 'Error al guardar el umbral: ' . $conexion->error;
            $tipoMensajeAccion = 'error';
        }
        $stmtU->close();

    // ── GESTIÓN DE PLANTILLAS DE MENSAJERÍA (EMAIL / WHATSAPP / SISTEMA) ────
    } elseif ($action === 'crear_plantilla') {
        $tabActiva = 'plantillas';
        $tipo = trim($_POST['tipo'] ?? '');
        $canal = trim($_POST['canal'] ?? 'email');
        if (!in_array($canal, ['email', 'whatsapp', 'sistema'])) $canal = 'email';
        $asunto = trim($_POST['asunto'] ?? '');
        $cuerpo = trim($_POST['cuerpo'] ?? '');
        $variables = trim($_POST['variables_disponibles'] ?? '{cliente}, {pedido}, {total}, {enlace}');
        $estado = ($_POST['estado'] ?? 'activo') === 'inactivo' ? 'inactivo' : 'activo';

        if (empty($tipo) || empty($asunto) || empty($cuerpo)) {
            $mensajeAccion = 'El tipo de alerta, asunto y cuerpo del mensaje son campos obligatorios.';
            $tipoMensajeAccion = 'error';
        } else {
            $stmt = $conexion->prepare("INSERT INTO notificaciones_plantillas (tipo, canal, asunto, cuerpo, variables_disponibles, estado) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("ssssss", $tipo, $canal, $asunto, $cuerpo, $variables, $estado);
            if ($stmt->execute()) {
                $idNueva = $conexion->insert_id;
                StockMasterLogger::user('Plantillas de Notificaciones', 'Plantilla creada', [
                    'id_notificacion' => $idNueva,
                    'tipo' => $tipo,
                    'canal' => $canal,
                    'admin_id' => $adminId
                ]);
                $mensajeAccion = 'Plantilla <strong>' . htmlspecialchars($tipo) . '</strong> creada exitosamente.';
                $tipoMensajeAccion = 'exito';
            } else {
                $mensajeAccion = 'Error al guardar la plantilla: ' . $conexion->error;
                $tipoMensajeAccion = 'error';
            }
            $stmt->close();
        }

    } elseif ($action === 'editar_plantilla') {
        $tabActiva = 'plantillas';
        $idNotif = intval($_POST['id_notificacion'] ?? 0);
        $tipo = trim($_POST['tipo'] ?? '');
        $canal = trim($_POST['canal'] ?? 'email');
        if (!in_array($canal, ['email', 'whatsapp', 'sistema'])) $canal = 'email';
        $asunto = trim($_POST['asunto'] ?? '');
        $cuerpo = trim($_POST['cuerpo'] ?? '');
        $variables = trim($_POST['variables_disponibles'] ?? '');
        $estado = ($_POST['estado'] ?? 'activo') === 'inactivo' ? 'inactivo' : 'activo';

        if ($idNotif <= 0 || empty($tipo) || empty($asunto) || empty($cuerpo)) {
            $mensajeAccion = 'Datos incompletos para actualizar la plantilla.';
            $tipoMensajeAccion = 'error';
        } else {
            $stmt = $conexion->prepare("UPDATE notificaciones_plantillas SET tipo = ?, canal = ?, asunto = ?, cuerpo = ?, variables_disponibles = ?, estado = ? WHERE id_notificacion = ?");
            $stmt->bind_param("ssssssi", $tipo, $canal, $asunto, $cuerpo, $variables, $estado, $idNotif);
            if ($stmt->execute()) {
                StockMasterLogger::user('Plantillas de Notificaciones', 'Plantilla actualizada', [
                    'id_notificacion' => $idNotif,
                    'tipo' => $tipo,
                    'canal' => $canal,
                    'estado' => $estado,
                    'admin_id' => $adminId
                ]);
                $mensajeAccion = 'Plantilla <strong>' . htmlspecialchars($tipo) . '</strong> actualizada correctamente.';
                $tipoMensajeAccion = 'exito';
            } else {
                $mensajeAccion = 'Error al actualizar la plantilla: ' . $conexion->error;
                $tipoMensajeAccion = 'error';
            }
            $stmt->close();
        }

    } elseif ($action === 'eliminar_plantilla') {
        $tabActiva = 'plantillas';
        $idNotif = intval($_POST['id_notificacion'] ?? 0);

        if ($idNotif <= 0) {
            $mensajeAccion = 'ID de plantilla inválido.';
            $tipoMensajeAccion = 'error';
        } else {
            $stmtNom = $conexion->prepare("SELECT tipo FROM notificaciones_plantillas WHERE id_notificacion = ?");
            $stmtNom->bind_param("i", $idNotif);
            $stmtNom->execute();
            $resNom = $stmtNom->get_result();
            $tipoNom = 'Plantilla #' . $idNotif;
            if ($resNom && $rowN = $resNom->fetch_assoc()) {
                $tipoNom = $rowN['tipo'];
            }
            $stmtNom->close();

            $stmtDel = $conexion->prepare("DELETE FROM notificaciones_plantillas WHERE id_notificacion = ?");
            $stmtDel->bind_param("i", $idNotif);
            if ($stmtDel->execute()) {
                StockMasterLogger::user('Plantillas de Notificaciones', 'Plantilla eliminada', [
                    'id_notificacion' => $idNotif,
                    'tipo' => $tipoNom,
                    'admin_id' => $adminId
                ]);
                $mensajeAccion = 'Plantilla <strong>' . htmlspecialchars($tipoNom) . '</strong> eliminada correctamente.';
                $tipoMensajeAccion = 'exito';
            } else {
                $mensajeAccion = 'Error al eliminar la plantilla de la base de datos.';
                $tipoMensajeAccion = 'error';
            }
            $stmtDel->close();
        }
    }
    }
}

// Paso 5: Consultar registros para visualización

// 1. Alertas de Cupones y Descuentos
$alertasFilas = [];
$totActivas = 0;
$totNuevos = 0;
$totCuponesCuenta = 0;

if ($dbConectado) {
    $resA = @$conexion->query("SELECT * FROM notificaciones_descuentos ORDER BY id_alerta DESC");
    if ($resA && $resA->num_rows > 0) {
        while ($a = $resA->fetch_assoc()) {
            $alertasFilas[] = $a;
            if ($a['estado'] === 'activo') $totActivas++;
            if ($a['tipo'] === 'nuevo_cliente' || $a['solo_nuevos_clientes'] == 1) $totNuevos++;
            if ($a['tipo'] === 'cupon_cuenta' || $a['solo_por_cuenta'] == 1) $totCuponesCuenta++;
        }
    }
}

// 2. Alertas Automáticas de Stock para Administradores
$umbralGlobalStock = 5;
$resConfStock = @$conexion->query("SELECT valor FROM configuracion_sistema WHERE clave = 'stock_umbral_alerta_automatica' LIMIT 1");
if ($resConfStock && $rC = $resConfStock->fetch_assoc()) {
    $umbralGlobalStock = max(1, intval($rC['valor']));
}

$productosCriticos = [];
$totalProductosMonitoreados = 0;
if ($dbConectado) {
    $resTotP = @$conexion->query("SELECT COUNT(*) as tot FROM productos WHERE estado = 'activo'");
    if ($resTotP) {
        $totalProductosMonitoreados = intval($resTotP->fetch_assoc()['tot'] ?? 0);
    }

    $sqlCrit = "SELECT id_producto, sku, nombre, departamento, stock, COALESCE(punto_reorden, $umbralGlobalStock) as reorden, estado 
                FROM productos 
                WHERE stock <= COALESCE(punto_reorden, $umbralGlobalStock) AND estado = 'activo' 
                ORDER BY stock ASC";
    $resCrit = @$conexion->query($sqlCrit);
    if ($resCrit && $resCrit->num_rows > 0) {
        while ($p = $resCrit->fetch_assoc()) {
            $productosCriticos[] = $p;
        }
    }
}

// 3. Plantillas de Mensajería
$notifFilas = [];
if ($dbConectado) {
    $resN = @$conexion->query("SELECT * FROM notificaciones_plantillas ORDER BY id_notificacion ASC");
    if ($resN && $resN->num_rows > 0) {
        while ($n = $resN->fetch_assoc()) {
            $notifFilas[] = $n;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es-mx">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Centro de Alertas y Notificaciones - StockMaster POS</title>
    <!-- Hojas de estilos del sistema -->
    <?php $archivosCss = ['styles', 'app-enterprise', 'notificaciones']; include __DIR__ . '/../componentes/cargador_css.php'; ?>
    <!-- Librería externa de íconos Lucide -->
    <script src="../js/vendor/lucide.min.js?v=0.469.0" integrity="sha384-hJnF5AwidE18GSWTAGHv3ByzzvfNZ1Tcx5y1UUV3WkauuMCEzBJBMSwSt/PUPXnM"></script>
    <!-- Script de cabecera -->
    <script src="../js/app-header.js?v=<?php echo defined('STOCKMASTER_APP_VERSION') ? STOCKMASTER_APP_VERSION : '3.0.0'; ?>"></script>
</head>
<body>
    <!-- Inclusión de la cabecera modular -->
    <?php include __DIR__ . '/../componentes/cabecera.php'; ?>
    
    <!-- Contenedor estructural del layout -->
    <div class="layout-inferior">
        <!-- Barra lateral fija de navegación modular -->
        <?php include __DIR__ . '/../componentes/sidebar.php'; ?>

        <!-- Área de trabajo de notificaciones -->
        <main class="area-trabajo">
            <div class="cintillo"><p>Configuración y monitoreo de alertas de la tienda. Sistema segmentado: Cupones de clientes y Alertas automáticas de inventario.</p></div>
            <div class="contenido">
                
                <!-- Encabezado con título y descripción -->
                <div class="dashboard-header" style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 20px; flex-wrap: wrap; gap: 14px;">
                    <div>
                        <h2>Centro de Alertas y Notificaciones 🔔</h2>
                        <p>Gestione de forma independiente los cupones para clientes y las alertas automáticas de existencias para administradores.</p>
                    </div>
                    <div style="display: flex; gap: 10px; align-items: center;">
                        <button type="button" class="btn-primario" data-notif-action="crear-alerta" style="padding: 9px 18px; font-size: 13px; font-weight: 700; display: inline-flex; align-items: center; gap: 8px; cursor: pointer;">
                            <i data-lucide="plus-circle" style="width: 16px; height: 16px;"></i> Nuevo Cupón / Descuento
                        </button>
                    </div>
                </div>

                <!-- Mensaje de resultado de acción -->
                <?php if (!empty($mensajeAccion)): ?>
                <div style="display: flex; align-items: center; gap: 10px; padding: 12px 16px; border-radius: 8px; margin-bottom: 18px; font-size: 13.5px;
                     background-color: <?php echo $tipoMensajeAccion === 'exito' ? 'rgba(16,185,129,0.12)' : 'rgba(239,68,68,0.12)'; ?>;
                     border: 1px solid <?php echo $tipoMensajeAccion === 'exito' ? 'rgba(16,185,129,0.35)' : 'rgba(239,68,68,0.35)'; ?>;
                     color: <?php echo $tipoMensajeAccion === 'exito' ? '#065f46' : '#991b1b'; ?>;">
                    <i data-lucide="<?php echo $tipoMensajeAccion === 'exito' ? 'check-circle-2' : 'alert-circle'; ?>" style="width: 18px; height: 18px; flex-shrink: 0;"></i>
                    <span><?php echo $mensajeAccion; ?></span>
                </div>
                <?php endif; ?>

                <!-- Pestañas de Navegación Segmentada (Separadas claramente) -->
                <div class="notif-tab-nav">
                    <button type="button" class="tab-btn <?php echo $tabActiva === 'alertas' ? 'active' : ''; ?>" id="tab-btn-alertas" data-notif-tab="alertas">
                        <i data-lucide="ticket" style="width: 17px; height: 17px;"></i> Cupones y Descuentos Manuales (Tienda)
                        <span class="tab-badge"><?php echo count($alertasFilas); ?></span>
                    </button>
                    <button type="button" class="tab-btn tab-stock <?php echo $tabActiva === 'stock' ? 'active' : ''; ?>" id="tab-btn-stock" data-notif-tab="stock">
                        <i data-lucide="alert-triangle" style="width: 17px; height: 17px; color: #ef4444;"></i> Alertas Automáticas de Stock (Admin)
                        <span class="tab-badge" style="background: rgba(239,68,68,0.15); color: #ef4444;"><?php echo count($productosCriticos); ?></span>
                    </button>
                    <button type="button" class="tab-btn <?php echo $tabActiva === 'plantillas' ? 'active' : ''; ?>" id="tab-btn-plantillas" data-notif-tab="plantillas">
                        <i data-lucide="mail" style="width: 17px; height: 17px;"></i> Plantillas de Mensajería (Email / WhatsApp)
                        <span class="tab-badge"><?php echo count($notifFilas); ?></span>
                    </button>
                </div>

                <!-- ══════════════════════════════════════════════════════════════ -->
                <!-- PESTAÑA 1: CUPONES Y DESCUENTOS MANUALES                       -->
                <!-- ══════════════════════════════════════════════════════════════ -->
                <div id="panel-alertas" style="<?php echo $tabActiva === 'alertas' ? '' : 'display: none;'; ?>">
                    
                    <!-- Tarjetas de métricas rápidas -->
                    <div class="metric-cards-grid">
                        <div class="metric-card">
                            <div class="metric-icon-box" style="background: rgba(245, 158, 11, 0.12); color: #f59e0b;">
                                <i data-lucide="ticket" style="width: 22px; height: 22px;"></i>
                            </div>
                            <div>
                                <div class="metric-val"><?php echo count($alertasFilas); ?></div>
                                <div class="metric-lbl">Total Cupones y Promos</div>
                            </div>
                        </div>

                        <div class="metric-card">
                            <div class="metric-icon-box" style="background: rgba(16, 185, 129, 0.12); color: #10b981;">
                                <i data-lucide="check-circle" style="width: 22px; height: 22px;"></i>
                            </div>
                            <div>
                                <div class="metric-val"><?php echo $totActivas; ?></div>
                                <div class="metric-lbl">Activas en Tienda (Header)</div>
                            </div>
                        </div>

                        <div class="metric-card">
                            <div class="metric-icon-box" style="background: rgba(139, 92, 246, 0.12); color: #8b5cf6;">
                                <i data-lucide="tag" style="width: 22px; height: 22px;"></i>
                            </div>
                            <div>
                                <div class="metric-val"><?php echo $totCuponesCuenta; ?></div>
                                <div class="metric-lbl">Cupones (1 por cuenta)</div>
                            </div>
                        </div>

                        <div class="metric-card">
                            <div class="metric-icon-box" style="background: rgba(59, 130, 246, 0.12); color: #3b82f6;">
                                <i data-lucide="gift" style="width: 22px; height: 22px;"></i>
                            </div>
                            <div>
                                <div class="metric-val"><?php echo $totNuevos; ?></div>
                                <div class="metric-lbl">Bienvenida Nuevo Cliente</div>
                            </div>
                        </div>
                    </div>

                    <!-- Tabla de Alertas de Descuentos -->
                    <div class="tabla-contenedor">
                        <table class="tabla-enterprise">
                            <thead>
                                <tr>
                                    <th>Campaña / Alerta</th>
                                    <th>Tipo</th>
                                    <th>Mensaje al Cliente</th>
                                    <th>Cupón / Beneficio</th>
                                    <th>Restricciones</th>
                                    <th>Vigencia</th>
                                    <th>Estado</th>
                                    <th style="text-align: center;">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($alertasFilas)): ?>
                                    <?php foreach ($alertasFilas as $al): 
                                        $esActiva = ($al['estado'] === 'activo');
                                        
                                        // Badge de tipo
                                        $tipoIcon = 'package';
                                        $tipoClase = 'general';
                                        $tipoTexto = 'Promoción General';
                                        if ($al['tipo'] === 'nuevo_cliente') {
                                            $tipoIcon = 'gift';
                                            $tipoClase = 'nuevo';
                                            $tipoTexto = 'Nuevo Cliente';
                                        } elseif ($al['tipo'] === 'cupon_cuenta') {
                                            $tipoIcon = 'ticket';
                                            $tipoClase = 'cuenta';
                                            $tipoTexto = 'Cupón por Cuenta';
                                        }

                                        // Formato de beneficio
                                        $beneficioTexto = '—';
                                        if (!empty($al['descuento_porcentaje']) && floatval($al['descuento_porcentaje']) > 0) {
                                            $beneficioTexto = '<span style="font-weight: 800; color: #10b981;">' . floatval($al['descuento_porcentaje']) . '% OFF</span>';
                                        } elseif (!empty($al['descuento_monto']) && floatval($al['descuento_monto']) > 0) {
                                            $beneficioTexto = '<span style="font-weight: 800; color: #10b981;">$' . number_format(floatval($al['descuento_monto']), 2) . ' MXN</span>';
                                        }

                                        // Formato de vigencia
                                        $vigenciaTexto = 'Indefinida';
                                        if (!empty($al['fecha_fin'])) {
                                            $vigenciaTexto = 'Hasta ' . date('d/m/Y', strtotime($al['fecha_fin']));
                                        }
                                    ?>
                                        <tr>
                                            <td style="font-weight: 700; color: var(--color-texto);">
                                                <?php echo htmlspecialchars($al['titulo']); ?>
                                            </td>
                                            <td>
                                                <span class="pill-tag <?php echo $tipoClase; ?>">
                                                    <i data-lucide="<?php echo $tipoIcon; ?>" style="width: 12px; height: 12px;"></i>
                                                    <?php echo $tipoTexto; ?>
                                                </span>
                                            </td>
                                            <td style="font-size: 13px; color: var(--color-texto-suave); max-width: 260px;">
                                                <?php echo htmlspecialchars($al['mensaje']); ?>
                                            </td>
                                            <td>
                                                <div style="display: flex; flex-direction: column; gap: 4px;">
                                                    <?php if (!empty($al['codigo_cupon'])): ?>
                                                        <span class="code-pill">
                                                            <i data-lucide="tag" style="width: 11px; height: 11px; color: var(--accent);"></i>
                                                            <?php echo htmlspecialchars($al['codigo_cupon']); ?>
                                                        </span>
                                                    <?php endif; ?>
                                                    <div style="font-size: 12px;"><?php echo $beneficioTexto; ?></div>
                                                </div>
                                            </td>
                                            <td>
                                                <div style="display: flex; flex-direction: column; gap: 4px; font-size: 11.5px;">
                                                    <?php if ($al['solo_por_cuenta']): ?>
                                                        <span style="color: #8b5cf6; font-weight: 700;">⚠️ 1 uso por cuenta</span>
                                                    <?php endif; ?>
                                                    <?php if ($al['solo_nuevos_clientes']): ?>
                                                        <span style="color: #10b981; font-weight: 700;">🌟 Primer pedido</span>
                                                    <?php endif; ?>
                                                    <?php if (!$al['solo_por_cuenta'] && !$al['solo_nuevos_clientes']): ?>
                                                        <span style="color: var(--color-texto-suave);">Público general</span>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                            <td style="font-size: 12px; color: var(--color-texto-suave); white-space: nowrap;">
                                                <?php echo $vigenciaTexto; ?>
                                            </td>
                                            <td>
                                                <form method="post" action="notificaciones.php" style="display: inline;">
                                                    <?php echo campoTokenCSRF(); ?>
                                                    <input type="hidden" name="action" value="toggle_alerta_descuento">
                                                    <input type="hidden" name="id_alerta" value="<?php echo intval($al['id_alerta']); ?>">
                                                    <button type="submit" title="Clic para alternar estado"
                                                            style="background: none; border: none; cursor: pointer; padding: 0; font-size: 12.5px; font-weight: 700; color: <?php echo $esActiva ? '#10b981' : '#ef4444'; ?>;">
                                                        ● <?php echo ucfirst($al['estado']); ?>
                                                    </button>
                                                </form>
                                            </td>
                                            <td style="text-align: center; white-space: nowrap;">
                                                <div style="display: flex; gap: 8px; justify-content: center;">
                                                    <button type="button" class="btn-tabla-accion"
                                                        data-alerta-editar="<?php echo htmlspecialchars(json_encode($al, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8'); ?>">
                                                        <i data-lucide="edit-3" style="width: 13px; height: 13px; vertical-align: middle;"></i> Editar
                                                    </button>
                                                    <button type="button" class="btn-tabla-accion"
                                                        style="background-color: rgba(239,68,68,0.12); color: #ef4444; border-color: rgba(239,68,68,0.35);"
                                                        data-alerta-del-id="<?php echo intval($al['id_alerta']); ?>" data-alerta-del-titulo="<?php echo htmlspecialchars($al['titulo'], ENT_QUOTES, 'UTF-8'); ?>">
                                                        <i data-lucide="trash-2" style="width: 13px; height: 13px; vertical-align: middle;"></i> Eliminar
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="8" style="text-align: center; color: var(--color-texto-suave); padding: 40px 20px;">
                                            <i data-lucide="ticket" style="width: 40px; height: 40px; margin-bottom: 10px; opacity: 0.35;"></i>
                                            <div style="font-size: 14px; font-weight: 600; color: var(--color-texto);">No hay cupones o promociones configuradas.</div>
                                            <p style="font-size: 12.5px; margin: 6px 0 16px;">Configure una alerta para ofrecer descuentos de bienvenida o cupones limitados por cuenta.</p>
                                            <button type="button" class="btn-primario" data-notif-action="crear-alerta" style="padding: 7px 16px; font-size: 12.5px;">
                                                <i data-lucide="plus" style="width: 14px; height: 14px; vertical-align: middle;"></i> Crear Primer Cupón
                                            </button>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- ══════════════════════════════════════════════════════════════ -->
                <!-- PESTAÑA 2: ALERTAS AUTOMÁTICAS DE STOCK (SOLO ADMINISTRADORES) -->
                <!-- ══════════════════════════════════════════════════════════════ -->
                <div id="panel-stock" style="<?php echo $tabActiva === 'stock' ? '' : 'display: none;'; ?>">
                    
                    <!-- Métricas de Existencias Críticas -->
                    <div class="metric-cards-grid">
                        <div class="metric-card">
                            <div class="metric-icon-box" style="background: rgba(239, 68, 68, 0.12); color: #ef4444;">
                                <i data-lucide="alert-triangle" style="width: 22px; height: 22px;"></i>
                            </div>
                            <div>
                                <div class="metric-val" style="color: #ef4444;"><?php echo count($productosCriticos); ?></div>
                                <div class="metric-lbl">Productos en Stock Crítico</div>
                            </div>
                        </div>

                        <div class="metric-card">
                            <div class="metric-icon-box" style="background: rgba(59, 130, 246, 0.12); color: #3b82f6;">
                                <i data-lucide="sliders" style="width: 22px; height: 22px;"></i>
                            </div>
                            <div>
                                <div class="metric-val"><?php echo $umbralGlobalStock; ?> uds.</div>
                                <div class="metric-lbl">Umbral Global de Alerta</div>
                            </div>
                        </div>

                        <div class="metric-card">
                            <div class="metric-icon-box" style="background: rgba(16, 185, 129, 0.12); color: #10b981;">
                                <i data-lucide="boxes" style="width: 22px; height: 22px;"></i>
                            </div>
                            <div>
                                <div class="metric-val"><?php echo $totalProductosMonitoreados; ?></div>
                                <div class="metric-lbl">Productos Monitoreados</div>
                            </div>
                        </div>
                    </div>

                    <!-- Caja de Configuración de Umbral Automático -->
                    <div class="config-box">
                        <div>
                            <h4 style="margin: 0 0 5px 0; color: var(--color-texto); font-size: 15px; display: flex; align-items: center; gap: 8px;">
                                <i data-lucide="sliders" style="width: 17px; height: 17px; color: var(--accent);"></i>
                                Umbral de Detección Automática de Existencias
                            </h4>
                            <p style="margin: 0; color: var(--color-texto-suave); font-size: 13px; max-width: 650px;">
                                El sistema dispara automáticamente alertas en la campana de los administradores cuando un producto tenga existencias iguales o inferiores a este umbral (o a su punto de reorden individual).
                            </p>
                        </div>
                        <form method="post" action="notificaciones.php?tab=stock" style="display: flex; gap: 10px; align-items: center;">
                            <?php echo campoTokenCSRF(); ?>
                            <input type="hidden" name="action" value="guardar_umbral_stock">
                            <div style="display: flex; align-items: center; gap: 8px;">
                                <label style="font-size: 12.5px; font-weight: 700; color: var(--color-texto); white-space: nowrap;">Mínimo general:</label>
                                <input type="number" name="umbral_stock" value="<?php echo $umbralGlobalStock; ?>" min="1" max="999" required
                                    style="width: 80px; padding: 7px 10px; border-radius: 7px; border: 1px solid var(--color-borde); background: var(--fondo-principal); color: var(--color-texto); font-size: 13px; font-weight: 700; text-align: center;">
                            </div>
                            <button type="submit" class="btn-primario" style="padding: 7px 16px; font-size: 12.5px; font-weight: 700;">
                                <i data-lucide="save" style="width: 14px; height: 14px; vertical-align: middle;"></i> Guardar Umbral
                            </button>
                        </form>
                    </div>

                    <!-- Tabla de Productos que Disparan Alerta Automática de Stock -->
                    <div class="tabla-contenedor">
                        <table class="tabla-enterprise">
                            <thead>
                                <tr>
                                    <th>Producto</th>
                                    <th>Departamento</th>
                                    <th>Existencias Actuales</th>
                                    <th>Punto de Reorden</th>
                                    <th>Estado de Salud</th>
                                    <th style="text-align: center;">Acciones Operativas</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($productosCriticos)): ?>
                                    <?php foreach ($productosCriticos as $pc): 
                                        $stock = intval($pc['stock']);
                                        $reorden = intval($pc['reorden']);
                                        $esAgotado = ($stock <= 0);
                                    ?>
                                        <tr>
                                            <td style="font-weight: 700; color: var(--color-texto);">
                                                <div style="display: flex; align-items: center; gap: 8px;">
                                                    <i data-lucide="alert-triangle" style="width: 15px; height: 15px; color: #ef4444;"></i>
                                                    <div>
                                                        <div><?php echo htmlspecialchars($pc['nombre']); ?></div>
                                                        <span style="font-size: 11px; font-family: monospace; color: var(--color-texto-suave);">SKU: <?php echo htmlspecialchars($pc['sku'] ?? '—'); ?></span>
                                                    </div>
                                                </div>
                                            </td>
                                            <td>
                                                <span style="background: rgba(0,0,0,0.06); padding: 3px 8px; border-radius: 6px; font-size: 11.5px; font-weight: 600; text-transform: capitalize;">
                                                    <?php echo htmlspecialchars($pc['departamento']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <span style="font-size: 14px; font-weight: 800; color: <?php echo $esAgotado ? '#ef4444' : '#f59e0b'; ?>;">
                                                    <?php echo $stock; ?> unidades
                                                </span>
                                            </td>
                                            <td style="font-size: 13px; color: var(--color-texto-suave);">
                                                <?php echo $reorden; ?> unidades
                                            </td>
                                            <td>
                                                <?php if ($esAgotado): ?>
                                                    <span style="background: rgba(239,68,68,0.15); color: #ef4444; padding: 3px 8px; border-radius: 6px; font-size: 11px; font-weight: 800;">
                                                        ● AGOTADO
                                                    </span>
                                                <?php else: ?>
                                                    <span style="background: rgba(245,158,11,0.15); color: #f59e0b; padding: 3px 8px; border-radius: 6px; font-size: 11px; font-weight: 800;">
                                                        ● STOCK BAJO
                                                    </span>
                                                <?php endif; ?>
                                            </td>
                                            <td style="text-align: center; white-space: nowrap;">
                                                <div style="display: flex; gap: 8px; justify-content: center;">
                                                    <a href="gestion_inventario.php" class="btn-tabla-accion" style="text-decoration: none; display: inline-flex; align-items: center; gap: 5px;">
                                                        <i data-lucide="package" style="width: 13px; height: 13px;"></i> Gestionar
                                                    </a>
                                                    <a href="kardex.php" class="btn-tabla-accion" style="text-decoration: none; display: inline-flex; align-items: center; gap: 5px; background: rgba(59,130,246,0.1); color: #3b82f6; border-color: rgba(59,130,246,0.3);">
                                                        <i data-lucide="plus-circle" style="width: 13px; height: 13px;"></i> Reabastecer (Kardex)
                                                    </a>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="6" style="text-align: center; color: var(--color-texto-suave); padding: 40px 20px;">
                                            <i data-lucide="check-circle-2" style="width: 42px; height: 42px; color: #10b981; margin-bottom: 10px;"></i>
                                            <div style="font-size: 15px; font-weight: 700; color: var(--color-texto);">Inventario en Óptimas Condiciones</div>
                                            <p style="font-size: 13px; margin: 6px 0 0;">Ningún producto tiene existencias por debajo del umbral de alerta (<?php echo $umbralGlobalStock; ?> piezas).</p>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- ══════════════════════════════════════════════════════════════ -->
                <!-- PESTAÑA 3: PLANTILLAS DE MENSAJERÍA AUTOMÁTICA                 -->
                <!-- ══════════════════════════════════════════════════════════════ -->
                <div id="panel-plantillas" style="<?php echo $tabActiva === 'plantillas' ? '' : 'display: none;'; ?>">
                    
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
                        <p style="margin: 0; color: var(--color-texto-suave); font-size: 13px;">Plantillas automáticas para envíos por correo electrónico y WhatsApp.</p>
                        <button type="button" class="btn-primario" data-notif-action="crear-plantilla" style="padding: 7px 16px; font-size: 12.5px; font-weight: 700; display: inline-flex; align-items: center; gap: 6px; cursor: pointer;">
                            <i data-lucide="plus-circle" style="width: 15px; height: 15px;"></i> Nueva Plantilla
                        </button>
                    </div>

                    <div class="tabla-contenedor">
                        <table class="tabla-enterprise">
                            <thead>
                                <tr>
                                    <th>Tipo de Alerta</th>
                                    <th>Canal</th>
                                    <th>Asunto Predefinido</th>
                                    <th>Variables</th>
                                    <th>Estado</th>
                                    <th style="text-align: center;">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($notifFilas)): ?>
                                    <?php foreach ($notifFilas as $nt): 
                                        $esActiva = (strtolower($nt['estado'] ?? 'activo') === 'activo');
                                        $canalBadge = '<span style="background: rgba(59,130,246,0.15); color: #3b82f6; padding: 3px 8px; border-radius: 6px; font-size: 11px; font-weight: 700;">✉️ Correo</span>';
                                        if ($nt['canal'] === 'whatsapp') {
                                            $canalBadge = '<span style="background: rgba(16,185,129,0.15); color: #10b981; padding: 3px 8px; border-radius: 6px; font-size: 11px; font-weight: 700;">📱 WhatsApp</span>';
                                        } elseif ($nt['canal'] === 'sistema') {
                                            $canalBadge = '<span style="background: rgba(245,158,11,0.15); color: #f59e0b; padding: 3px 8px; border-radius: 6px; font-size: 11px; font-weight: 700;">🔔 Sistema</span>';
                                        }
                                    ?>
                                        <tr>
                                            <td style="font-weight: 700; color: var(--color-texto);">
                                                <?php echo htmlspecialchars($nt['tipo']); ?>
                                            </td>
                                            <td><?php echo $canalBadge; ?></td>
                                            <td style="font-size: 13px; color: var(--color-texto);"><?php echo htmlspecialchars($nt['asunto']); ?></td>
                                            <td><code style="background: rgba(0,0,0,0.05); padding: 2px 6px; border-radius: 4px; font-size: 11px;"><?php echo htmlspecialchars($nt['variables_disponibles'] ?? '{cliente}'); ?></code></td>
                                            <td><span style="color: <?php echo $esActiva ? '#10b981' : '#ef4444'; ?>; font-weight: 700;">● <?php echo ucfirst($nt['estado']); ?></span></td>
                                            <td style="text-align: center; white-space: nowrap;">
                                                <div style="display: flex; gap: 8px; justify-content: center;">
                                                    <button type="button" class="btn-tabla-accion"
                                                        data-plantilla-editar="<?php echo htmlspecialchars(json_encode($nt, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8'); ?>">
                                                        <i data-lucide="edit-3" style="width: 13px; height: 13px; vertical-align: middle;"></i> Editar
                                                    </button>
                                                    <button type="button" class="btn-tabla-accion"
                                                        style="background-color: rgba(239,68,68,0.12); color: #ef4444; border-color: rgba(239,68,68,0.35);"
                                                        data-plantilla-del-id="<?php echo intval($nt['id_notificacion']); ?>" data-plantilla-del-tipo="<?php echo htmlspecialchars($nt['tipo'], ENT_QUOTES, 'UTF-8'); ?>">
                                                        <i data-lucide="trash-2" style="width: 13px; height: 13px; vertical-align: middle;"></i> Eliminar
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="6" style="text-align: center; color: var(--color-texto-suave); padding: 32px;">
                                            <i data-lucide="mail" style="width: 36px; height: 36px; margin-bottom: 8px; opacity: 0.4;"></i>
                                            <div><em>No hay plantillas registradas en la base de datos.</em></div>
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

    <!-- ══════════════════════════════════════════════════════════════════════ -->
    <!-- MODAL 1: CREAR / EDITAR ALERTA DE DESCUENTO O CUPÓN                  -->
    <!-- ══════════════════════════════════════════════════════════════════════ -->
    <div id="modal-alerta-descuento" style="display:none; position:fixed; inset:0; z-index:9999; background:rgba(0,0,0,0.6); align-items:center; justify-content:center;">
        <div style="background: var(--fondo-tarjeta); border: 1px solid var(--color-borde); border-radius: 14px; padding: 26px 28px; max-width: 620px; width: 94%; box-shadow: 0 24px 60px rgba(0,0,0,0.45); max-height: 92vh; overflow-y: auto;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; border-bottom: 1px solid var(--color-borde); padding-bottom: 12px;">
                <h3 id="modal-alerta-titulo-txt" style="color: var(--color-texto); font-size: 18px; margin: 0; display: flex; align-items: center; gap: 8px;">
                    <i data-lucide="ticket" style="width: 20px; height: 20px; color: var(--accent);"></i>
                    <span>Nueva Alerta de Descuento</span>
                </h3>
                <button type="button" data-notif-action="cerrar-alerta" style="background: none; border: none; font-size: 22px; cursor: pointer; color: var(--color-texto-suave); line-height: 1;">&times;</button>
            </div>

            <form method="post" action="notificaciones.php?tab=alertas" id="form-alerta-descuento">
                <?php echo campoTokenCSRF(); ?>
                <input type="hidden" name="action" id="alerta-action" value="crear_alerta_descuento">
                <input type="hidden" name="id_alerta" id="alerta-id" value="">

                <div style="display: flex; flex-direction: column; gap: 14px;">
                    
                    <!-- Tipo de Alerta -->
                    <div>
                        <label style="display: block; font-size: 12.5px; font-weight: 700; color: var(--color-texto); margin-bottom: 5px;">Tipo de Notificación *</label>
                        <select name="tipo" id="alerta-tipo"
                            style="width: 100%; box-sizing: border-box; padding: 9px 12px; border-radius: 8px; border: 1px solid var(--color-borde); background: var(--fondo-principal); color: var(--color-texto); font-size: 13.5px; font-weight: 600;">
                            <option value="promocion_general">📦 Promoción / Descuento General en Tienda</option>
                            <option value="nuevo_cliente">🌟 Descuento por ser Nuevo Cliente (Bienvenida)</option>
                            <option value="cupon_cuenta">🎟️ Cupón de Descuento (Solo aplica por cuenta)</option>
                        </select>
                    </div>

                    <!-- Título -->
                    <div>
                        <label style="display: block; font-size: 12.5px; font-weight: 700; color: var(--color-texto); margin-bottom: 5px;">Título de la Alerta *</label>
                        <input type="text" name="titulo" id="alerta-titulo" required placeholder="Ej. Promoción Activa, Descuento de Bienvenida..."
                            style="width: 100%; box-sizing: border-box; padding: 9px 12px; border-radius: 8px; border: 1px solid var(--color-borde); background: var(--fondo-principal); color: var(--color-texto); font-size: 13.5px;">
                    </div>

                    <!-- Mensaje Descriptivo -->
                    <div>
                        <label style="display: block; font-size: 12.5px; font-weight: 700; color: var(--color-texto); margin-bottom: 5px;">Mensaje al Cliente *</label>
                        <textarea name="mensaje" id="alerta-mensaje" rows="3" required placeholder="Ej. Descuento del 15% en Cuadernos Profesionales. Aplica ingresando tu cupón..."
                            style="width: 100%; box-sizing: border-box; padding: 9px 12px; border-radius: 8px; border: 1px solid var(--color-borde); background: var(--fondo-principal); color: var(--color-texto); font-size: 13px; font-family: inherit; resize: vertical;"></textarea>
                    </div>

                    <!-- Código de Cupón y Beneficio -->
                    <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 10px;">
                        <div>
                            <label style="display: block; font-size: 12px; font-weight: 700; color: var(--color-texto); margin-bottom: 5px;">Código de Cupón</label>
                            <input type="text" name="codigo_cupon" id="alerta-codigo-cupon" placeholder="Ej. PROMO15, BIENVENIDO10"
                                style="width: 100%; box-sizing: border-box; padding: 9px 10px; border-radius: 8px; border: 1px solid var(--color-borde); background: var(--fondo-principal); color: var(--color-texto); font-size: 13px; font-family: monospace; text-transform: uppercase;">
                        </div>
                        <div>
                            <label style="display: block; font-size: 12px; font-weight: 700; color: var(--color-texto); margin-bottom: 5px;">Tipo Beneficio</label>
                            <select name="tipo_beneficio" id="alerta-tipo-beneficio"
                                style="width: 100%; box-sizing: border-box; padding: 9px 10px; border-radius: 8px; border: 1px solid var(--color-borde); background: var(--fondo-principal); color: var(--color-texto); font-size: 13px;">
                                <option value="porcentaje">Porcentaje (%)</option>
                                <option value="monto">Monto Fijo ($ MXN)</option>
                            </select>
                        </div>
                        <div>
                            <label style="display: block; font-size: 12px; font-weight: 700; color: var(--color-texto); margin-bottom: 5px;">Valor del Descuento</label>
                            <input type="number" step="0.01" min="0" name="valor_beneficio" id="alerta-valor-beneficio" placeholder="Ej. 15.00"
                                style="width: 100%; box-sizing: border-box; padding: 9px 10px; border-radius: 8px; border: 1px solid var(--color-borde); background: var(--fondo-principal); color: var(--color-texto); font-size: 13px;">
                        </div>
                    </div>

                    <!-- Reglas y Restricciones de Uso (Checkboxes) -->
                    <div style="background: rgba(0,0,0,0.03); border: 1px solid var(--color-borde); border-radius: 8px; padding: 12px 14px;">
                        <span style="display: block; font-size: 12px; font-weight: 800; color: var(--color-texto); margin-bottom: 8px;">Restricciones y Audiencia:</span>
                        
                        <label style="display: flex; align-items: flex-start; gap: 8px; font-size: 12.5px; color: var(--color-texto); cursor: pointer; margin-bottom: 6px;">
                            <input type="checkbox" name="solo_por_cuenta" id="alerta-solo-cuenta" value="1" style="margin-top: 3px;">
                            <span><strong>Solo aplica 1 vez por cuenta</strong> (El cliente no podrá reutilizar este cupón una vez aplicado en su cuenta registrada).</span>
                        </label>

                        <label style="display: flex; align-items: flex-start; gap: 8px; font-size: 12.5px; color: var(--color-texto); cursor: pointer;">
                            <input type="checkbox" name="solo_nuevos_clientes" id="alerta-solo-nuevos" value="1" style="margin-top: 3px;">
                            <span><strong>Descuento por ser nuevo cliente</strong> (Aplica exclusivamente para usuarios en su primera compra o recién registrados).</span>
                        </label>
                    </div>

                    <!-- Vigencia y Estado -->
                    <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 10px;">
                        <div>
                            <label style="display: block; font-size: 12px; font-weight: 700; color: var(--color-texto); margin-bottom: 5px;">Fecha Inicio</label>
                            <input type="datetime-local" name="fecha_inicio" id="alerta-fecha-inicio"
                                style="width: 100%; box-sizing: border-box; padding: 8px 10px; border-radius: 8px; border: 1px solid var(--color-borde); background: var(--fondo-principal); color: var(--color-texto); font-size: 12px;">
                        </div>
                        <div>
                            <label style="display: block; font-size: 12px; font-weight: 700; color: var(--color-texto); margin-bottom: 5px;">Fecha Expiración (Opcional)</label>
                            <input type="datetime-local" name="fecha_fin" id="alerta-fecha-fin"
                                style="width: 100%; box-sizing: border-box; padding: 8px 10px; border-radius: 8px; border: 1px solid var(--color-borde); background: var(--fondo-principal); color: var(--color-texto); font-size: 12px;">
                        </div>
                        <div>
                            <label style="display: block; font-size: 12px; font-weight: 700; color: var(--color-texto); margin-bottom: 5px;">Estado</label>
                            <select name="estado" id="alerta-estado"
                                style="width: 100%; box-sizing: border-box; padding: 8px 10px; border-radius: 8px; border: 1px solid var(--color-borde); background: var(--fondo-principal); color: var(--color-texto); font-size: 12.5px;">
                                <option value="activo">Activo (Visible en Header)</option>
                                <option value="inactivo">Inactivo (Pausada)</option>
                            </select>
                        </div>
                    </div>

                    <!-- Botones de Acción -->
                    <div style="display: flex; gap: 10px; justify-content: flex-end; margin-top: 10px;">
                        <button type="button" data-notif-action="cerrar-alerta"
                            style="padding: 9px 20px; border-radius: 7px; border: 1px solid var(--color-borde); background: var(--fondo-principal); color: var(--color-texto); font-size: 13px; font-weight: 600; cursor: pointer;">
                            Cancelar
                        </button>
                        <button type="submit" class="btn-primario"
                            style="padding: 9px 22px; border-radius: 7px; font-size: 13px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 6px;">
                            <i data-lucide="check" style="width: 15px; height: 15px;"></i> Guardar Alerta
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL 2: CONFIRMAR ELIMINACIÓN DE ALERTA -->
    <div id="modal-eliminar-alerta" style="display:none; position:fixed; inset:0; z-index:9999; background:rgba(0,0,0,0.6); align-items:center; justify-content:center;">
        <div style="background: var(--fondo-tarjeta); border: 1px solid var(--color-borde); border-radius: 14px; padding: 32px 28px; max-width: 420px; width: 90%; box-shadow: 0 24px 60px rgba(0,0,0,0.45); text-align: center;">
            <div style="background: rgba(239,68,68,0.12); border-radius: 50%; width: 56px; height: 56px; display:flex; align-items:center; justify-content:center; margin: 0 auto 16px;">
                <i data-lucide="trash-2" style="width: 26px; height: 26px; color: #ef4444;"></i>
            </div>
            <h3 style="color: var(--color-texto); font-size: 18px; margin-bottom: 8px;">Eliminar Alerta de Descuento</h3>
            <p style="color: var(--color-texto-suave); font-size: 13.5px; margin-bottom: 6px;">¿Está seguro de que desea eliminar la alerta:</p>
            <p id="modal-titulo-alerta-eliminar" style="font-weight: 800; color: var(--color-texto); font-size: 15px; margin: 6px 0 16px;"></p>
            <p style="color: #ef4444; font-size: 12px; background: rgba(239,68,68,0.08); border: 1px solid rgba(239,68,68,0.2); border-radius: 6px; padding: 8px 12px; margin-bottom: 22px;">
                &#9888; La alerta desaparecerá de inmediato del Centro de Notificaciones de todos los usuarios.
            </p>
            <form method="post" action="notificaciones.php?tab=alertas" id="form-eliminar-alerta">
                <?php echo campoTokenCSRF(); ?>
                <input type="hidden" name="action" value="eliminar_alerta_descuento">
                <input type="hidden" name="id_alerta" id="modal-id-alerta-eliminar" value="">
                <div style="display: flex; gap: 10px; justify-content: center;">
                    <button type="button" data-notif-action="cerrar-del-alerta"
                        style="padding: 9px 20px; border-radius: 7px; border: 1px solid var(--color-borde); background: var(--fondo-principal); color: var(--color-texto); font-size: 13px; font-weight: 600; cursor: pointer;">
                        Cancelar
                    </button>
                    <button type="submit"
                        style="padding: 9px 22px; border-radius: 7px; border: none; background: #ef4444; color: #fff; font-size: 13px; font-weight: 700; cursor: pointer; display:inline-flex; align-items:center; gap:6px;">
                        <i data-lucide="trash-2" style="width: 14px; height: 14px;"></i> Sí, eliminar
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL 3: CREAR / EDITAR PLANTILLA DE MENSAJERÍA -->
    <div id="modal-plantilla" style="display:none; position:fixed; inset:0; z-index:9999; background:rgba(0,0,0,0.6); align-items:center; justify-content:center;">
        <div style="background: var(--fondo-tarjeta); border: 1px solid var(--color-borde); border-radius: 14px; padding: 28px 30px; max-width: 580px; width: 92%; box-shadow: 0 24px 60px rgba(0,0,0,0.45); max-height: 90vh; overflow-y: auto;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px; border-bottom: 1px solid var(--color-borde); padding-bottom: 12px;">
                <h3 id="modal-notif-titulo" style="color: var(--color-texto); font-size: 18px; margin: 0; display: flex; align-items: center; gap: 8px;">
                    <i data-lucide="mail" style="width: 20px; height: 20px; color: var(--accent);"></i>
                    <span>Nueva Plantilla</span>
                </h3>
                <button type="button" data-notif-action="cerrar-plantilla" style="background: none; border: none; font-size: 22px; cursor: pointer; color: var(--color-texto-suave); line-height: 1;">&times;</button>
            </div>

            <form method="post" action="notificaciones.php?tab=plantillas" id="form-plantilla">
                <?php echo campoTokenCSRF(); ?>
                <input type="hidden" name="action" id="notif-action" value="crear_plantilla">
                <input type="hidden" name="id_notificacion" id="notif-id" value="">

                <div style="display: flex; flex-direction: column; gap: 14px;">
                    <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 12px;">
                        <div>
                            <label style="display: block; font-size: 12.5px; font-weight: 700; color: var(--color-texto); margin-bottom: 5px;">Tipo / Nombre de la Alerta *</label>
                            <input type="text" name="tipo" id="notif-tipo" required placeholder="Ej. Confirmación de Compra"
                                style="width: 100%; box-sizing: border-box; padding: 9px 12px; border-radius: 8px; border: 1px solid var(--color-borde); background: var(--fondo-principal); color: var(--color-texto); font-size: 13.5px;">
                        </div>
                        <div>
                            <label style="display: block; font-size: 12.5px; font-weight: 700; color: var(--color-texto); margin-bottom: 5px;">Canal de Envío</label>
                            <select name="canal" id="notif-canal"
                                style="width: 100%; box-sizing: border-box; padding: 9px 12px; border-radius: 8px; border: 1px solid var(--color-borde); background: var(--fondo-principal); color: var(--color-texto); font-size: 13.5px;">
                                <option value="email">✉️ Correo Electrónico</option>
                                <option value="whatsapp">📱 WhatsApp</option>
                                <option value="sistema">🔔 Alerta de Sistema</option>
                            </select>
                        </div>
                    </div>

                    <div>
                        <label style="display: block; font-size: 12.5px; font-weight: 700; color: var(--color-texto); margin-bottom: 5px;">Asunto Predefinido *</label>
                        <input type="text" name="asunto" id="notif-asunto" required placeholder="Ej. ¡Tu pedido en StockMaster POS ha sido confirmado! #{pedido}"
                            style="width: 100%; box-sizing: border-box; padding: 9px 12px; border-radius: 8px; border: 1px solid var(--color-borde); background: var(--fondo-principal); color: var(--color-texto); font-size: 13.5px;">
                    </div>

                    <div>
                        <label style="display: block; font-size: 12.5px; font-weight: 700; color: var(--color-texto); margin-bottom: 5px;">Cuerpo / Contenido del Mensaje *</label>
                        <textarea name="cuerpo" id="notif-cuerpo" rows="5" required placeholder="Escriba aquí el mensaje utilizando las variables disponibles..."
                            style="width: 100%; box-sizing: border-box; padding: 9px 12px; border-radius: 8px; border: 1px solid var(--color-borde); background: var(--fondo-principal); color: var(--color-texto); font-size: 13px; font-family: inherit; resize: vertical;"></textarea>
                    </div>

                    <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 12px;">
                        <div>
                            <label style="display: block; font-size: 12.5px; font-weight: 700; color: var(--color-texto); margin-bottom: 5px;">Variables Dinámicas Permitidas</label>
                            <input type="text" name="variables_disponibles" id="notif-variables" placeholder="{cliente}, {pedido}, {total}, {enlace}"
                                style="width: 100%; box-sizing: border-box; padding: 9px 12px; border-radius: 8px; border: 1px solid var(--color-borde); background: var(--fondo-principal); color: var(--color-texto); font-size: 12.5px;">
                            <span style="font-size: 11px; color: var(--color-texto-suave);">Estas etiquetas serán sustituidas automáticamente en tiempo de ejecución.</span>
                        </div>
                        <div>
                            <label style="display: block; font-size: 12.5px; font-weight: 700; color: var(--color-texto); margin-bottom: 5px;">Estado de Plantilla</label>
                            <select name="estado" id="notif-estado"
                                style="width: 100%; box-sizing: border-box; padding: 9px 12px; border-radius: 8px; border: 1px solid var(--color-borde); background: var(--fondo-principal); color: var(--color-texto); font-size: 13.5px;">
                                <option value="activo">Activo (Habilitada)</option>
                                <option value="inactivo">Inactivo (Pausada)</option>
                            </select>
                        </div>
                    </div>

                    <div style="display: flex; gap: 10px; justify-content: flex-end; margin-top: 10px;">
                        <button type="button" data-notif-action="cerrar-plantilla"
                            style="padding: 9px 20px; border-radius: 7px; border: 1px solid var(--color-borde); background: var(--fondo-principal); color: var(--color-texto); font-size: 13px; font-weight: 600; cursor: pointer;">
                            Cancelar
                        </button>
                        <button type="submit" class="btn-primario"
                            style="padding: 9px 22px; border-radius: 7px; font-size: 13px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 6px;">
                            <i data-lucide="check" style="width: 15px; height: 15px;"></i> Guardar Plantilla
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL 4: CONFIRMAR ELIMINACIÓN DE PLANTILLA -->
    <div id="modal-eliminar-notif" style="display:none; position:fixed; inset:0; z-index:9999; background:rgba(0,0,0,0.6); align-items:center; justify-content:center;">
        <div style="background: var(--fondo-tarjeta); border: 1px solid var(--color-borde); border-radius: 14px; padding: 32px 28px; max-width: 430px; width: 90%; box-shadow: 0 24px 60px rgba(0,0,0,0.45); text-align: center;">
            <div style="background: rgba(239,68,68,0.12); border-radius: 50%; width: 60px; height: 60px; display:flex; align-items:center; justify-content:center; margin: 0 auto 16px;">
                <i data-lucide="trash-2" style="width: 28px; height: 28px; color: #ef4444;"></i>
            </div>
            <h3 style="color: var(--color-texto); font-size: 18px; margin-bottom: 8px;">Eliminar Plantilla</h3>
            <p style="color: var(--color-texto-suave); font-size: 14px; margin-bottom: 6px;">Estás a punto de eliminar permanentemente la plantilla:</p>
            <p id="modal-tipo-notif" style="font-weight: 800; color: var(--color-texto); font-size: 15px; margin: 6px 0 16px;"></p>
            <p style="color: #ef4444; font-size: 12px; background: rgba(239,68,68,0.08); border: 1px solid rgba(239,68,68,0.2); border-radius: 6px; padding: 8px 12px; margin-bottom: 22px;">
                &#9888; Esta acción es permanente. Los servicios automáticos no podrán despachar este tipo de aviso si es eliminado.
            </p>
            <form method="post" action="notificaciones.php?tab=plantillas" id="form-eliminar-notif">
                <?php echo campoTokenCSRF(); ?>
                <input type="hidden" name="action" value="eliminar_plantilla">
                <input type="hidden" name="id_notificacion" id="modal-id-notif" value="">
                <div style="display: flex; gap: 10px; justify-content: center;">
                    <button type="button" data-notif-action="cerrar-del-plantilla"
                        style="padding: 9px 22px; border-radius: 7px; border: 1px solid var(--color-borde); background: var(--fondo-principal); color: var(--color-texto); font-size: 13px; font-weight: 600; cursor: pointer;">
                        Cancelar
                    </button>
                    <button type="submit"
                        style="padding: 9px 22px; border-radius: 7px; border: none; background: #ef4444; color: #fff; font-size: 13px; font-weight: 700; cursor: pointer; display:inline-flex; align-items:center; gap:6px;">
                        <i data-lucide="trash-2" style="width: 14px; height: 14px;"></i> Sí, eliminar
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Pie de página -->
    <footer class="pie-pagina" style="display: flex; justify-content: space-between; padding: 16px 30px;">
        <p>&copy; 2026 StockMaster POS.</p>
    </footer>

    <script <?php echo function_exists('atributoNonceCSP') ? atributoNonceCSP() : ''; ?>>
        // Inicializar íconos Lucide
        if (typeof lucide !== 'undefined') lucide.createIcons();

        // Control de Pestañas (Tabs)
        function cambiarPestana(tab) {
            const btnAlertas = document.getElementById('tab-btn-alertas');
            const btnStock = document.getElementById('tab-btn-stock');
            const btnPlantillas = document.getElementById('tab-btn-plantillas');
            
            const panelAlertas = document.getElementById('panel-alertas');
            const panelStock = document.getElementById('panel-stock');
            const panelPlantillas = document.getElementById('panel-plantillas');

            // Resetear estados
            [btnAlertas, btnStock, btnPlantillas].forEach(b => b.classList.remove('active'));
            [panelAlertas, panelStock, panelPlantillas].forEach(p => p.style.display = 'none');

            if (tab === 'stock') {
                btnStock.classList.add('active');
                panelStock.style.display = 'block';
            } else if (tab === 'plantillas') {
                btnPlantillas.classList.add('active');
                panelPlantillas.style.display = 'block';
            } else {
                btnAlertas.classList.add('active');
                panelAlertas.style.display = 'block';
            }

            // Actualizar URL sin recargar
            const url = new URL(window.location);
            url.searchParams.set('tab', tab);
            window.history.replaceState({}, '', url);

            if (typeof lucide !== 'undefined') lucide.createIcons();
        }

        document.addEventListener('click', (e) => {
            const tabBtn = e.target.closest('[data-notif-tab]');
            if (tabBtn) { cambiarPestana(tabBtn.dataset.notifTab || 'alertas'); return; }
            const actBtn = e.target.closest('[data-notif-action]');
            if (actBtn) {
                const a = actBtn.dataset.notifAction;
                if (a === 'crear-alerta') abrirModalCrearAlerta();
                else if (a === 'crear-plantilla') abrirModalCrearPlantilla();
                else if (a === 'cerrar-alerta') cerrarModalAlerta();
                else if (a === 'cerrar-del-alerta') cerrarModalEliminarAlerta();
                else if (a === 'cerrar-plantilla') cerrarModalPlantilla();
                else if (a === 'cerrar-del-plantilla') cerrarModalEliminarPlantilla();
                return;
            }
            const edAl = e.target.closest('[data-alerta-editar]');
            if (edAl) { try { abrirModalEditarAlerta(JSON.parse(edAl.dataset.alertaEditar || '{}')); } catch (err) {} return; }
            const delAl = e.target.closest('[data-alerta-del-id]');
            if (delAl) { confirmarEliminarAlerta(parseInt(delAl.dataset.alertaDelId || '0', 10), delAl.dataset.alertaDelTitulo || ''); return; }
            const edPl = e.target.closest('[data-plantilla-editar]');
            if (edPl) { try { abrirModalEditarPlantilla(JSON.parse(edPl.dataset.plantillaEditar || '{}')); } catch (err) {} return; }
            const delPl = e.target.closest('[data-plantilla-del-id]');
            if (delPl) { confirmarEliminarPlantilla(parseInt(delPl.dataset.plantillaDelId || '0', 10), delPl.dataset.plantillaDelTipo || ''); }
        });
        document.getElementById('alerta-tipo')?.addEventListener('change', adaptarFormularioPorTipo);
        function adaptarFormularioPorTipo() {
            const tipo = document.getElementById('alerta-tipo').value;
            const checkSoloCuenta = document.getElementById('alerta-solo-cuenta');
            const checkSoloNuevos = document.getElementById('alerta-solo-nuevos');
            const inputTitulo = document.getElementById('alerta-titulo');
            const inputMensaje = document.getElementById('alerta-mensaje');
            const inputCodigo = document.getElementById('alerta-codigo-cupon');

            if (tipo === 'nuevo_cliente') {
                checkSoloNuevos.checked = true;
                if (!inputTitulo.value) inputTitulo.value = 'Descuento para Nuevos Clientes';
                if (!inputMensaje.value) inputMensaje.value = '¡Bienvenido a StockMaster POS! Obtén un 10% de descuento en tu primera compra.';
                if (!inputCodigo.value) inputCodigo.value = 'BIENVENIDO10';
            } else if (tipo === 'cupon_cuenta') {
                checkSoloCuenta.checked = true;
                if (!inputTitulo.value) inputTitulo.value = 'Cupón Exclusivo de Descuento';
                if (!inputMensaje.value) inputMensaje.value = 'Aprovecha este cupón especial en tu cuenta (solo aplica 1 vez por cliente).';
                if (!inputCodigo.value) inputCodigo.value = 'STOCKMASTER2026';
            } else {
                // Promoción general
                if (!inputTitulo.value) inputTitulo.value = 'Promoción Activa';
                if (!inputMensaje.value) inputMensaje.value = 'Descuento especial por tiempo limitado en artículos seleccionados.';
            }
        }

        // Modal Alertas de Descuento
        function abrirModalCrearAlerta() {
            document.getElementById('alerta-action').value = 'crear_alerta_descuento';
            document.getElementById('alerta-id').value = '';
            document.getElementById('alerta-tipo').value = 'promocion_general';
            document.getElementById('alerta-titulo').value = '';
            document.getElementById('alerta-mensaje').value = '';
            document.getElementById('alerta-codigo-cupon').value = '';
            document.getElementById('alerta-tipo-beneficio').value = 'porcentaje';
            document.getElementById('alerta-valor-beneficio').value = '';
            document.getElementById('alerta-solo-cuenta').checked = false;
            document.getElementById('alerta-solo-nuevos').checked = false;
            
            // Fecha inicio actual en formato ISO datetime-local
            const now = new Date();
            now.setMinutes(now.getMinutes() - now.getTimezoneOffset());
            document.getElementById('alerta-fecha-inicio').value = now.toISOString().slice(0, 16);
            document.getElementById('alerta-fecha-fin').value = '';
            document.getElementById('alerta-estado').value = 'activo';

            document.getElementById('modal-alerta-titulo-txt').querySelector('span').textContent = 'Nueva Alerta de Descuento';
            document.getElementById('modal-alerta-descuento').style.display = 'flex';
            if (typeof lucide !== 'undefined') lucide.createIcons();
        }

        function abrirModalEditarAlerta(al) {
            document.getElementById('alerta-action').value = 'editar_alerta_descuento';
            document.getElementById('alerta-id').value = al.id_alerta || '';
            document.getElementById('alerta-tipo').value = al.tipo || 'promocion_general';
            document.getElementById('alerta-titulo').value = al.titulo || '';
            document.getElementById('alerta-mensaje').value = al.mensaje || '';
            document.getElementById('alerta-codigo-cupon').value = al.codigo_cupon || '';
            
            if (al.descuento_monto && parseFloat(al.descuento_monto) > 0) {
                document.getElementById('alerta-tipo-beneficio').value = 'monto';
                document.getElementById('alerta-valor-beneficio').value = parseFloat(al.descuento_monto);
            } else {
                document.getElementById('alerta-tipo-beneficio').value = 'porcentaje';
                document.getElementById('alerta-valor-beneficio').value = al.descuento_porcentaje ? parseFloat(al.descuento_porcentaje) : '';
            }

            document.getElementById('alerta-solo-cuenta').checked = (parseInt(al.solo_por_cuenta) === 1);
            document.getElementById('alerta-solo-nuevos').checked = (parseInt(al.solo_nuevos_clientes) === 1);
            
            if (al.fecha_inicio) {
                document.getElementById('alerta-fecha-inicio').value = al.fecha_inicio.replace(' ', 'T').slice(0, 16);
            }
            if (al.fecha_fin) {
                document.getElementById('alerta-fecha-fin').value = al.fecha_fin.replace(' ', 'T').slice(0, 16);
            } else {
                document.getElementById('alerta-fecha-fin').value = '';
            }

            document.getElementById('alerta-estado').value = (al.estado && al.estado.toLowerCase() === 'inactivo') ? 'inactivo' : 'activo';
            document.getElementById('modal-alerta-titulo-txt').querySelector('span').textContent = 'Editar Alerta: ' + (al.titulo || '');
            document.getElementById('modal-alerta-descuento').style.display = 'flex';
            if (typeof lucide !== 'undefined') lucide.createIcons();
        }

        function cerrarModalAlerta() {
            document.getElementById('modal-alerta-descuento').style.display = 'none';
        }

        function confirmarEliminarAlerta(id, titulo) {
            document.getElementById('modal-id-alerta-eliminar').value = id;
            document.getElementById('modal-titulo-alerta-eliminar').textContent = titulo;
            document.getElementById('modal-eliminar-alerta').style.display = 'flex';
            if (typeof lucide !== 'undefined') lucide.createIcons();
        }

        function cerrarModalEliminarAlerta() {
            document.getElementById('modal-eliminar-alerta').style.display = 'none';
        }

        // Modal Plantillas de Mensajería
        function abrirModalCrearPlantilla() {
            document.getElementById('notif-action').value = 'crear_plantilla';
            document.getElementById('notif-id').value = '';
            document.getElementById('notif-tipo').value = '';
            document.getElementById('notif-canal').value = 'email';
            document.getElementById('notif-asunto').value = '';
            document.getElementById('notif-cuerpo').value = '';
            document.getElementById('notif-variables').value = '{cliente}, {pedido}, {total}, {enlace}';
            document.getElementById('notif-estado').value = 'activo';
            document.getElementById('modal-notif-titulo').querySelector('span').textContent = 'Nueva Plantilla';
            document.getElementById('modal-plantilla').style.display = 'flex';
            if (typeof lucide !== 'undefined') lucide.createIcons();
        }

        function abrirModalEditarPlantilla(n) {
            document.getElementById('notif-action').value = 'editar_plantilla';
            document.getElementById('notif-id').value = n.id_notificacion || '';
            document.getElementById('notif-tipo').value = n.tipo || '';
            document.getElementById('notif-canal').value = n.canal || 'email';
            document.getElementById('notif-asunto').value = n.asunto || '';
            document.getElementById('notif-cuerpo').value = n.cuerpo || '';
            document.getElementById('notif-variables').value = n.variables_disponibles || '';
            document.getElementById('notif-estado').value = (n.estado && n.estado.toLowerCase() === 'inactivo') ? 'inactivo' : 'activo';
            document.getElementById('modal-notif-titulo').querySelector('span').textContent = 'Editar Plantilla: ' + (n.tipo || '');
            document.getElementById('modal-plantilla').style.display = 'flex';
            if (typeof lucide !== 'undefined') lucide.createIcons();
        }

        function cerrarModalPlantilla() {
            document.getElementById('modal-plantilla').style.display = 'none';
        }

        function confirmarEliminarPlantilla(id, tipo) {
            document.getElementById('modal-id-notif').value = id;
            document.getElementById('modal-tipo-notif').textContent = tipo;
            document.getElementById('modal-eliminar-notif').style.display = 'flex';
            if (typeof lucide !== 'undefined') lucide.createIcons();
        }

        function cerrarModalEliminarPlantilla() {
            document.getElementById('modal-eliminar-notif').style.display = 'none';
        }

        // Cierre con Escape
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                cerrarModalAlerta();
                cerrarModalEliminarAlerta();
                cerrarModalPlantilla();
                cerrarModalEliminarPlantilla();
            }
        });

        // Cierre por clic fuera del modal
        ['modal-alerta-descuento', 'modal-eliminar-alerta', 'modal-plantilla', 'modal-eliminar-notif'].forEach(function(modalId) {
            const modalEl = document.getElementById(modalId);
            if (modalEl) {
                modalEl.addEventListener('click', function(e) {
                    if (e.target === this) {
                        this.style.display = 'none';
                    }
                });
            }
        });
    </script>
</body>
</html>
