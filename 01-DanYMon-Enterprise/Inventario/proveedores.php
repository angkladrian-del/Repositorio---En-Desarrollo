<?php
// Inventario/proveedores.php - Registro y Administración de Proveedores de Papelería.
// ACCESO EXCLUSIVO: Solo Administradores del Sistema.

// Paso 1: Iniciar sesión segura
require_once __DIR__ . '/../auth/seguridad.php';
iniciarSesionSegura();
aplicarCabecerasAntiCacheDinamico();

// Paso 2: Validación estricta de seguridad
$esAdmin = (isset($_SESSION['usuario']) && in_array(strtolower($_SESSION['usuario']['rol'] ?? ''), ['admin', 'root']));
if (!$esAdmin) {
    header('Location: ../index.php');
    exit;
}

// Paso 3: Conectar a la base de datos MySQL
$dbConectado = false;
$mensajeDb = "";
if (file_exists('../auth/conexion.php')) {
    include '../auth/conexion.php';
    if (isset($conexion) && !$conexion->connect_error) {
        $dbConectado = true;
        exigirAccesoAdmin($conexion, false, '../index.php', true);
        $mensajeDb = "Conectado a MySQL (" . $nombre_bd . ")";
    } else {
        $mensajeDb = "Error de conexión a BD";
    }
}

