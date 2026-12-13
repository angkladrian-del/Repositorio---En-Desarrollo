<?php
// Inventario/directorio.php - Directorio Confidencial de Clientes y Encargos con Enlace WhatsApp.
// ACCESO EXCLUSIVO: Solo Administradores y Super Administradores (rol: admin, root, superadmin).
// Propósito: Gestión y contacto directo vía WhatsApp para clientes que realizan encargos especiales.

// Paso 1: Iniciar sesión segura de PHP
require_once __DIR__ . '/../auth/seguridad.php';
iniciarSesionSegura();
aplicarCabecerasAntiCacheDinamico();

// Paso 2: Validación estricta de privilegios de Administrador o Super Administrador
$rolActual = strtolower($_SESSION['usuario']['rol'] ?? $_SESSION['rol'] ?? '');
$idUsuarioSesion = intval($_SESSION['usuario']['id'] ?? $_SESSION['usuario']['id_usuario'] ?? 0);
$esAdminOroot = in_array($rolActual, ['admin', 'administrador', 'root', 'superadmin', 'super_admin']) || ($idUsuarioSesion === 1);


if (!$esAdminOroot) {
    // Denegar acceso y redirigir al inicio si no posee privilegios administrativos
    header('Location: ../index.php');
    exit;
}

$nombreAdminSesion = $_SESSION['usuario']['nombre'] ?? 'Administrador';
$idAdminSesion     = intval($_SESSION['usuario']['id'] ?? 0);

// Paso 3: Conectar a la base de datos MySQL
$dbConectado = false;
$mensajeDb   = "";
if (file_exists(__DIR__ . '/../auth/conexion.php')) {
    include __DIR__ . '/../auth/conexion.php';
    if (isset($conexion) && !$conexion->connect_error) {
        $dbConectado = true;
        exigirAccesoAdmin($conexion, false, '../index.php', true);
        $mensajeDb = "Conectado a MySQL (" . $nombre_bd . ")";
    } else {
        $mensajeDb = "Error de conexión a BD";
    }
}

