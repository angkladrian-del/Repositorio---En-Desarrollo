<?php
// Inventario/customer_accounts.php - Registro de Clientes Compradores de StockMaster POS.
// ACCESO EXCLUSIVO: Solo Administradores del Sistema.

// Paso 1: Iniciar o reanudar sesión PHP de forma segura
require_once __DIR__ . '/../auth/seguridad.php';
iniciarSesionSegura();
aplicarCabecerasAntiCacheDinamico();

// Paso 2: Conectar a la base de datos MySQL y revalidar privilegios
$dbConectado = false;
$mensajeDb = "";
if (file_exists('../auth/conexion.php')) {
    include '../auth/conexion.php';
    if (isset($conexion) && !$conexion->connect_error) {
        $dbConectado = true;
        $mensajeDb = "Conectado a MySQL (" . $nombre_bd . ")";
    } else {
        $mensajeDb = "Error de conexión a BD";
    }
}
exigirAccesoAdmin($dbConectado ? $conexion : null, false, '../index.php', true);

// Paso 4: Procesar eliminación de cliente (POST con acción eliminar)
$mensajeAccion = '';
$tipoMensajeAccion = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'eliminar_cliente') {
    require_once __DIR__ . '/../logs/logger.php';

    validarFetchMetadataSegura(false);
    if (!validarTokenCSRF($_POST['csrf_token'] ?? '')) {
        $mensajeAccion = 'Acción bloqueada: Token de seguridad CSRF no válido o expirado.';
        $tipoMensajeAccion = 'error';
        if (class_exists('StockMasterLogger')) {
            StockMasterLogger::admin('Seguridad Clientes', 'Intento de eliminación de cliente sin token CSRF válido', [
                'ip' => $_SERVER['REMOTE_ADDR'] ?? 'desconocida',
                'id_objetivo' => $_POST['id_usuario'] ?? 0
            ]);
        }
    } else {
        $idEliminar = intval($_POST['id_usuario'] ?? 0);
        $idAdmin    = intval($_SESSION['usuario']['id'] ?? 0);

        if ($idEliminar <= 0) {
            $mensajeAccion = 'ID de cliente no válido.';
            $tipoMensajeAccion = 'error';
        } elseif ($idEliminar === $idAdmin) {
            $mensajeAccion = 'No puedes eliminar tu propia cuenta de administrador.';
            $tipoMensajeAccion = 'error';
        } elseif ($dbConectado) {
        // Obtener datos del cliente antes de borrar para el log (protegiendo cualquier rol privilegiado)
        $stmtCheck = $conexion->prepare("SELECT nombre, correo, rol FROM usuarios WHERE id_usuario = ? AND LOWER(rol) NOT IN ('admin', 'root', 'superadmin', 'super_admin')");
        $stmtCheck->bind_param('i', $idEliminar);
        $stmtCheck->execute();
        $resCheck = $stmtCheck->get_result();

        if ($resCheck && $resCheck->num_rows === 1) {
            $clienteData = $resCheck->fetch_assoc();
            $stmtCheck->close();

            $stmtDel = $conexion->prepare('DELETE FROM usuarios WHERE id_usuario = ?');
            $stmtDel->bind_param('i', $idEliminar);
            if ($stmtDel->execute()) {
                StockMasterLogger::user('Gestión de Clientes', 'Cliente eliminado por administrador', [
                    'id_eliminado' => $idEliminar,
                    'correo'       => $clienteData['correo'],
                    'nombre'       => $clienteData['nombre'],
                    'admin_id'     => $idAdmin
                ]);
                $mensajeAccion = 'Cliente <strong>' . htmlspecialchars($clienteData['nombre']) . '</strong> (' . htmlspecialchars($clienteData['correo']) . ') eliminado correctamente.';
                $tipoMensajeAccion = 'exito';
            } else {
                $mensajeAccion = 'Error al eliminar el cliente de la base de datos.';
                $tipoMensajeAccion = 'error';
            }
            $stmtDel->close();
        } else {
            if (isset($stmtCheck)) $stmtCheck->close();
            $mensajeAccion = 'El cliente no existe o es un administrador; operación cancelada.';
            $tipoMensajeAccion = 'error';
        }
    } else {
        $mensajeAccion = 'Sin conexión a base de datos.';
        $tipoMensajeAccion = 'error';
    }
    }
}
?>
<!DOCTYPE html>
<html lang="es-mx">
<head>
    <!-- Metadatos de codificación y visualización responsiva -->
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Clientes Registrados - StockMaster POS</title>
    <!-- Hojas de estilo del sistema -->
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

        <!-- Área de trabajo de clientes -->
        <main class="area-trabajo">
            <div class="cintillo"><p>Directorio General de Clientes Registrados en StockMaster POS.</p></div>
            <div class="contenido">
                
                <!-- Encabezado con botón de exportación a Excel e indicador de BD -->
                <div class="dashboard-header" style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 20px;">
                    <div>
                        <h2>Directorio de Clientes Registrados</h2>
                        <p>Consulta y administración del padrón de usuarios y clientes frecuentes.</p>
                    </div>
                    <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
                        <!-- Acceso al Directorio WhatsApp y Encargos -->
                        <a href="directorio.php" class="btn-primario" style="display: inline-flex; align-items: center; gap: 8px; text-decoration: none; padding: 8px 16px; font-size: 13px; font-weight: 700; background-color: #25D366; border-color: #25D366; color: #ffffff !important;">
                            <i data-lucide="phone-call" style="width: 16px; height: 16px;"></i> Directorio WhatsApp & Encargos
                        </a>

                        <!-- Enlace para exportar listado de usuarios a Excel -->
                        <a href="../procesos/exportar_usuarios_excel.php" class="btn-primario" style="display: inline-flex; align-items: center; gap: 8px; text-decoration: none; padding: 8px 16px; font-size: 13px; font-weight: 700; background-color: #10b981; border-color: #10b981; color: #ffffff !important;">
                            <i data-lucide="file-spreadsheet" style="width: 16px; height: 16px;"></i> Exportar Usuarios a Excel (.xls)
                        </a>
                    </div>
                </div>

                <!-- Mensaje de resultado de acción (eliminación) -->
                <?php if (!empty($mensajeAccion)): ?>
                <div style="display: flex; align-items: center; gap: 10px; padding: 12px 16px; border-radius: 8px; margin-bottom: 18px; font-size: 13.5px;
                     background-color: <?php echo $tipoMensajeAccion === 'exito' ? 'rgba(16,185,129,0.12)' : 'rgba(239,68,68,0.12)'; ?>;
                     border: 1px solid <?php echo $tipoMensajeAccion === 'exito' ? 'rgba(16,185,129,0.35)' : 'rgba(239,68,68,0.35)'; ?>;
                     color: <?php echo $tipoMensajeAccion === 'exito' ? '#065f46' : '#991b1b'; ?>;">
                    <i data-lucide="<?php echo $tipoMensajeAccion === 'exito' ? 'check-circle-2' : 'alert-circle'; ?>" style="width: 18px; height: 18px; flex-shrink: 0;"></i>
                    <span><?php echo $mensajeAccion; ?></span>
                </div>
                <?php endif; ?>

                <!-- Tabla de clientes compradores registrados -->
                <div class="tabla-contenedor">
                    <table class="tabla-enterprise">
                        <thead>
                            <tr>
                                <th>Cliente</th>
                                <th>Correo Electrónico</th>
                                <th>Tipo de Cuenta</th>
                                <th>Estado</th>
                                <th style="text-align: center;">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $clientesLista = [];
                            if ($dbConectado) {
                                // Consultar únicamente clientes (excluyendo todos los roles administrativos)
                                $sqlCli = "SELECT id_usuario, nombre, apellido, correo, rol FROM usuarios WHERE LOWER(rol) NOT IN ('admin', 'root', 'superadmin', 'super_admin') ORDER BY id_usuario ASC";
                                $resCli = @$conexion->query($sqlCli);
                                if ($resCli && $resCli->num_rows > 0) {
                                    while ($uc = $resCli->fetch_assoc()) {
                                        $clientesLista[] = $uc;
                                    }
                                }
                            }

                            if (!empty($clientesLista)):
                                foreach ($clientesLista as $uCli):
                                    $nombComp = trim(($uCli['nombre'] ?? '') . ' ' . ($uCli['apellido'] ?? ''));
                                    if (empty($nombComp)) $nombComp = 'Cliente Comprador';
                            ?>
                                <tr id="fila-cliente-<?php echo intval($uCli['id_usuario']); ?>">
                                    <td style="font-weight: 700; color: var(--color-texto);"><?php echo htmlspecialchars($nombComp); ?></td>
                                    <td><?php echo htmlspecialchars($uCli['correo']); ?></td>
                                    <td><span style="background-color: rgba(16, 185, 129, 0.15); color: #10b981; padding: 3px 10px; border-radius: 10px; font-size: 11px; font-weight: 700;">CLIENTE</span></td>
                                    <td><span class="badge-status" style="color: #10b981;">Activo</span></td>
                                    <td style="text-align: center; display: flex; gap: 8px; justify-content: center; flex-wrap: wrap;">
                                        <button type="button" class="btn-tabla-accion">Historial Compras</button>
                                        <button type="button" class="btn-tabla-accion"
                                            style="background-color: rgba(239,68,68,0.12); color: #ef4444; border-color: rgba(239,68,68,0.35);"
                                            data-del-id="<?php echo intval($uCli['id_usuario']); ?>"
                                            data-del-nombre="<?php echo htmlspecialchars($nombComp, ENT_QUOTES, 'UTF-8'); ?>"
                                            data-del-correo="<?php echo htmlspecialchars($uCli['correo'], ENT_QUOTES, 'UTF-8'); ?>">
                                            <i data-lucide="trash-2" style="width: 13px; height: 13px; vertical-align: middle;"></i> Eliminar
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; else: ?>
                                <tr>
                                    <td colspan="5" style="text-align: center; color: var(--color-texto-suave); padding: 32px 16px;">
                                        <i data-lucide="users" style="width: 32px; height: 32px; opacity: 0.5; margin: 0 auto 8px; display: block;"></i>
                                        No hay clientes compradores registrados en la base de datos.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>
    
    <!-- Modal de confirmación de eliminación de cliente -->
    <div id="modal-eliminar" style="display:none; position:fixed; inset:0; z-index:9999; background:rgba(0,0,0,0.6); align-items:center; justify-content:center;">
        <div style="background: var(--fondo-tarjeta); border: 1px solid var(--color-borde); border-radius: 14px; padding: 32px 28px; max-width: 420px; width: 90%; box-shadow: 0 24px 60px rgba(0,0,0,0.45); text-align: center;">
            <div style="background: rgba(239,68,68,0.12); border-radius: 50%; width: 60px; height: 60px; display:flex; align-items:center; justify-content:center; margin: 0 auto 16px;">
                <i data-lucide="trash-2" style="width: 28px; height: 28px; color: #ef4444;"></i>
            </div>
            <h3 style="color: var(--color-texto); font-size: 18px; margin-bottom: 8px;">Eliminar Cliente</h3>
            <p style="color: var(--color-texto-suave); font-size: 14px; margin-bottom: 6px;">Estás a punto de eliminar permanentemente a:</p>
            <p id="modal-nombre-cliente" style="font-weight: 800; color: var(--color-texto); font-size: 15px; margin: 6px 0 2px;"></p>
            <p id="modal-correo-cliente" style="color: var(--color-texto-suave); font-size: 13px; margin-bottom: 16px;"></p>
            <p style="color: #ef4444; font-size: 12px; background: rgba(239,68,68,0.08); border: 1px solid rgba(239,68,68,0.2); border-radius: 6px; padding: 8px 12px; margin-bottom: 22px;">
                &#9888; Esta acción es permanente y no se puede deshacer.
            </p>
            <form method="post" action="customer_accounts.php" id="form-eliminar-cliente">
                <?php echo campoTokenCSRF(); ?>
                <input type="hidden" name="action" value="eliminar_cliente">
                <input type="hidden" name="id_usuario" id="modal-id-usuario" value="">
                <div style="display: flex; gap: 10px; justify-content: center;">
                    <button type="button" data-close-cli-modal="1"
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

    <script <?php echo function_exists('atributoNonceCSP') ? atributoNonceCSP() : ''; ?>>
        // Inicializar íconos Lucide
        if (typeof lucide !== 'undefined') lucide.createIcons();

        // Muestra el modal con los datos del cliente a eliminar
        function confirmarEliminar(id, nombre, correo) {
            document.getElementById('modal-id-usuario').value = id;
            document.getElementById('modal-nombre-cliente').textContent = nombre;
            document.getElementById('modal-correo-cliente').textContent = correo;
            const modal = document.getElementById('modal-eliminar');
            modal.style.display = 'flex';
        }

        // Cierra el modal sin realizar ninguna acción
        function cerrarModal() {
            document.getElementById('modal-eliminar').style.display = 'none';
        }

        // Cerrar modal al hacer clic en el fondo oscuro
        document.getElementById('modal-eliminar').addEventListener('click', function(e) {
            if (e.target === this) cerrarModal();
        });

        document.addEventListener('click', function(e) {
            const btnDel = e.target.closest('[data-del-id]');
            if (btnDel) {
                confirmarEliminar(btnDel.dataset.delId, btnDel.dataset.delNombre || '', btnDel.dataset.delCorreo || '');
                return;
            }
            if (e.target.closest('[data-close-cli-modal="1"]')) {
                cerrarModal();
            }
        });
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') cerrarModal();
        });
    </script>
</body>
</html>