// Paso 4: Procesamiento de Acciones CRUD
$mensajeAccion = '';
$tipoMensajeAccion = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $dbConectado) {
    if (!validarTokenCSRF($_POST['csrf_token'] ?? null)) {
        $mensajeAccion = '❌ Acción bloqueada: Token de seguridad CSRF no válido o expirado.';
        $tipoMensajeAccion = 'error';
    } else {
        require_once __DIR__ . '/../logs/logger.php';
        $action = $_POST['action'];
    $adminId = intval($_SESSION['usuario']['id'] ?? 0);

    if ($action === 'crear_proveedor') {
        $nombre = trim($_POST['nombre'] ?? '');
        $giro = trim($_POST['giro'] ?? 'Papelería General');
        $contacto = trim($_POST['contacto'] ?? '');
        $telefono = trim($_POST['telefono'] ?? '');
        $correo = trim($_POST['correo'] ?? '');
        $direccion = trim($_POST['direccion'] ?? '');
        $estado = ($_POST['estado'] ?? 'activo') === 'inactivo' ? 'inactivo' : 'activo';

        if (empty($nombre)) {
            $mensajeAccion = 'El nombre o razón social del proveedor es obligatorio.';
            $tipoMensajeAccion = 'error';
        } else {
            $stmt = $conexion->prepare("INSERT INTO proveedores (nombre, giro, contacto, telefono, correo, direccion, estado) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("sssssss", $nombre, $giro, $contacto, $telefono, $correo, $direccion, $estado);
            if ($stmt->execute()) {
                $nuevoId = $conexion->insert_id;
                StockMasterLogger::user('Gestión de Proveedores', 'Proveedor registrado', [
                    'id_proveedor' => $nuevoId,
                    'nombre' => $nombre,
                    'giro' => $giro,
                    'admin_id' => $adminId
                ]);
                $mensajeAccion = 'Proveedor <strong>' . htmlspecialchars($nombre) . '</strong> registrado exitosamente.';
                $tipoMensajeAccion = 'exito';
            } else {
                $mensajeAccion = 'Error al registrar el proveedor: ' . $conexion->error;
                $tipoMensajeAccion = 'error';
            }
            $stmt->close();
        }
    } elseif ($action === 'editar_proveedor') {
        $idProv = intval($_POST['id_proveedor'] ?? 0);
        $nombre = trim($_POST['nombre'] ?? '');
        $giro = trim($_POST['giro'] ?? 'Papelería General');
        $contacto = trim($_POST['contacto'] ?? '');
        $telefono = trim($_POST['telefono'] ?? '');
        $correo = trim($_POST['correo'] ?? '');
        $direccion = trim($_POST['direccion'] ?? '');
        $estado = ($_POST['estado'] ?? 'activo') === 'inactivo' ? 'inactivo' : 'activo';

        if ($idProv <= 0 || empty($nombre)) {
            $mensajeAccion = 'Datos inválidos para actualizar el proveedor.';
            $tipoMensajeAccion = 'error';
        } else {
            $stmt = $conexion->prepare("UPDATE proveedores SET nombre = ?, giro = ?, contacto = ?, telefono = ?, correo = ?, direccion = ?, estado = ? WHERE id_proveedor = ?");
            $stmt->bind_param("sssssssi", $nombre, $giro, $contacto, $telefono, $correo, $direccion, $estado, $idProv);
            if ($stmt->execute()) {
                StockMasterLogger::user('Gestión de Proveedores', 'Proveedor actualizado', [
                    'id_proveedor' => $idProv,
                    'nombre' => $nombre,
                    'giro' => $giro,
                    'estado' => $estado,
                    'admin_id' => $adminId
                ]);
                $mensajeAccion = 'Proveedor <strong>' . htmlspecialchars($nombre) . '</strong> actualizado correctamente.';
                $tipoMensajeAccion = 'exito';
            } else {
                $mensajeAccion = 'Error al actualizar el proveedor: ' . $conexion->error;
                $tipoMensajeAccion = 'error';
            }
            $stmt->close();
        }
    } elseif ($action === 'eliminar_proveedor') {
        $idProv = intval($_POST['id_proveedor'] ?? 0);

        if ($idProv <= 0) {
            $mensajeAccion = 'ID de proveedor inválido.';
            $tipoMensajeAccion = 'error';
        } else {
            // Verificar si existen productos asociados
            $stmtCheck = $conexion->prepare("SELECT COUNT(*) as total FROM productos WHERE id_proveedor = ?");
            $stmtCheck->bind_param("i", $idProv);
            $stmtCheck->execute();
            $resCheck = $stmtCheck->get_result();
            $cantProds = 0;
            if ($resCheck && $rCheck = $resCheck->fetch_assoc()) {
                $cantProds = intval($rCheck['total']);
            }
            $stmtCheck->close();

            if ($cantProds > 0) {
                $mensajeAccion = "No es posible eliminar el proveedor porque tiene {$cantProds} producto(s) asignado(s) en catálogo. Para desactivarlo sin romper vínculos comerciales, cámbielo al estado 'Inactivo'.";
                $tipoMensajeAccion = 'error';
            } else {
                // Obtener nombre para el log
                $stmtNom = $conexion->prepare("SELECT nombre FROM proveedores WHERE id_proveedor = ?");
                $stmtNom->bind_param("i", $idProv);
                $stmtNom->execute();
                $resNom = $stmtNom->get_result();
                $nombreProv = 'Proveedor #' . $idProv;
                if ($resNom && $rowN = $resNom->fetch_assoc()) {
                    $nombreProv = $rowN['nombre'];
                }
                $stmtNom->close();

                $stmtDel = $conexion->prepare("DELETE FROM proveedores WHERE id_proveedor = ?");
                $stmtDel->bind_param("i", $idProv);
                if ($stmtDel->execute()) {
                    StockMasterLogger::user('Gestión de Proveedores', 'Proveedor eliminado', [
                        'id_proveedor' => $idProv,
                        'nombre' => $nombreProv,
                        'admin_id' => $adminId
                    ]);
                    $mensajeAccion = 'Proveedor <strong>' . htmlspecialchars($nombreProv) . '</strong> eliminado correctamente.';
                    $tipoMensajeAccion = 'exito';
                } else {
                    $mensajeAccion = 'Error al eliminar el proveedor de la base de datos.';
                    $tipoMensajeAccion = 'error';
                }
                $stmtDel->close();
            }
        }
    }
    }
}
?>
<!DOCTYPE html>
<html lang="es-mx">
<head>
    <!-- Metadatos de codificación y responsividad -->
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestión de Proveedores - StockMaster POS</title>
    <!-- Hojas de estilos del sistema -->
    <?php $archivosCss = ['styles', 'app-enterprise']; include __DIR__ . '/../componentes/cargador_css.php'; ?>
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

        <!-- Área de trabajo de proveedores -->
        <main class="area-trabajo">
            <div class="cintillo"><p>Directorio de Proveedores y Distribuidores Comerciales de StockMaster POS.</p></div>
            <div class="contenido">
                
                <!-- Encabezado con título y botón de nuevo proveedor -->
                <div class="dashboard-header" style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 20px;">
                    <div>
                        <h2>Gestión de Proveedores 🚚</h2>
                        <p>Registro de marcas comerciales, contactos de distribuidores de cuadernos, juguetes y papelería.</p>
                    </div>
                    <div style="display: flex; gap: 10px; align-items: center;">
                        <button type="button" class="btn-primario" data-prov-action="crear" style="display: inline-flex; align-items: center; gap: 8px; padding: 9px 18px; font-size: 13px; font-weight: 700; cursor: pointer;">
                            <i data-lucide="plus-circle" style="width: 16px; height: 16px;"></i> Nuevo Proveedor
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

                <!-- Tabla de proveedores comerciales registrados -->
                <div class="tabla-contenedor">
                    <table class="tabla-enterprise">
                        <thead>
                            <tr>
                                <th>Proveedor</th>
                                <th>Giro / Línea</th>
                                <th>Contacto Directo</th>
                                <th>Teléfono</th>
                                <th>Correo</th>
                                <th>Estado</th>
                                <th style="text-align: center;">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $proveedoresFilas = [];
                            if ($dbConectado) {
                                $resProv = @$conexion->query("SELECT * FROM proveedores ORDER BY id_proveedor ASC");
                                if ($resProv && $resProv->num_rows > 0) {
                                    while ($p = $resProv->fetch_assoc()) {
                                        $proveedoresFilas[] = $p;
                                    }
                                }
                            }

                            if (!empty($proveedoresFilas)):
                                foreach ($proveedoresFilas as $prov):
                                    $estProv = (strtolower($prov['estado'] ?? 'activo') === 'activo');
                            ?>
                                <tr>
                                    <td style="font-weight: 700; color: var(--color-texto);">
                                        <?php echo htmlspecialchars($prov['nombre'] ?? 'Proveedor'); ?>
                                        <?php if (!empty($prov['direccion'])): ?>
                                            <div style="font-size: 11px; color: var(--color-texto-suave); font-weight: normal; margin-top: 3px;">
                                                📍 <?php echo htmlspecialchars($prov['direccion']); ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo htmlspecialchars($prov['giro'] ?? 'Papelería General'); ?></td>
                                    <td><?php echo htmlspecialchars($prov['contacto'] ?? 'N/D'); ?></td>
                                    <td><?php echo htmlspecialchars($prov['telefono'] ?? 'N/D'); ?></td>
                                    <td><?php echo htmlspecialchars($prov['correo'] ?? 'N/D'); ?></td>
                                    <td><span style="color: <?php echo $estProv ? '#10b981' : '#ef4444'; ?>; font-weight: 700;">● <?php echo ucfirst($prov['estado'] ?? 'Activo'); ?></span></td>
                                    <td style="text-align: center; white-space: nowrap;">
                                        <div style="display: flex; gap: 8px; justify-content: center;">
                                            <button type="button" class="btn-tabla-accion"
                                                data-prov-editar="<?php echo htmlspecialchars(json_encode($prov, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8'); ?>">
                                                <i data-lucide="edit-3" style="width: 13px; height: 13px; vertical-align: middle;"></i> Editar
                                            </button>
                                            <button type="button" class="btn-tabla-accion"
                                                style="background-color: rgba(239,68,68,0.12); color: #ef4444; border-color: rgba(239,68,68,0.35);"
                                                data-prov-del-id="<?php echo intval($prov['id_proveedor']); ?>" data-prov-del-nombre="<?php echo htmlspecialchars($prov['nombre'], ENT_QUOTES, 'UTF-8'); ?>">
                                                <i data-lucide="trash-2" style="width: 13px; height: 13px; vertical-align: middle;"></i> Eliminar
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; else: ?>
                                <tr>
                                    <td colspan="7" style="text-align: center; color: var(--color-texto-suave); padding: 32px;">
                                        <i data-lucide="truck" style="width: 36px; height: 36px; margin-bottom: 8px; opacity: 0.4;"></i>
                                        <div><em>No hay proveedores registrados en la base de datos.</em></div>
                                        <div style="margin-top: 8px;">
                                            <button type="button" class="btn-primario" data-prov-action="crear" style="padding: 6px 14px; font-size: 12px;">Registrar Primer Proveedor</button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>

    <!-- Modal Formulario: Crear / Editar Proveedor -->
    <div id="modal-proveedor" style="display:none; position:fixed; inset:0; z-index:9999; background:rgba(0,0,0,0.6); align-items:center; justify-content:center;">
        <div style="background: var(--fondo-tarjeta); border: 1px solid var(--color-borde); border-radius: 14px; padding: 28px 30px; max-width: 520px; width: 92%; box-shadow: 0 24px 60px rgba(0,0,0,0.45); max-height: 90vh; overflow-y: auto;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px; border-bottom: 1px solid var(--color-borde); padding-bottom: 12px;">
                <h3 id="modal-prov-titulo" style="color: var(--color-texto); font-size: 18px; margin: 0; display: flex; align-items: center; gap: 8px;">
                    <i data-lucide="truck" style="width: 20px; height: 20px; color: var(--accent);"></i>
                    <span>Nuevo Proveedor</span>
                </h3>
                <button type="button" data-prov-action="cerrar" style="background: none; border: none; font-size: 22px; cursor: pointer; color: var(--color-texto-suave); line-height: 1;">&times;</button>
            </div>

            <form method="post" action="proveedores.php" id="form-proveedor">
                <?php echo campoTokenCSRF(); ?>
                <input type="hidden" name="action" id="prov-action" value="crear_proveedor">
                <input type="hidden" name="id_proveedor" id="prov-id" value="">

                <div style="display: flex; flex-direction: column; gap: 14px;">
                    <div>
                        <label style="display: block; font-size: 12.5px; font-weight: 700; color: var(--color-texto); margin-bottom: 5px;">Razón Social / Nombre Comercial *</label>
                        <input type="text" name="nombre" id="prov-nombre" required placeholder="Ej. Distribuidora Scribe S.A."
                            style="width: 100%; box-sizing: border-box; padding: 9px 12px; border-radius: 8px; border: 1px solid var(--color-borde); background: var(--fondo-principal); color: var(--color-texto); font-size: 13.5px;">
                    </div>

                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                        <div>
                            <label style="display: block; font-size: 12.5px; font-weight: 700; color: var(--color-texto); margin-bottom: 5px;">Giro / Línea</label>
                            <input type="text" name="giro" id="prov-giro" placeholder="Ej. Cuadernos y Papelería"
                                style="width: 100%; box-sizing: border-box; padding: 9px 12px; border-radius: 8px; border: 1px solid var(--color-borde); background: var(--fondo-principal); color: var(--color-texto); font-size: 13.5px;">
                        </div>
                        <div>
                            <label style="display: block; font-size: 12.5px; font-weight: 700; color: var(--color-texto); margin-bottom: 5px;">Contacto Directo</label>
                            <input type="text" name="contacto" id="prov-contacto" placeholder="Ej. Lic. Fernando Torres"
                                style="width: 100%; box-sizing: border-box; padding: 9px 12px; border-radius: 8px; border: 1px solid var(--color-borde); background: var(--fondo-principal); color: var(--color-texto); font-size: 13.5px;">
                        </div>
                    </div>

                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                        <div>
                            <label style="display: block; font-size: 12.5px; font-weight: 700; color: var(--color-texto); margin-bottom: 5px;">Teléfono de Contacto</label>
                            <input type="text" name="telefono" id="prov-telefono" placeholder="Ej. 55-1234-5678"
                                style="width: 100%; box-sizing: border-box; padding: 9px 12px; border-radius: 8px; border: 1px solid var(--color-borde); background: var(--fondo-principal); color: var(--color-texto); font-size: 13.5px;">
                        </div>
                        <div>
                            <label style="display: block; font-size: 12.5px; font-weight: 700; color: var(--color-texto); margin-bottom: 5px;">Correo Electrónico</label>
                            <input type="email" name="correo" id="prov-correo" placeholder="ventas@proveedor.com"
                                style="width: 100%; box-sizing: border-box; padding: 9px 12px; border-radius: 8px; border: 1px solid var(--color-borde); background: var(--fondo-principal); color: var(--color-texto); font-size: 13.5px;">
                        </div>
                    </div>

                    <div>
                        <label style="display: block; font-size: 12.5px; font-weight: 700; color: var(--color-texto); margin-bottom: 5px;">Dirección / Bodega Comercial</label>
                        <input type="text" name="direccion" id="prov-direccion" placeholder="Calle, Número, Colonia, Ciudad"
                            style="width: 100%; box-sizing: border-box; padding: 9px 12px; border-radius: 8px; border: 1px solid var(--color-borde); background: var(--fondo-principal); color: var(--color-texto); font-size: 13.5px;">
                    </div>

                    <div>
                        <label style="display: block; font-size: 12.5px; font-weight: 700; color: var(--color-texto); margin-bottom: 5px;">Estado Comercial</label>
                        <select name="estado" id="prov-estado"
                            style="width: 100%; box-sizing: border-box; padding: 9px 12px; border-radius: 8px; border: 1px solid var(--color-borde); background: var(--fondo-principal); color: var(--color-texto); font-size: 13.5px;">
                            <option value="activo">Activo (Habilitado para compras y catálogo)</option>
                            <option value="inactivo">Inactivo (Suspendido temporalmente)</option>
                        </select>
                    </div>

                    <div style="display: flex; gap: 10px; justify-content: flex-end; margin-top: 10px;">
                        <button type="button" data-prov-action="cerrar"
                            style="padding: 9px 20px; border-radius: 7px; border: 1px solid var(--color-borde); background: var(--fondo-principal); color: var(--color-texto); font-size: 13px; font-weight: 600; cursor: pointer;">
                            Cancelar
                        </button>
                        <button type="submit" class="btn-primario"
                            style="padding: 9px 22px; border-radius: 7px; font-size: 13px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 6px;">
                            <i data-lucide="check" style="width: 15px; height: 15px;"></i> Guardar Proveedor
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Confirmar Eliminación de Proveedor -->
    <div id="modal-eliminar-prov" style="display:none; position:fixed; inset:0; z-index:9999; background:rgba(0,0,0,0.6); align-items:center; justify-content:center;">
        <div style="background: var(--fondo-tarjeta); border: 1px solid var(--color-borde); border-radius: 14px; padding: 32px 28px; max-width: 430px; width: 90%; box-shadow: 0 24px 60px rgba(0,0,0,0.45); text-align: center;">
            <div style="background: rgba(239,68,68,0.12); border-radius: 50%; width: 60px; height: 60px; display:flex; align-items:center; justify-content:center; margin: 0 auto 16px;">
                <i data-lucide="trash-2" style="width: 28px; height: 28px; color: #ef4444;"></i>
            </div>
            <h3 style="color: var(--color-texto); font-size: 18px; margin-bottom: 8px;">Eliminar Proveedor</h3>
            <p style="color: var(--color-texto-suave); font-size: 14px; margin-bottom: 6px;">Estás a punto de eliminar de forma permanente a:</p>
            <p id="modal-nombre-prov" style="font-weight: 800; color: var(--color-texto); font-size: 15px; margin: 6px 0 16px;"></p>
            <p style="color: #ef4444; font-size: 12px; background: rgba(239,68,68,0.08); border: 1px solid rgba(239,68,68,0.2); border-radius: 6px; padding: 8px 12px; margin-bottom: 22px;">
                &#9888; Si el proveedor tiene artículos asignados en el catálogo, la base de datos bloqueará la operación para no corromper el inventario.
            </p>
            <form method="post" action="proveedores.php" id="form-eliminar-prov">
                <?php echo campoTokenCSRF(); ?>
                <input type="hidden" name="action" value="eliminar_proveedor">
                <input type="hidden" name="id_proveedor" id="modal-id-prov" value="">
                <div style="display: flex; gap: 10px; justify-content: center;">
                    <button type="button" data-prov-action="cerrar-del"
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

        function abrirModalCrear() {
            document.getElementById('prov-action').value = 'crear_proveedor';
            document.getElementById('prov-id').value = '';
            document.getElementById('prov-nombre').value = '';
            document.getElementById('prov-giro').value = '';
            document.getElementById('prov-contacto').value = '';
            document.getElementById('prov-telefono').value = '';
            document.getElementById('prov-correo').value = '';
            document.getElementById('prov-direccion').value = '';
            document.getElementById('prov-estado').value = 'activo';
            document.getElementById('modal-prov-titulo').querySelector('span').textContent = 'Nuevo Proveedor';
            document.getElementById('modal-proveedor').style.display = 'flex';
            if (typeof lucide !== 'undefined') lucide.createIcons();
        }

        function abrirModalEditar(p) {
            document.getElementById('prov-action').value = 'editar_proveedor';
            document.getElementById('prov-id').value = p.id_proveedor || '';
            document.getElementById('prov-nombre').value = p.nombre || '';
            document.getElementById('prov-giro').value = p.giro || '';
            document.getElementById('prov-contacto').value = p.contacto || '';
            document.getElementById('prov-telefono').value = p.telefono || '';
            document.getElementById('prov-correo').value = p.correo || '';
            document.getElementById('prov-direccion').value = p.direccion || '';
            document.getElementById('prov-estado').value = (p.estado && p.estado.toLowerCase() === 'inactivo') ? 'inactivo' : 'activo';
            document.getElementById('modal-prov-titulo').querySelector('span').textContent = 'Editar Proveedor #' + p.id_proveedor;
            document.getElementById('modal-proveedor').style.display = 'flex';
            if (typeof lucide !== 'undefined') lucide.createIcons();
        }

        function cerrarModalProveedor() {
            document.getElementById('modal-proveedor').style.display = 'none';
        }

        document.addEventListener('click', (e) => {
            const btnAct = e.target.closest('[data-prov-action]');
            if (btnAct) {
                const a = btnAct.dataset.provAction;
                if (a === 'crear') abrirModalCrear();
                else if (a === 'cerrar') cerrarModalProveedor();
                else if (a === 'cerrar-del') cerrarModalEliminar();
                return;
            }
            const btnEd = e.target.closest('[data-prov-editar]');
            if (btnEd) {
                try { abrirModalEditar(JSON.parse(btnEd.dataset.provEditar || '{}')); } catch (err) {}
                return;
            }
            const btnDel = e.target.closest('[data-prov-del-id]');
            if (btnDel) {
                confirmarEliminar(parseInt(btnDel.dataset.provDelId || '0', 10), btnDel.dataset.provDelNombre || '');
            }
        });

        function confirmarEliminar(id, nombre) {
            document.getElementById('modal-id-prov').value = id;
            document.getElementById('modal-nombre-prov').textContent = nombre;
            document.getElementById('modal-eliminar-prov').style.display = 'flex';
            if (typeof lucide !== 'undefined') lucide.createIcons();
        }

        function cerrarModalEliminar() {
            document.getElementById('modal-eliminar-prov').style.display = 'none';
        }

        // Cierre al pulsar tecla Escape
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                cerrarModalProveedor();
                cerrarModalEliminar();
            }
        });

        // Cierre al pulsar fuera de las cajas modales
        document.getElementById('modal-proveedor').addEventListener('click', function(e) {
            if (e.target === this) cerrarModalProveedor();
        });
        document.getElementById('modal-eliminar-prov').addEventListener('click', function(e) {
            if (e.target === this) cerrarModalEliminar();
        });
    </script>
</body>
</html>