// Paso 4: Asegurar la existencia de la tabla directorio_encargos
if ($dbConectado) {
    $conexion->query("CREATE TABLE IF NOT EXISTS `directorio_encargos` (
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
}

// Paso 5: Procesar Acciones CRUD (POST)
$mensajeAlerta = '';
$tipoAlerta    = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['action']) && $dbConectado) {
    if (file_exists(__DIR__ . '/../logs/logger.php')) {
        require_once __DIR__ . '/../logs/logger.php';
    }

    // Validación estricta Anti-CSRF
    if (!validarTokenCSRF($_POST['csrf_token'] ?? '')) {
        $mensajeAlerta = 'Acción bloqueada: Token de seguridad CSRF inválido o expirado. Por favor, recarga la página.';
        $tipoAlerta    = 'error';
        if (class_exists('StockMasterLogger')) {
            StockMasterLogger::admin('Seguridad Directorio', 'Intento de solicitud POST bloqueada por fallo en token CSRF', [
                'ip'     => $_SERVER['REMOTE_ADDR'] ?? 'desconocida',
                'action' => $_POST['action'] ?? '',
                'admin'  => $nombreAdminSesion
            ]);
        }
    } else {
        $action = $_POST['action'];

        // 1. Crear nuevo encargo de cliente
        if ($action === 'crear_encargo') {
            $nombreCli   = mb_substr(trim($_POST['nombre_cliente'] ?? ''), 0, 150, 'UTF-8');
            $telefonoCli = mb_substr(preg_replace('/[^0-9+\s\-()]/', '', trim($_POST['telefono'] ?? '')), 0, 30, 'UTF-8');
            $correoRaw   = trim($_POST['correo'] ?? '');
            $correoCli   = filter_var($correoRaw, FILTER_VALIDATE_EMAIL) ? mb_substr($correoRaw, 0, 150, 'UTF-8') : null;
            $descripcion = mb_substr(trim($_POST['descripcion_encargo'] ?? ''), 0, 2500, 'UTF-8');
            $anticipoRaw = str_replace(',', '.', trim($_POST['anticipo'] ?? '0'));
            $anticipoVal = preg_replace('/[^0-9.]/', '', $anticipoRaw);
            $anticipo    = is_numeric($anticipoVal) ? floatval($anticipoVal) : 0.0;

            $totalRaw    = str_replace(',', '.', trim($_POST['total'] ?? '0'));
            $totalVal    = preg_replace('/[^0-9.]/', '', $totalRaw);
            $total       = is_numeric($totalVal) ? floatval($totalVal) : 0.0;
            $fechaEntrega= !empty($_POST['fecha_entrega']) ? $_POST['fecha_entrega'] : null;
            $notas       = mb_substr(trim($_POST['notas'] ?? ''), 0, 1000, 'UTF-8');
            $estado      = in_array($_POST['estado'] ?? '', ['pendiente','en_proceso','listo','entregado','cancelado']) ? $_POST['estado'] : 'pendiente';

            if (empty($nombreCli) || empty($telefonoCli) || empty($descripcion)) {
                $mensajeAlerta = 'El nombre del cliente, teléfono y la descripción del encargo son obligatorios.';
                $tipoAlerta    = 'error';
            } else {
                $stmt = $conexion->prepare("INSERT INTO directorio_encargos (nombre_cliente, telefono, correo, descripcion_encargo, anticipo, total, estado, fecha_entrega, notas, creado_por) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("ssssddssss", $nombreCli, $telefonoCli, $correoCli, $descripcion, $anticipo, $total, $estado, $fechaEntrega, $notas, $nombreAdminSesion);
                if ($stmt->execute()) {
                    $idNuevo = $conexion->insert_id;
                    if (class_exists('StockMasterLogger')) {
                        StockMasterLogger::user('Directorio de Encargos', 'Nuevo encargo registrado', [
                            'id_encargo' => $idNuevo,
                            'cliente'    => $nombreCli,
                            'telefono'   => $telefonoCli,
                            'admin'      => $nombreAdminSesion
                        ]);
                    }
                    $mensajeAlerta = 'Encargo para <strong>' . htmlspecialchars($nombreCli) . '</strong> registrado exitosamente.';
                    $tipoAlerta    = 'exito';
                } else {
                    if (class_exists('StockMasterLogger')) {
                        StockMasterLogger::admin('Directorio', 'Error SQL al registrar encargo', ['error' => $conexion->error]);
                    }
                    $mensajeAlerta = 'Ocurrió un error al registrar el encargo. Por favor intente más tarde.';
                    $tipoAlerta    = 'error';
                }
                $stmt->close();
            }
        }

        // 2. Editar encargo existente
        elseif ($action === 'editar_encargo') {
            $idEncargo   = intval($_POST['id_encargo'] ?? 0);
            $nombreCli   = mb_substr(trim($_POST['nombre_cliente'] ?? ''), 0, 150, 'UTF-8');
            $telefonoCli = mb_substr(preg_replace('/[^0-9+\s\-()]/', '', trim($_POST['telefono'] ?? '')), 0, 30, 'UTF-8');
            $correoRaw   = trim($_POST['correo'] ?? '');
            $correoCli   = filter_var($correoRaw, FILTER_VALIDATE_EMAIL) ? mb_substr($correoRaw, 0, 150, 'UTF-8') : null;
            $descripcion = mb_substr(trim($_POST['descripcion_encargo'] ?? ''), 0, 2500, 'UTF-8');
            $anticipoRaw = str_replace(',', '.', trim($_POST['anticipo'] ?? '0'));
            $anticipoVal = preg_replace('/[^0-9.]/', '', $anticipoRaw);
            $anticipo    = is_numeric($anticipoVal) ? floatval($anticipoVal) : 0.0;

            $totalRaw    = str_replace(',', '.', trim($_POST['total'] ?? '0'));
            $totalVal    = preg_replace('/[^0-9.]/', '', $totalRaw);
            $total       = is_numeric($totalVal) ? floatval($totalVal) : 0.0;
            $fechaEntrega= !empty($_POST['fecha_entrega']) ? $_POST['fecha_entrega'] : null;
            $notas       = mb_substr(trim($_POST['notas'] ?? ''), 0, 1000, 'UTF-8');
            $estado      = in_array($_POST['estado'] ?? '', ['pendiente','en_proceso','listo','entregado','cancelado']) ? $_POST['estado'] : 'pendiente';

            if ($idEncargo <= 0 || empty($nombreCli) || empty($telefonoCli) || empty($descripcion)) {
                $mensajeAlerta = 'Datos incompletos para actualizar el encargo.';
                $tipoAlerta    = 'error';
            } else {
                $stmt = $conexion->prepare("UPDATE directorio_encargos SET nombre_cliente = ?, telefono = ?, correo = ?, descripcion_encargo = ?, anticipo = ?, total = ?, estado = ?, fecha_entrega = ?, notas = ? WHERE id_encargo = ?");
                $stmt->bind_param("ssssddsssi", $nombreCli, $telefonoCli, $correoCli, $descripcion, $anticipo, $total, $estado, $fechaEntrega, $notas, $idEncargo);
                if ($stmt->execute()) {
                    $mensajeAlerta = 'Encargo de <strong>' . htmlspecialchars($nombreCli) . '</strong> actualizado correctamente.';
                    $tipoAlerta    = 'exito';
                } else {
                    if (class_exists('StockMasterLogger')) {
                        StockMasterLogger::admin('Directorio', 'Error SQL al actualizar encargo', ['error' => $conexion->error]);
                    }
                    $mensajeAlerta = 'Ocurrió un error al actualizar el encargo. Por favor intente más tarde.';
                    $tipoAlerta    = 'error';
                }
                $stmt->close();
            }
        }

        // 3. Cambiar estado rápido (ej. marcar como listo o entregado)
        elseif ($action === 'cambiar_estado') {
            $idEncargo   = intval($_POST['id_encargo'] ?? 0);
            $nuevoEstado = $_POST['nuevo_estado'] ?? '';
            $permitidos  = ['pendiente','en_proceso','listo','entregado','cancelado'];

            if ($idEncargo > 0 && in_array($nuevoEstado, $permitidos)) {
                $stmt = $conexion->prepare("UPDATE directorio_encargos SET estado = ? WHERE id_encargo = ?");
                $stmt->bind_param("si", $nuevoEstado, $idEncargo);
                if ($stmt->execute()) {
                    $mensajeAlerta = 'Estado del encargo #' . $idEncargo . ' actualizado a "<strong>' . ucfirst(str_replace('_', ' ', $nuevoEstado)) . '</strong>".';
                    $tipoAlerta    = 'exito';
                } else {
                    $mensajeAlerta = 'Error al cambiar estado.';
                    $tipoAlerta    = 'error';
                }
                $stmt->close();
            }
        }

        // 4. Eliminar encargo
        elseif ($action === 'eliminar_encargo') {
            $idEncargo = intval($_POST['id_encargo'] ?? 0);
            if ($idEncargo > 0) {
                $stmt = $conexion->prepare("DELETE FROM directorio_encargos WHERE id_encargo = ?");
                $stmt->bind_param("i", $idEncargo);
                if ($stmt->execute()) {
                    $mensajeAlerta = 'Encargo #' . $idEncargo . ' eliminado del directorio.';
                    $tipoAlerta    = 'exito';
                } else {
                    if (class_exists('StockMasterLogger')) {
                        StockMasterLogger::admin('Directorio', 'Error SQL al eliminar encargo', ['error' => $conexion->error]);
                    }
                    $mensajeAlerta = 'Error al eliminar el encargo.';
                    $tipoAlerta    = 'error';
                }
                $stmt->close();
            }
        }

        // 5. Actualizar teléfono en la tabla general de usuarios
        elseif ($action === 'guardar_telefono_usuario') {
            $idUsuario = intval($_POST['id_usuario'] ?? 0);
            $nuevoTel  = mb_substr(preg_replace('/[^0-9+\s\-()]/', '', trim($_POST['telefono'] ?? '')), 0, 30, 'UTF-8');
            if ($idUsuario > 0 && !empty($nuevoTel)) {
                $stmt = $conexion->prepare("UPDATE usuarios SET telefono = ? WHERE id_usuario = ?");
                $stmt->bind_param("si", $nuevoTel, $idUsuario);
                if ($stmt->execute()) {
                    $mensajeAlerta = 'Teléfono actualizado correctamente en la cuenta de usuario.';
                    $tipoAlerta    = 'exito';
                } else {
                    $mensajeAlerta = 'Error al actualizar teléfono.';
                    $tipoAlerta    = 'error';
                }
                $stmt->close();
            }
        }
    }
}

// Paso 6: Consultar datos del directorio
$listaEncargos = [];
$clientesWeb    = [];
$conteoPendientes = 0;
$conteoListos     = 0;
$conteoEntregados = 0;
$conteoEnProceso  = 0;

if ($dbConectado) {
    // Encargos directos
    $sqlEnc = "SELECT * FROM directorio_encargos ORDER BY 
               CASE estado 
                 WHEN 'listo' THEN 1 
                 WHEN 'en_proceso' THEN 2 
                 WHEN 'pendiente' THEN 3 
                 WHEN 'entregado' THEN 4 
                 ELSE 5 
               END ASC, id_encargo DESC";
    $resEnc = @$conexion->query($sqlEnc);
    if ($resEnc && $resEnc->num_rows > 0) {
        while ($row = $resEnc->fetch_assoc()) {
            $listaEncargos[] = $row;
            if ($row['estado'] === 'pendiente')  $conteoPendientes++;
            if ($row['estado'] === 'en_proceso') $conteoEnProceso++;
            if ($row['estado'] === 'listo')      $conteoListos++;
            if ($row['estado'] === 'entregado')  $conteoEntregados++;
        }
    }

    // Clientes registrados en la web (usuarios standar)
    $sqlWeb = "SELECT id_usuario, nombre, apellido, correo, telefono, rol FROM usuarios WHERE LOWER(rol) NOT IN ('admin', 'root', 'superadmin') ORDER BY id_usuario ASC";
    $resWeb = @$conexion->query($sqlWeb);
    if ($resWeb && $resWeb->num_rows > 0) {
        while ($rW = $resWeb->fetch_assoc()) {
            $clientesWeb[] = $rW;
        }
    }
}

// Función auxiliar para formatear teléfono visualmente
function formatearTelefonoVisual($tel) {
    $limpio = preg_replace('/[^0-9]/', '', $tel);
    if (strlen($limpio) === 10) {
        return substr($limpio, 0, 3) . ' ' . substr($limpio, 3, 3) . ' ' . substr($limpio, 6);
    }
    return $tel;
}
?>
<!DOCTYPE html>
<html lang="es-mx">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Directorio de Clientes & Encargos WhatsApp - StockMaster POS</title>

    <!-- Hojas de estilo del sistema -->
    <?php $archivosCss = ['styles', 'app-enterprise', 'directorio']; include __DIR__ . '/../componentes/cargador_css.php'; ?>

    <!-- Íconos vectoriales Lucide -->
    <script src="../js/vendor/lucide.min.js?v=0.469.0" integrity="sha384-hJnF5AwidE18GSWTAGHv3ByzzvfNZ1Tcx5y1UUV3WkauuMCEzBJBMSwSt/PUPXnM"></script>

    <!-- Script de cabecera modular -->
    <script src="../js/app-header.js?v=<?php echo defined('STOCKMASTER_APP_VERSION') ? STOCKMASTER_APP_VERSION : '3.0.0'; ?>"></script>

</head>

<body>

    <!-- Cabecera Modular Global -->
    <?php include __DIR__ . '/../componentes/cabecera.php'; ?>

    <div class="layout-inferior">
        <!-- Barra lateral modular -->
        <?php include __DIR__ . '/../componentes/sidebar.php'; ?>

        <!-- Área de Trabajo Principal -->
        <main class="area-trabajo">
            <!-- Cintillo superior informativo -->
            <div class="cintillo">
                <p>Módulo de Atención & Contacto Directo: Directorio de Clientes con Encargos Especiales y Mensajería WhatsApp.</p>
            </div>

            <div class="contenido">

                <!-- Aviso de Confidencialidad y Reglas de Privacidad -->
                <div class="banner-confidencial">
                    <div style="background: rgba(245, 166, 35, 0.2); border-radius: 50%; padding: 8px; flex-shrink: 0; display: flex; align-items: center; justify-content: center;">
                        <i data-lucide="shield-alert" style="width: 24px; height: 24px; color: #d97706;"></i>
                    </div>
                    <div>
                        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 4px;">
                            <span style="font-weight: 800; font-size: 14.5px; color: var(--color-texto);">🔒 Directorio Confidencial (Acceso Exclusivo para Administradores)</span>
                            
                        </div>
                        <p style="margin: 0; font-size: 13px; color: var(--color-texto-suave); line-height: 1.45;">
                            Esta sección contiene información de contacto directo y números telefónicos únicamente para <strong>coordinar la entrega, estado y seguimiento de pedidos y encargos</strong> solicitados a StockMaster POS. 
                            Por normativas de privacidad y protección de datos personales, este padrón está restringido a personal con perfil <em>Administrador</em> y <em>Super Administrador</em>. Prohibido compartir o extraer datos para fines ajenos a la tienda.
                        </p>
                    </div>
                </div>

                <!-- Encabezado con Botones de Acción -->
                <div class="dashboard-header" style="display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap; margin-bottom: 22px;">
                    <div>
                        <h2 style="display: flex; align-items: center; gap: 10px; font-size: 22px; font-weight: 800; margin: 0 0 6px;">
                            Directorio de Clientes & Encargos 📲
                        </h2>
                        <p style="margin: 0; color: var(--color-texto-suave); font-size: 13.5px;">
                            Haz clic en cualquier cliente para consultar su número telefónico y enviarle un mensaje directo por WhatsApp con plantillas predefinidas.
                        </p>
                    </div>
                    <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
                        <button type="button" class="btn-primario" data-dir-action="nuevo-encargo" style="display: inline-flex; align-items: center; gap: 8px; padding: 10px 18px; font-size: 13.5px; font-weight: 700;">
                            <i data-lucide="plus-circle" style="width: 16px; height: 16px;"></i> + Nuevo Encargo de Cliente
                        </button>
                        <a href="customer_accounts.php" class="btn-primario" style="background: var(--fondo-tarjeta); color: var(--color-texto); border: 1px solid var(--color-borde); display: inline-flex; align-items: center; gap: 6px; padding: 9px 14px; font-size: 13px; font-weight: 600; text-decoration: none;">
                            <i data-lucide="users" style="width: 15px; height: 15px;"></i> Cuentas Web
                        </a>
                    </div>
                </div>

                <!-- Notificación de Acción (Alerta de éxito o error) -->
                <?php if (!empty($mensajeAlerta)): ?>
                <div style="display: flex; align-items: center; gap: 10px; padding: 12px 18px; border-radius: 8px; margin-bottom: 20px; font-size: 14px;
                     background-color: <?php echo $tipoAlerta === 'exito' ? 'rgba(16,185,129,0.12)' : 'rgba(239,68,68,0.12)'; ?>;
                     border: 1px solid <?php echo $tipoAlerta === 'exito' ? 'rgba(16,185,129,0.35)' : 'rgba(239,68,68,0.35)'; ?>;
                     color: <?php echo $tipoAlerta === 'exito' ? '#065f46' : '#991b1b'; ?>;">
                    <i data-lucide="<?php echo $tipoAlerta === 'exito' ? 'check-circle-2' : 'alert-circle'; ?>" style="width: 20px; height: 20px; flex-shrink: 0;"></i>
                    <span><?php echo $mensajeAlerta; ?></span>
                </div>
                <?php endif; ?>

                <!-- Grilla de Tarjetas KPI -->
                <div class="directorio-kpi-grid">
                    <div class="directorio-kpi-card">
                        <div>
                            <div class="kpi-num"><?php echo count($listaEncargos); ?></div>
                            <div class="kpi-lbl">Total Encargos</div>
                        </div>
                        <div class="kpi-icon-wrap" style="background: rgba(17, 63, 111, 0.12); color: var(--accent);">
                            <i data-lucide="clipboard-list" style="width: 24px; height: 24px;"></i>
                        </div>
                    </div>

                    <div class="directorio-kpi-card">
                        <div>
                            <div class="kpi-num" style="color: #10b981;"><?php echo $conteoListos; ?></div>
                            <div class="kpi-lbl">Listos p/ Recoger</div>
                        </div>
                        <div class="kpi-icon-wrap" style="background: rgba(16, 185, 129, 0.14); color: #10b981;">
                            <i data-lucide="check-check" style="width: 24px; height: 24px;"></i>
                        </div>
                    </div>

                    <div class="directorio-kpi-card">
                        <div>
                            <div class="kpi-num" style="color: #2563eb;"><?php echo $conteoEnProceso; ?></div>
                            <div class="kpi-lbl">En Preparación</div>
                        </div>
                        <div class="kpi-icon-wrap" style="background: rgba(37, 99, 235, 0.12); color: #2563eb;">
                            <i data-lucide="timer" style="width: 24px; height: 24px;"></i>
                        </div>
                    </div>

                    <div class="directorio-kpi-card">
                        <div>
                            <div class="kpi-num" style="color: #d97706;"><?php echo $conteoPendientes; ?></div>
                            <div class="kpi-lbl">Pendientes</div>
                        </div>
                        <div class="kpi-icon-wrap" style="background: rgba(245, 166, 35, 0.14); color: #d97706;">
                            <i data-lucide="clock" style="width: 24px; height: 24px;"></i>
                        </div>
                    </div>

                    <div class="directorio-kpi-card">
                        <div>
                            <div class="kpi-num" style="color: #25D366;"><?php echo count($clientesWeb); ?></div>
                            <div class="kpi-lbl">Clientes Web</div>
                        </div>
                        <div class="kpi-icon-wrap" style="background: rgba(37, 211, 102, 0.14); color: #25D366;">
                            <i data-lucide="users" style="width: 24px; height: 24px;"></i>
                        </div>
                    </div>
                </div>

                <!-- Barra de Búsqueda y Filtros de Estado -->
                <div class="directorio-toolbar">
                    <!-- Pestañas de Filtrado -->
                    <div class="filtro-tabs">
                        <button type="button" class="btn-tab activo" data-dir-estado="todos">Todos (<?php echo count($listaEncargos); ?>)</button>
                        <button type="button" class="btn-tab" data-dir-estado="listo">🟢 Listos (<?php echo $conteoListos; ?>)</button>
                        <button type="button" class="btn-tab" data-dir-estado="en_proceso">🔵 En Proceso (<?php echo $conteoEnProceso; ?>)</button>
                        <button type="button" class="btn-tab" data-dir-estado="pendiente">🟡 Pendientes (<?php echo $conteoPendientes; ?>)</button>
                        <button type="button" class="btn-tab" data-dir-estado="entregado">⚪ Entregados (<?php echo $conteoEntregados; ?>)</button>
                        <button type="button" class="btn-tab" data-dir-action="clientes-web">👥 Clientes Web (<?php echo count($clientesWeb); ?>)</button>
                        <button type="button" class="btn-tab" id="btn-toggle-privacidad" data-dir-action="toggle-privacidad" title="Ocultar o desenfocar números telefónicos en pantalla ante clientes en mostrador" style="display: inline-flex; align-items: center; gap: 6px;">
                            <i data-lucide="shield-check" style="width: 14px; height: 14px;"></i> Modo Privacidad: <span id="lbl-privacidad">Off</span>
                        </button>
                    </div>

                    <!-- Buscador en tiempo real -->
                    <div style="position: relative; min-width: 280px; flex: 0 1 340px;">
                        <i data-lucide="search" style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); width: 16px; height: 16px; color: var(--color-texto-suave);"></i>
                        <input type="text" id="input-busqueda-directorio" placeholder="Buscar por cliente, teléfono o encargo..."
                            style="width: 100%; padding: 9px 14px 9px 38px; border-radius: 20px; border: 1px solid var(--color-borde); background: var(--fondo-tarjeta); color: var(--color-texto); font-size: 13.5px; box-sizing: border-box; outline: none;">
                    </div>
                </div>

                <!-- SECCIÓN 1: LISTADO DE ENCARGOS ACTIVOS -->
                <div id="contenedor-encargos">
                    <?php if (empty($listaEncargos)): ?>
                        <div style="text-align: center; padding: 48px 20px; background: var(--fondo-tarjeta); border-radius: 14px; border: 1px dashed var(--color-borde);">
                            <i data-lucide="clipboard-x" style="width: 48px; height: 48px; color: var(--color-texto-suave); margin: 0 auto 12px; display: block;"></i>
                            <h3 style="color: var(--color-texto); margin-bottom: 6px;">No hay encargos registrados en el directorio</h3>
                            <p style="color: var(--color-texto-suave); font-size: 14px; margin-bottom: 18px;">Agrega un encargo especial para contactar a tus clientes rápidamente por WhatsApp.</p>
                            <button type="button" class="btn-primario" data-dir-action="nuevo-encargo">+ Registrar Primer Encargo</button>
                        </div>
                    <?php else: ?>
                        <!-- Grilla de Tarjetas de Encargos -->
                        <div id="grilla-encargos" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(340px, 1fr)); gap: 18px;">
                            <?php foreach ($listaEncargos as $enc): 
                                $iniciales = mb_strtoupper(mb_substr($enc['nombre_cliente'], 0, 2, 'UTF-8'));
                                $saldoPendiente = max(0, floatval($enc['total']) - floatval($enc['anticipo']));
                                $jsonEnc = htmlspecialchars(json_encode($enc, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                                $jsNombreEnc = htmlspecialchars(json_encode($enc['nombre_cliente'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                            ?>
                            <div class="cliente-card item-directorio" 
                                 data-estado="<?php echo htmlspecialchars($enc['estado']); ?>"
                                 data-busqueda="<?php echo htmlspecialchars(strtolower($enc['nombre_cliente'] . ' ' . $enc['telefono'] . ' ' . $enc['descripcion_encargo'] . ' ' . ($enc['correo'] ?? ''))); ?>"
                                 data-encargo-wa="<?php echo $jsonEnc; ?>">
                                
                                <div>
                                    <!-- Cabecera de la tarjeta con Avatar y Estado -->
                                    <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; margin-bottom: 12px;">
                                        <div style="display: flex; align-items: center; gap: 12px;">
                                            <div class="cliente-avatar"><?php echo $iniciales; ?></div>
                                            <div>
                                                <h4 style="margin: 0; font-size: 15px; font-weight: 800; color: var(--color-texto);">
                                                    <?php echo htmlspecialchars($enc['nombre_cliente']); ?>
                                                </h4>
                                                <div style="display: flex; align-items: center; gap: 6px; font-size: 13px; color: var(--color-texto-suave); margin-top: 2px;">
                                                    <i data-lucide="phone" style="width: 13px; height: 13px; color: #25D366;"></i>
                                                    <span style="font-weight: 700; color: var(--color-texto);" class="telefono-ocultable"><?php echo formatearTelefonoVisual($enc['telefono']); ?></span>
                                                </div>
                                            </div>
                                        </div>
                                        <span class="badge-estado estado-<?php echo htmlspecialchars($enc['estado']); ?>">
                                            <?php echo htmlspecialchars(str_replace('_', ' ', $enc['estado'])); ?>
                                        </span>
                                    </div>

                                    <!-- Descripción del encargo -->
                                    <div style="background: var(--fondo-principal); border-radius: 8px; padding: 10px 12px; margin-bottom: 14px; border: 1px solid var(--color-borde);">
                                        <div style="font-size: 11px; text-transform: uppercase; font-weight: 800; color: var(--color-texto-suave); margin-bottom: 4px; display: flex; align-items: center; gap: 5px;">
                                            <i data-lucide="package" style="width: 12px; height: 12px;"></i> Encargo / Pedido
                                        </div>
                                        <p style="margin: 0; font-size: 13px; color: var(--color-texto); line-height: 1.4; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;">
                                            <?php echo htmlspecialchars($enc['descripcion_encargo']); ?>
                                        </p>
                                    </div>

                                    <!-- Fechas y Montos -->
                                    <div style="display: flex; justify-content: space-between; align-items: center; font-size: 12.5px; color: var(--color-texto-suave); margin-bottom: 16px; padding: 0 4px;">
                                        <div>
                                            <span>Entrega: </span>
                                            <strong style="color: var(--color-texto);">
                                                <?php echo !empty($enc['fecha_entrega']) ? htmlspecialchars($enc['fecha_entrega']) : 'Sin fecha'; ?>
                                            </strong>
                                        </div>
                                        <div style="text-align: right;">
                                            <?php if ($saldoPendiente > 0): ?>
                                                 <span style="color: #ef4444; font-weight: 700;">Resta: $<?php echo number_format($saldoPendiente, 2); ?></span>
                                            <?php else: ?>
                                                <span style="color: #10b981; font-weight: 700;">¡Liquidado!</span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>

                                <!-- Botones de acción directa -->
                                <div style="display: flex; gap: 8px; align-items: center; pt: 8px; border-top: 1px solid var(--color-borde); padding-top: 12px;" data-stop-card="1">
                                    <button type="button" class="btn-whatsapp-direct" style="flex: 1;" data-encargo-wa="<?php echo $jsonEnc; ?>">
                                        <i data-lucide="message-circle" style="width: 16px; height: 16px;"></i> Mandar WhatsApp
                                    </button>
                                    <button type="button" class="btn-tabla-accion" title="Editar Encargo" data-encargo-editar="<?php echo $jsonEnc; ?>" style="padding: 9px 12px;">
                                        <i data-lucide="edit-3" style="width: 14px; height: 14px;"></i>
                                    </button>
                                    <button type="button" class="btn-tabla-accion" title="Eliminar" data-encargo-del-id="<?php echo intval($enc['id_encargo']); ?>" data-encargo-del-nombre="<?php echo htmlspecialchars($enc['nombre_cliente'], ENT_QUOTES, 'UTF-8'); ?>" style="padding: 9px 12px; color: #ef4444;">
                                        <i data-lucide="trash-2" style="width: 14px; height: 14px;"></i>
                                    </button>
                                </div>

                            </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- SECCIÓN 2: CLIENTES REGISTRADOS EN LA WEB (OCULTO POR DEFECTO, SE ACTIVA CON TAB) -->
                <div id="contenedor-clientes-web" style="display: none;">
                    <div style="background: var(--fondo-tarjeta); border: 1px solid var(--color-borde); border-radius: 14px; padding: 22px; margin-bottom: 24px;">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; flex-wrap: wrap; gap: 10px;">
                            <div>
                                <h3 style="margin: 0; font-size: 16px; font-weight: 800; color: var(--color-texto);">Padrón General de Cuentas Web de Clientes</h3>
                                <p style="margin: 2px 0 0; font-size: 13px; color: var(--color-texto-suave);">Usuarios registrados que realizan compras en la tienda online. Puedes contactarlos directamente o crearles un encargo.</p>
                            </div>
                        </div>

                        <div class="tabla-contenedor">
                            <table class="tabla-enterprise">
                                <thead>
                                    <tr>
                                        <th>Cliente</th>
                                        <th>Teléfono</th>
                                        <th>Correo</th>
                                        <th>Tipo</th>
                                        <th style="text-align: center;">Contacto WhatsApp</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (!empty($clientesWeb)): foreach ($clientesWeb as $cWeb): 
                                        $nombFull = trim($cWeb['nombre'] . ' ' . ($cWeb['apellido'] ?? ''));
                                        $telVal   = trim($cWeb['telefono'] ?? '');
                                    ?>
                                    <tr class="item-web" data-busqueda="<?php echo htmlspecialchars(strtolower($nombFull . ' ' . $telVal . ' ' . $cWeb['correo'])); ?>">
                                        <td style="font-weight: 700; color: var(--color-texto);">
                                            <?php echo htmlspecialchars($nombFull); ?>
                                        </td>
                                        <td>
                                            <?php if (!empty($telVal)): ?>
                                                <span style="font-weight: 700; color: #25D366; display: inline-flex; align-items: center; gap: 6px;" class="telefono-ocultable">
                                                    <i data-lucide="phone" style="width: 13px; height: 13px;"></i> <?php echo formatearTelefonoVisual($telVal); ?>
                                                </span>
                                            <?php else: ?>
                                                <button type="button" class="btn-tabla-accion" data-asignar-tel-id="<?php echo intval($cWeb['id_usuario']); ?>" data-asignar-tel-nombre="<?php echo htmlspecialchars($nombFull, ENT_QUOTES, 'UTF-8'); ?>" style="font-size: 11px; padding: 4px 8px;">
                                                    + Añadir Teléfono
                                                </button>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($cWeb['correo']); ?></td>
                                        <td><span class="badge-status" style="color: #10b981;">Cliente Web</span></td>
                                        <td style="text-align: center;">
                                            <?php if (!empty($telVal)): 
                                                $dataWebEnc = [
                                                    'id_encargo' => 0,
                                                    'nombre_cliente' => $nombFull,
                                                    'telefono' => $telVal,
                                                    'correo' => $cWeb['correo'],
                                                    'descripcion_encargo' => 'Contacto directo con cliente registrado en tienda online StockMaster POS.',
                                                    'anticipo' => 0,
                                                    'total' => 0,
                                                    'estado' => 'cliente_web',
                                                    'fecha_entrega' => ''
                                                ];
                                                $jsonWebEnc = htmlspecialchars(json_encode($dataWebEnc, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                                            ?>
                                                <button type="button" class="btn-whatsapp-direct" style="padding: 6px 14px; font-size: 12px;" data-encargo-wa="<?php echo $jsonWebEnc; ?>">
                                                    <i data-lucide="message-circle" style="width: 14px; height: 14px;"></i> WhatsApp
                                                </button>
                                            <?php else: ?>
                                                <span style="color: var(--color-texto-suave); font-size: 12px;">Sin teléfono</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; else: ?>
                                    <tr>
                                        <td colspan="5" style="text-align: center; color: var(--color-texto-suave); padding: 24px;">No hay clientes web registrados.</td>
                                    </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

            </div>
        </main>
    </div>

    <!-- ══════════════════════════════════════════════════════════════════════════ -->
    <!-- MODAL 1: CONTACTAR POR WHATSAPP & VER FICHA DE CLIENTE                   -->
    <!-- ══════════════════════════════════════════════════════════════════════════ -->
    <div id="modal-whatsapp" class="modal-overlay" data-overlay-close="modal-whatsapp">
        <div class="modal-cuerpo" style="max-width: 600px;">
            <!-- Cabecera del modal -->
            <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 20px;">
                <div style="display: flex; align-items: center; gap: 14px;">
                    <div id="modal-wa-avatar" class="cliente-avatar" style="width: 52px; height: 52px; font-size: 18px;">DC</div>
                    <div>
                        <h3 id="modal-wa-nombre" style="margin: 0; font-size: 18px; font-weight: 800; color: var(--color-texto);">Nombre del Cliente</h3>
                        <div style="display: flex; align-items: center; gap: 8px; margin-top: 4px;">
                            <span id="modal-wa-telefono" class="telefono-ocultable" style="font-size: 14px; font-weight: 800; color: #25D366; letter-spacing: 0.3px;"></span>
                            <button type="button" data-dir-action="copiar-tel" title="Copiar número" style="background: none; border: none; cursor: pointer; color: var(--color-texto-suave); padding: 2px;">
                                <i data-lucide="copy" style="width: 14px; height: 14px;"></i>
                            </button>
                        </div>
                    </div>
                </div>
                <button type="button" data-cerrar-modal="modal-whatsapp" style="background:none; border:none; font-size:22px; cursor:pointer; color: var(--color-texto-suave);">&times;</button>
            </div>

            <!-- Ficha de Encargo / Información de pedido -->
            <div style="background: var(--fondo-principal); border-radius: 10px; padding: 14px 16px; margin-bottom: 20px; border: 1px solid var(--color-borde);">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                    <span style="font-size: 11px; font-weight: 800; text-transform: uppercase; color: var(--color-texto-suave);">Detalle del Encargo</span>
                    <span id="modal-wa-badge-estado" class="badge-estado">Listo</span>
                </div>
                <p id="modal-wa-descripcion" style="margin: 0 0 10px; font-size: 13.5px; color: var(--color-texto); font-weight: 500;"></p>
                <div style="display: flex; justify-content: space-between; font-size: 12.5px; color: var(--color-texto-suave); border-top: 1px dashed var(--color-borde); padding-top: 8px;">
                    <div>Entrega: <strong id="modal-wa-fecha" style="color: var(--color-texto);"></strong></div>
                    <div>Saldo Pendiente: <strong id="modal-wa-saldo" style="color: #ef4444;"></strong></div>
                </div>
            </div>

            <!-- Redactor de Mensaje WhatsApp con Plantillas -->
            <div style="margin-bottom: 22px;">
                <label style="display: block; font-size: 13px; font-weight: 700; color: var(--color-texto); margin-bottom: 6px;">
                    Seleccionar Plantilla de Mensaje para WhatsApp:
                </label>
                <select id="select-plantilla-wa" style="width: 100%; padding: 10px; border-radius: 8px; border: 1px solid var(--color-borde); background: var(--fondo-principal); color: var(--color-texto); font-size: 13.5px; margin-bottom: 12px; outline: none;">
                    <option value="listo">📦 1. ¡Tu encargo ya está listo para recoger!</option>
                    <option value="en_proceso">⏳ 2. Seguimiento: Tu encargo está en proceso</option>
                    <option value="detalles">❓ 3. Confirmación de detalles de tu pedido</option>
                    <option value="saldo">💰 4. Recordatorio de liquidación y recogida</option>
                    <option value="personalizado">✍️ 5. Mensaje libre / personalizado</option>
                </select>

                <label style="display: block; font-size: 12px; font-weight: 600; color: var(--color-texto-suave); margin-bottom: 6px;">
                    Mensaje a enviar (puedes personalizarlo antes de enviar):
                </label>
                <textarea id="modal-wa-mensaje-texto" rows="4" style="width: 100%; padding: 12px; border-radius: 8px; border: 1px solid var(--color-borde); background: var(--fondo-principal); color: var(--color-texto); font-size: 13.5px; resize: vertical; box-sizing: border-box; outline: none;"></textarea>
            </div>

            <!-- Botones de Acción de WhatsApp -->
            <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                <button type="button" class="btn-whatsapp-direct" style="flex: 2; font-size: 14px; padding: 12px 20px;" data-dir-action="lanzar-wa">
                    <i data-lucide="message-circle" style="width: 18px; height: 18px;"></i> Abrir WhatsApp y Enviar
                </button>
                <button type="button" data-dir-action="copiar-msg" class="btn-tabla-accion" style="padding: 10px 16px; font-size: 13px;" title="Copiar texto del mensaje">
                    <i data-lucide="copy" style="width: 15px; height: 15px;"></i> Copiar Texto
                </button>
                <button type="button" data-cerrar-modal="modal-whatsapp" style="padding: 10px 18px; border-radius: 8px; border: 1px solid var(--color-borde); background: var(--fondo-principal); color: var(--color-texto); font-weight: 600; cursor: pointer;">
                    Cerrar
                </button>
            </div>

            <!-- Cambio rápido de estado opcional -->
            <div id="modal-wa-acciones-estado" style="margin-top: 18px; padding-top: 14px; border-top: 1px solid var(--color-borde); display: flex; align-items: center; justify-content: space-between; font-size: 12.5px;">
                <span style="color: var(--color-texto-suave);">Cambiar estado del encargo:</span>
                <div style="display: flex; gap: 6px;">
                    <form method="post" action="directorio.php" style="display:inline;">
                        <?php echo campoTokenCSRF(); ?>
                        <input type="hidden" name="action" value="cambiar_estado">
                        <input type="hidden" name="id_encargo" id="form-estado-id-listo" value="">
                        <input type="hidden" name="nuevo_estado" value="listo">
                        <button type="submit" class="btn-tabla-accion" style="color: #10b981; border-color: rgba(16,185,129,0.4); font-size: 11.5px; padding: 4px 8px;">
                            Marcar como Listo
                        </button>
                    </form>
                    <form method="post" action="directorio.php" style="display:inline;">
                        <?php echo campoTokenCSRF(); ?>
                        <input type="hidden" name="action" value="cambiar_estado">
                        <input type="hidden" name="id_encargo" id="form-estado-id-entregado" value="">
                        <input type="hidden" name="nuevo_estado" value="entregado">
                        <button type="submit" class="btn-tabla-accion" style="color: #475569; font-size: 11.5px; padding: 4px 8px;">
                            Marcar como Entregado
                        </button>
                    </form>
                </div>
            </div>

        </div>
    </div>

    <!-- ══════════════════════════════════════════════════════════════════════════ -->
    <!-- MODAL 2: CREAR NUEVO ENCARGO DE CLIENTE                                  -->
    <!-- ══════════════════════════════════════════════════════════════════════════ -->
    <div id="modal-nuevo-encargo" class="modal-overlay" data-overlay-close="modal-nuevo-encargo">
        <div class="modal-cuerpo">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <h3 style="margin: 0; font-size: 18px; font-weight: 800; color: var(--color-texto); display: flex; align-items: center; gap: 8px;">
                    <i data-lucide="plus-circle" style="color: var(--accent);"></i> Registrar Encargo de Cliente
                </h3>
                <button type="button" data-cerrar-modal="modal-nuevo-encargo" style="background:none; border:none; font-size:22px; cursor:pointer; color: var(--color-texto-suave);">&times;</button>
            </div>

            <form method="post" action="directorio.php">
                <?php echo campoTokenCSRF(); ?>
                <input type="hidden" name="action" value="crear_encargo">

                <div class="form-campo">
                    <label>Nombre Completo del Cliente: *</label>
                    <input type="text" name="nombre_cliente" required placeholder="Nombre y Apellidos del cliente">
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px;">
                    <div class="form-campo">
                        <label>Teléfono (10 dígitos WhatsApp): *</label>
                        <input type="tel" name="telefono" required placeholder="10 dígitos (ej. 871XXXXXXX)">
                    </div>
                    <div class="form-campo">
                        <label>Correo Electrónico (Opcional):</label>
                        <input type="email" name="correo" placeholder="correo@ejemplo.com">
                    </div>
                </div>

                <div class="form-campo">
                    <label>Descripción del Encargo o Pedido: *</label>
                    <textarea name="descripcion_encargo" rows="3" required placeholder="Detalla los artículos o pedido especial del cliente..."></textarea>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 12px;">
                    <div class="form-campo">
                        <label>Total ($ MXN):</label>
                        <input type="text" inputmode="decimal" name="total" placeholder="0.00" data-decimal-only="1">
                    </div>
                    <div class="form-campo">
                        <label>Anticipo ($ MXN):</label>
                        <input type="text" inputmode="decimal" name="anticipo" placeholder="0.00" data-decimal-only="1">
                    </div>
                    <div class="form-campo">
                        <label>Fecha de Entrega:</label>
                        <input type="date" name="fecha_entrega">
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px;">
                    <div class="form-campo">
                        <label>Estado Inicial:</label>
                        <select name="estado">
                            <option value="pendiente">🟡 Pendiente</option>
                            <option value="en_proceso" selected>🔵 En Proceso</option>
                            <option value="listo">🟢 Listo para Entrega</option>
                        </select>
                    </div>
                    <div class="form-campo">
                        <label>Notas Adicionales:</label>
                        <input type="text" name="notas" placeholder="Observaciones o notas adicionales...">
                    </div>
                </div>

                <div style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 14px;">
                    <button type="button" data-cerrar-modal="modal-nuevo-encargo" style="padding: 10px 18px; border-radius: 8px; border: 1px solid var(--color-borde); background: var(--fondo-principal); color: var(--color-texto); font-weight: 600; cursor: pointer;">
                        Cancelar
                    </button>
                    <button type="submit" class="btn-primario" style="padding: 10px 22px; font-weight: 700;">
                        Guardar Encargo
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- ══════════════════════════════════════════════════════════════════════════ -->
    <!-- MODAL 3: EDITAR ENCARGO                                                  -->
    <!-- ══════════════════════════════════════════════════════════════════════════ -->
    <div id="modal-editar-encargo" class="modal-overlay" data-overlay-close="modal-editar-encargo">
        <div class="modal-cuerpo">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <h3 style="margin: 0; font-size: 18px; font-weight: 800; color: var(--color-texto); display: flex; align-items: center; gap: 8px;">
                    <i data-lucide="edit-3" style="color: var(--accent);"></i> Editar Encargo de Cliente
                </h3>
                <button type="button" data-cerrar-modal="modal-editar-encargo" style="background:none; border:none; font-size:22px; cursor:pointer; color: var(--color-texto-suave);">&times;</button>
            </div>

            <form method="post" action="directorio.php">
                <?php echo campoTokenCSRF(); ?>
                <input type="hidden" name="action" value="editar_encargo">
                <input type="hidden" name="id_encargo" id="edit-id-encargo" value="">

                <div class="form-campo">
                    <label>Nombre Completo del Cliente: *</label>
                    <input type="text" name="nombre_cliente" id="edit-nombre-cliente" required>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px;">
                    <div class="form-campo">
                        <label>Teléfono (WhatsApp): *</label>
                        <input type="tel" name="telefono" id="edit-telefono" required>
                    </div>
                    <div class="form-campo">
                        <label>Correo Electrónico:</label>
                        <input type="email" name="correo" id="edit-correo">
                    </div>
                </div>

                <div class="form-campo">
                    <label>Descripción del Encargo: *</label>
                    <textarea name="descripcion_encargo" id="edit-descripcion" rows="3" required></textarea>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 12px;">
                    <div class="form-campo">
                        <label>Total ($ MXN):</label>
                        <input type="text" inputmode="decimal" name="total" id="edit-total" placeholder="0.00" data-decimal-only="1">
                    </div>
                    <div class="form-campo">
                        <label>Anticipo ($ MXN):</label>
                        <input type="text" inputmode="decimal" name="anticipo" id="edit-anticipo" placeholder="0.00" data-decimal-only="1">
                    </div>
                    <div class="form-campo">
                        <label>Fecha Entrega:</label>
                        <input type="date" name="fecha_entrega" id="edit-fecha-entrega">
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px;">
                    <div class="form-campo">
                        <label>Estado:</label>
                        <select name="estado" id="edit-estado">
                            <option value="pendiente">🟡 Pendiente</option>
                            <option value="en_proceso">🔵 En Proceso</option>
                            <option value="listo">🟢 Listo para Entrega</option>
                            <option value="entregado">⚪ Entregado</option>
                            <option value="cancelado">❌ Cancelado</option>
                        </select>
                    </div>
                    <div class="form-campo">
                        <label>Notas Adicionales:</label>
                        <input type="text" name="notas" id="edit-notas">
                    </div>
                </div>

                <div style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 14px;">
                    <button type="button" data-cerrar-modal="modal-editar-encargo" style="padding: 10px 18px; border-radius: 8px; border: 1px solid var(--color-borde); background: var(--fondo-principal); color: var(--color-texto); font-weight: 600; cursor: pointer;">
                        Cancelar
                    </button>
                    <button type="submit" class="btn-primario" style="padding: 10px 22px; font-weight: 700;">
                        Guardar Cambios
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- ══════════════════════════════════════════════════════════════════════════ -->
    <!-- MODAL 4: ASIGNAR TELÉFONO A USUARIO REGISTRADO                           -->
    <!-- ══════════════════════════════════════════════════════════════════════════ -->
    <div id="modal-asignar-tel" class="modal-overlay" data-overlay-close="modal-asignar-tel">
        <div class="modal-cuerpo" style="max-width: 440px;">
            <h3 style="margin: 0 0 8px; font-size: 17px; font-weight: 800; color: var(--color-texto);">Asignar Teléfono al Cliente</h3>
            <p id="asig-nombre-cliente" style="margin: 0 0 16px; font-size: 13.5px; color: var(--color-texto-suave); font-weight: 700;"></p>
            <form method="post" action="directorio.php">
                <?php echo campoTokenCSRF(); ?>
                <input type="hidden" name="action" value="guardar_telefono_usuario">
                <input type="hidden" name="id_usuario" id="asig-id-usuario" value="">
                <div class="form-campo">
                    <label>Número Telefónico (10 dígitos WhatsApp):</label>
                    <input type="tel" name="telefono" required placeholder="10 dígitos (ej. 871XXXXXXX)" style="font-size: 15px;">
                </div>
                <div style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 14px;">
                    <button type="button" data-cerrar-modal="modal-asignar-tel" style="padding: 9px 18px; border-radius: 8px; border: 1px solid var(--color-borde); background: var(--fondo-principal); color: var(--color-texto); font-weight: 600; cursor: pointer;">
                        Cancelar
                    </button>
                    <button type="submit" class="btn-primario" style="padding: 9px 20px; font-weight: 700;">
                        Guardar Teléfono
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- ══════════════════════════════════════════════════════════════════════════ -->
    <!-- MODAL 5: CONFIRMACIÓN DE ELIMINACIÓN                                     -->
    <!-- ══════════════════════════════════════════════════════════════════════════ -->
    <div id="modal-eliminar" class="modal-overlay" data-overlay-close="modal-eliminar">
        <div class="modal-cuerpo" style="max-width: 420px; text-align: center;">
            <div style="background: rgba(239,68,68,0.12); border-radius: 50%; width: 56px; height: 56px; display:flex; align-items:center; justify-content:center; margin: 0 auto 16px;">
                <i data-lucide="trash-2" style="width: 26px; height: 26px; color: #ef4444;"></i>
            </div>
            <h3 style="color: var(--color-texto); font-size: 18px; margin-bottom: 6px;">¿Eliminar este encargo?</h3>
            <p id="del-nombre-cliente" style="font-weight: 800; color: var(--color-texto); font-size: 15px; margin: 6px 0 14px;"></p>
            <p style="color: var(--color-texto-suave); font-size: 13px; margin-bottom: 20px;">Esta acción eliminará el registro de encargo del directorio permanente.</p>
            <form method="post" action="directorio.php">
                <?php echo campoTokenCSRF(); ?>
                <input type="hidden" name="action" value="eliminar_encargo">
                <input type="hidden" name="id_encargo" id="del-id-encargo" value="">
                <div style="display: flex; gap: 10px; justify-content: center;">
                    <button type="button" data-cerrar-modal="modal-eliminar" style="padding: 9px 20px; border-radius: 8px; border: 1px solid var(--color-borde); background: var(--fondo-principal); color: var(--color-texto); font-size: 13px; font-weight: 600; cursor: pointer;">
                        Cancelar
                    </button>
                    <button type="submit" style="padding: 9px 22px; border-radius: 8px; border: none; background: #ef4444; color: #fff; font-size: 13px; font-weight: 700; cursor: pointer;">
                        Sí, eliminar
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Pie de página global -->
    <footer class="pie-pagina" style="display: flex; justify-content: space-between; align-items: center; padding: 16px 30px; flex-wrap: wrap; gap: 10px;">
        <p>&copy; 2026 StockMaster POS. Acceso Confidencial para Administradores.</p>
    </footer>

    <!-- LÓGICA JAVASCRIPT DEL DIRECTORIO Y WHATSAPP -->
    <script <?php echo function_exists('atributoNonceCSP') ? atributoNonceCSP() : ''; ?>>
        // Inicializar íconos Lucide
        if (typeof lucide !== 'undefined') lucide.createIcons();

        // Variable global con el encargo actualmente seleccionado en el modal
        let encargoActualSeleccionado = null;

        // Abrir Modal de WhatsApp al hacer clic en un cliente
        function abrirModalWhatsApp(encargo) {
            encargoActualSeleccionado = encargo;

            const iniciales = (encargo.nombre_cliente || 'CL').substring(0, 2).toUpperCase();
            document.getElementById('modal-wa-avatar').textContent = iniciales;
            document.getElementById('modal-wa-nombre').textContent = encargo.nombre_cliente;
            document.getElementById('modal-wa-telefono').textContent = formatearTelefonoJS(encargo.telefono);
            document.getElementById('modal-wa-descripcion').textContent = encargo.descripcion_encargo;
            document.getElementById('modal-wa-fecha').textContent = encargo.fecha_entrega || 'No especificada';

            const anticipo = parseFloat(encargo.anticipo || 0);
            const total = parseFloat(encargo.total || 0);
            const saldo = Math.max(0, total - anticipo);
            document.getElementById('modal-wa-saldo').textContent = saldo > 0 ? '$' + saldo.toFixed(2) + ' MXN' : 'Liquidado ($0.00)';

            const badgeEstado = document.getElementById('modal-wa-badge-estado');
            badgeEstado.textContent = (encargo.estado || 'pendiente').replace('_', ' ').toUpperCase();
            badgeEstado.className = 'badge-estado estado-' + (encargo.estado || 'pendiente');

            // Configurar botones de cambio rápido de estado
            const secAcciones = document.getElementById('modal-wa-acciones-estado');
            if (encargo.id_encargo && parseInt(encargo.id_encargo) > 0) {
                secAcciones.style.display = 'flex';
                document.getElementById('form-estado-id-listo').value = encargo.id_encargo;
                document.getElementById('form-estado-id-entregado').value = encargo.id_encargo;
            } else {
                secAcciones.style.display = 'none';
            }

            // Seleccionar plantilla adecuada según el estado
            const selectPlantilla = document.getElementById('select-plantilla-wa');
            if (encargo.estado === 'listo') {
                selectPlantilla.value = 'listo';
            } else if (encargo.estado === 'en_proceso') {
                selectPlantilla.value = 'en_proceso';
            } else if (saldo > 0 && encargo.estado !== 'pendiente') {
                selectPlantilla.value = 'saldo';
            } else {
                selectPlantilla.value = 'listo';
            }

            aplicarPlantillaWhatsApp();

            document.getElementById('modal-whatsapp').style.display = 'flex';
            if (typeof lucide !== 'undefined') lucide.createIcons();
        }

        // Aplicar plantilla de texto dinámica
        function aplicarPlantillaWhatsApp() {
            if (!encargoActualSeleccionado) return;

            const tipo = document.getElementById('select-plantilla-wa').value;
            const cliente = encargoActualSeleccionado.nombre_cliente || 'Cliente';
            const descripcion = encargoActualSeleccionado.descripcion_encargo || 'tu pedido';
            const anticipo = parseFloat(encargoActualSeleccionado.anticipo || 0);
            const total = parseFloat(encargoActualSeleccionado.total || 0);
            const saldo = Math.max(0, total - anticipo);
            const fecha = encargoActualSeleccionado.fecha_entrega || 'próximamente';

            let texto = '';

            switch (tipo) {
                case 'listo':
                    texto = `¡Hola ${cliente}! 👋 Te saludamos con gusto de *StockMaster POS* 📚✨.\n\nTe informamos que tu encargo de:\n"${descripcion}"\n\n✅ *¡Ya está listo para recoger en sucursal!*${saldo > 0 ? `\nSaldo pendiente a liquidar: $${saldo.toFixed(2)} MXN.` : ''}\n\nPuedes pasar en nuestro horario habitual. ¡Te esperamos!`;
                    break;
                case 'en_proceso':
                    texto = `¡Hola ${cliente}! 👋 Te saludamos de *StockMaster POS* 📚.\n\nQueremos informarte que tu encargo de "${descripcion}" se encuentra actualmente *en proceso de elaboración/preparación*. Estará listo aproximadamente el día *${fecha}*.\n\nTe avisaremos en cuanto esté 100% empacado. ¡Gracias por tu confianza!`;
                    break;
                case 'detalles':
                    texto = `¡Hola ${cliente}! 👋 Te saludamos de *StockMaster POS* 📚.\n\nNos comunicamos con respecto a tu encargo de "${descripcion}" para confirmar un detalle antes de continuar. ¿Nos podrías apoyar respondiendo a este mensaje? ¡Muchas gracias!`;
                    break;
                case 'saldo':
                    texto = `¡Hola ${cliente}! 👋 Te escribimos de *StockMaster POS* para recordarte que tu encargo "${descripcion}" está listo para entrega.\n\nSaldo restante: *$${saldo.toFixed(2)} MXN*.\nQuedamos a tus órdenes para la entrega. ¡Saludos!`;
                    break;
                case 'personalizado':
                    texto = `¡Hola ${cliente}! Te saludamos de StockMaster POS con respecto a tu encargo: `;
                    break;
            }

            document.getElementById('modal-wa-mensaje-texto').value = texto;
        }

        // Abrir enlace universal de WhatsApp (wa.me)
        function lanzarWhatsAppDirecto() {
            if (!encargoActualSeleccionado || !encargoActualSeleccionado.telefono) {
                alert('No hay un número de teléfono válido para este cliente.');
                return;
            }

            let num = encargoActualSeleccionado.telefono.replace(/[^0-9]/g, '');

            // Si es un número mexicano de 10 dígitos, añadir código de país 52
            if (num.length === 10) {
                num = '52' + num;
            }

            const mensaje = document.getElementById('modal-wa-mensaje-texto').value;
            const urlWhatsApp = `https://wa.me/${num}?text=${encodeURIComponent(mensaje)}`;

            window.open(urlWhatsApp, '_blank', 'noopener,noreferrer');
        }

        // Copiar texto del mensaje al portapapeles
        function copiarMensajePortapapeles() {
            const txt = document.getElementById('modal-wa-mensaje-texto').value;
            navigator.clipboard.writeText(txt).then(() => {
                alert('✅ Mensaje copiado al portapapeles.');
            }).catch(() => {
                alert('No se pudo copiar el texto automáticamente.');
            });
        }

        // Copiar número telefónico
        function copiarTelefonoModal() {
            if (!encargoActualSeleccionado) return;
            const num = encargoActualSeleccionado.telefono;
            navigator.clipboard.writeText(num).then(() => {
                alert('✅ Teléfono ' + num + ' copiado al portapapeles.');
            });
        }

        // Formato visual para teléfono
        function formatearTelefonoJS(tel) {
            if (!tel) return '';
            const lim = tel.replace(/[^0-9]/g, '');
            if (lim.length === 10) {
                return `(${lim.substring(0, 3)}) ${lim.substring(3, 6)}-${lim.substring(6)}`;
            }
            return tel;
        }

        // Modales de Apertura / Cierre
        function abrirModalNuevoEncargo() {
            document.getElementById('modal-nuevo-encargo').style.display = 'flex';
        }

        function abrirModalEditar(enc) {
            document.getElementById('edit-id-encargo').value = enc.id_encargo;
            document.getElementById('edit-nombre-cliente').value = enc.nombre_cliente;
            document.getElementById('edit-telefono').value = enc.telefono;
            document.getElementById('edit-correo').value = enc.correo || '';
            document.getElementById('edit-descripcion').value = enc.descripcion_encargo;
            document.getElementById('edit-total').value = enc.total;
            document.getElementById('edit-anticipo').value = enc.anticipo;
            document.getElementById('edit-fecha-entrega').value = enc.fecha_entrega || '';
            document.getElementById('edit-estado').value = enc.estado;
            document.getElementById('edit-notas').value = enc.notas || '';

            document.getElementById('modal-editar-encargo').style.display = 'flex';
            if (typeof lucide !== 'undefined') lucide.createIcons();
        }

        function abrirModalAsignarTelefono(idUsuario, nombre) {
            document.getElementById('asig-id-usuario').value = idUsuario;
            document.getElementById('asig-nombre-cliente').textContent = nombre;
            document.getElementById('modal-asignar-tel').style.display = 'flex';
        }

        function confirmarEliminarEncargo(idEncargo, nombre) {
            document.getElementById('del-id-encargo').value = idEncargo;
            document.getElementById('del-nombre-cliente').textContent = nombre;
            document.getElementById('modal-eliminar').style.display = 'flex';
        }

        function cerrarModal(idModal) {
            document.getElementById(idModal).style.display = 'none';
        }

        // Cerrar modales con tecla Escape
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                document.querySelectorAll('.modal-overlay').forEach(m => m.style.display = 'none');
            }
        });

        // Filtrado por pestañas de Estado
        function filtrarPorEstado(estado, btn) {
            document.querySelectorAll('.btn-tab').forEach(b => b.classList.remove('activo'));
            if (btn) btn.classList.add('activo');

            document.getElementById('contenedor-encargos').style.display = 'block';
            document.getElementById('contenedor-clientes-web').style.display = 'none';

            const items = document.querySelectorAll('.item-directorio');
            items.forEach(card => {
                if (estado === 'todos' || card.getAttribute('data-estado') === estado) {
                    card.style.display = 'flex';
                } else {
                    card.style.display = 'none';
                }
            });
        }

        // Mostrar pestaña de Clientes Web
        function mostrarSeccionClientesWeb(btn) {
            document.querySelectorAll('.btn-tab').forEach(b => b.classList.remove('activo'));
            if (btn) btn.classList.add('activo');

            document.getElementById('contenedor-encargos').style.display = 'none';
            document.getElementById('contenedor-clientes-web').style.display = 'block';
        }

        // Búsqueda en vivo (filtra tanto encargos como clientes web)
        function filtrarDirectorioEnVivo() {
            const query = (document.getElementById('input-busqueda-directorio').value || '').toLowerCase().trim();

            // Filtrar tarjetas de encargos
            document.querySelectorAll('.item-directorio').forEach(card => {
                const data = card.getAttribute('data-busqueda') || '';
                card.style.display = data.includes(query) ? 'flex' : 'none';
            });

            // Filtrar filas de clientes web
            document.querySelectorAll('.item-web').forEach(row => {
                const data = row.getAttribute('data-busqueda') || '';
                row.style.display = data.includes(query) ? '' : 'none';
            });
        }

        // Modo Privacidad: alternar desenfoque de teléfonos en pantalla
        function toggleModoPrivacidad() {
            const activo = document.body.classList.toggle('modo-privacidad-activo');
            const btn = document.getElementById('btn-toggle-privacidad');
            const lbl = document.getElementById('lbl-privacidad');
            if (btn && lbl) {
                if (activo) {
                    btn.classList.add('privacidad-activo');
                    lbl.textContent = 'Activo';
                } else {
                    btn.classList.remove('privacidad-activo');
                    lbl.textContent = 'Off';
                }
            }
            try {
                localStorage.setItem('stockmaster_directorio_privacidad', activo ? '1' : '0');
            } catch(e) {}
        }

        // Cargar preferencia de Modo Privacidad y filtro de búsqueda por URL
        document.addEventListener('DOMContentLoaded', () => {
            try {
                if (localStorage.getItem('stockmaster_directorio_privacidad') === '1') {
                    document.body.classList.add('modo-privacidad-activo');
                    const btn = document.getElementById('btn-toggle-privacidad');
                    const lbl = document.getElementById('lbl-privacidad');
                    if (btn && lbl) {
                        btn.classList.add('privacidad-activo');
                        lbl.textContent = 'Activo';
                    }
                }
            } catch(e) {}

            // Pre-filtrar automáticamente si se navega desde el buscador global (?buscar=...)
            const urlParams = new URLSearchParams(window.location.search);
            const queryBuscar = urlParams.get('buscar');
            if (queryBuscar) {
                const inputB = document.getElementById('input-busqueda-directorio');
                if (inputB) {
                    inputB.value = queryBuscar;
                    filtrarDirectorioEnVivo();
                }
            }

            // Delegación CSP-safe para Directorio (Fase 19 — cero handlers inline)
            document.addEventListener('click', (e) => {
                if (e.target && e.target.dataset && e.target.dataset.overlayClose) {
                    cerrarModal(e.target.dataset.overlayClose);
                    return;
                }
                const btnCerrar = e.target.closest('[data-cerrar-modal]');
                if (btnCerrar) { cerrarModal(btnCerrar.dataset.cerrarModal); return; }
                const btnEstado = e.target.closest('[data-dir-estado]');
                if (btnEstado) { filtrarPorEstado(btnEstado.dataset.dirEstado || 'todos', btnEstado); return; }
                const btnAct = e.target.closest('[data-dir-action]');
                if (btnAct) {
                    const a = btnAct.dataset.dirAction;
                    if (a === 'nuevo-encargo') abrirModalNuevoEncargo();
                    else if (a === 'clientes-web') mostrarSeccionClientesWeb(btnAct);
                    else if (a === 'toggle-privacidad') toggleModoPrivacidad();
                    else if (a === 'copiar-tel') copiarTelefonoModal();
                    else if (a === 'lanzar-wa') lanzarWhatsAppDirecto();
                    else if (a === 'copiar-msg') copiarMensajePortapapeles();
                    return;
                }
                const btnEd = e.target.closest('[data-encargo-editar]');
                if (btnEd) { e.stopPropagation(); try { abrirModalEditar(JSON.parse(btnEd.dataset.encargoEditar || '{}')); } catch (err) {} return; }
                const btnDel = e.target.closest('[data-encargo-del-id]');
                if (btnDel) { e.stopPropagation(); confirmarEliminarEncargo(parseInt(btnDel.dataset.encargoDelId || '0', 10), btnDel.dataset.encargoDelNombre || ''); return; }
                const btnTel = e.target.closest('[data-asignar-tel-id]');
                if (btnTel) { abrirModalAsignarTelefono(parseInt(btnTel.dataset.asignarTelId || '0', 10), btnTel.dataset.asignarTelNombre || ''); return; }
                const btnWa = e.target.closest('[data-encargo-wa]');
                if (btnWa) {
                    if (e.target.closest('[data-stop-card="1"]') && !e.target.closest('button[data-encargo-wa]')) return;
                    try { abrirModalWhatsApp(JSON.parse(btnWa.dataset.encargoWa || '{}')); } catch (err) {}
                }
            });

            document.addEventListener('input', (e) => {
                const t = e.target;
                if (!t) return;
                if (t.id === 'input-busqueda-directorio') filtrarDirectorioEnVivo();
                else if (t.dataset && t.dataset.decimalOnly === '1') {
                    const limpio = t.value.replace(/[^0-9.]/g, '').replace(/(\..*)\./g, '$1');
                    if (limpio !== t.value) t.value = limpio;
                }
            });

            document.getElementById('select-plantilla-wa')?.addEventListener('change', aplicarPlantillaWhatsApp);
        });
    </script>

</body>

</html>
