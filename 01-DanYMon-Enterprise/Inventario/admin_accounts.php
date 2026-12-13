<?php
// Inventario/admin_accounts.php - Gestión de Cuentas Administrativas, Super Usuarios y Directorio de Permisos.
// ACCESO EXCLUSIVO: Administradores y Super Usuarios (Root) del Sistema StockMaster POS.

require_once __DIR__ . '/../auth/seguridad.php';
iniciarSesionSegura();
aplicarCabecerasAntiCacheDinamico();

// Validación de privilegios administrativos
$esAdmin = (isset($_SESSION['usuario']) && in_array(strtolower($_SESSION['usuario']['rol'] ?? ''), ['admin', 'root']));
if (!$esAdmin) {
    header('Location: ../index.php');
    exit;
}

$idActual  = intval($_SESSION['usuario']['id'] ?? 0);
$rolActual = strtolower($_SESSION['usuario']['rol'] ?? 'standar');
$esRoot    = ($rolActual === 'root');

// Conectar a la base de datos MySQL
$dbConectado = false;
$mensajeDb   = "";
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

// Procesar acciones POST (Cambio de rol de usuario)
$alertaMensaje = '';
$alertaTipo    = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $dbConectado) {
    if (!validarTokenCSRF($_POST['csrf_token'] ?? '')) {
        $alertaMensaje = '❌ Acción bloqueada por token de seguridad CSRF no válido o expirado.';
        $alertaTipo    = 'error';
    } else {
        $accion   = $_POST['accion']     ?? '';
        $idTarget = intval($_POST['id_usuario'] ?? 0);

        if ($accion === 'cambiar_rol' && $idTarget > 0) {
            $nuevoRol = strtolower(trim($_POST['nuevo_rol'] ?? ''));
            $rolesPermitidos = ['root', 'admin', 'standar'];

        // Consultar datos actuales del usuario a modificar
        $stmtObj = $conexion->prepare("SELECT id_usuario, nombre, apellido, correo, rol FROM usuarios WHERE id_usuario = ?");
        $stmtObj->bind_param("i", $idTarget);
        $stmtObj->execute();
        $resObj = $stmtObj->get_result();
        $targetUser = $resObj ? $resObj->fetch_assoc() : null;
        $stmtObj->close();

        if (!$targetUser) {
            $alertaMensaje = '❌ El usuario seleccionado no existe en el sistema.';
            $alertaTipo    = 'error';
        } elseif (!in_array($nuevoRol, $rolesPermitidos)) {
            $alertaMensaje = '❌ Rol especificado no válido.';
            $alertaTipo    = 'error';
        } elseif ($idTarget === $idActual && $nuevoRol !== strtolower($targetUser['rol'])) {
            $alertaMensaje = '⚠️ No puedes degradar tu propia cuenta mientras estás en sesión activa para proteger el acceso administrativo.';
            $alertaTipo    = 'warning';
        } elseif (strtolower($targetUser['rol']) === 'root' && !$esRoot) {
            $alertaMensaje = '⛔ Solo un Super Usuario (Root) puede modificar permisos de otra cuenta con rango Root.';
            $alertaTipo    = 'error';
        } elseif ($nuevoRol === 'root' && !$esRoot) {
            $alertaMensaje = '⛔ Solo un Super Usuario (Root) tiene la jerarquía necesaria para promover usuarios a Super Usuario (Root).';
            $alertaTipo    = 'error';
        } else {
            // 1. Actualizar en la conexión activa principal
            $stmt = $conexion->prepare("UPDATE usuarios SET rol = ? WHERE id_usuario = ?");
            $stmt->bind_param("si", $nuevoRol, $idTarget);
            $updateOk = $stmt->execute();
            $stmt->close();

            if ($updateOk) {
                // Si la sesión activa fue la que cambió de rol, refrescarla
                if ($idTarget === $idActual) {
                    $_SESSION['usuario']['rol'] = $nuevoRol;
                }

                // 2. Propagación bidireccional automática (Nube <-> Servidor Local)
                try {
                    require_once __DIR__ . '/../respaldos/sync_engine.php';
                    $syncEng = new SyncEngine();

                    // Sincronizar en Local
                    $cxLocal = $syncEng->getConnection('local');
                    if ($cxLocal) {
                        $stL = $cxLocal->prepare("UPDATE usuarios SET rol = ? WHERE id_usuario = ? OR correo = ?");
                        if ($stL) {
                            $stL->bind_param("sis", $nuevoRol, $idTarget, $targetUser['correo']);
                            $stL->execute();
                            $stL->close();
                        }
                        $cxLocal->close();
                    }

                    // Sincronizar en Nube (Cloud)
                    $cxCloud = $syncEng->getConnection('cloud');
                    if ($cxCloud) {
                        $stC = $cxCloud->prepare("UPDATE usuarios SET rol = ? WHERE id_usuario = ? OR correo = ?");
                        if ($stC) {
                            $stC->bind_param("sis", $nuevoRol, $idTarget, $targetUser['correo']);
                            $stC->execute();
                            $stC->close();
                        }
                        $cxCloud->close();
                    }
                } catch (Throwable $th) {
                    // Mantener éxito aunque una base esté temporalmente fuera de línea
                }

                // 3. Registrar auditoría en logs
                require_once __DIR__ . '/../logs/logger.php';
                StockMasterLogger::admin('Gestión de Usuarios', "Rol modificado: {$targetUser['nombre']} ({$targetUser['correo']}) -> {$nuevoRol}", [
                    'id_usuario'     => $idTarget,
                    'correo'         => $targetUser['correo'],
                    'rol_anterior'   => $targetUser['rol'],
                    'rol_nuevo'      => $nuevoRol,
                    'modificado_por' => $_SESSION['usuario']['nombre'] ?? 'Administrador'
                ]);

                $rolNombres = [
                    'root'    => '👑 Super Usuario (Root)',
                    'admin'   => '🛡️ Administrador',
                    'standar' => '👤 Cliente Estándar'
                ];
                $nombreCompleto = trim(($targetUser['nombre'] ?? '') . ' ' . ($targetUser['apellido'] ?? ''));
                $alertaMensaje = "✅ Rol de <strong>" . htmlspecialchars($nombreCompleto) . "</strong> actualizado exitosamente a <strong>" . ($rolNombres[$nuevoRol] ?? $nuevoRol) . "</strong>.";
                $alertaTipo    = 'success';
            } else {
                if (class_exists('StockMasterLogger')) {
                    StockMasterLogger::admin('Gestión de Usuarios', 'Error SQL al modificar rol de usuario', ['error' => $conexion->error]);
                }
                $alertaMensaje = '❌ Error al actualizar el rol en la base de datos. Operación cancelada por seguridad.';
                $alertaTipo    = 'error';
            }
        }
    }
}
}

// Cargar listas de usuarios
$adminsLista = [];
$todosUsuarios = [];

if ($dbConectado) {
    // 1. Administradores y Super Usuarios
    $sqlAdm = "SELECT id_usuario, nombre, apellido, correo, rol FROM usuarios WHERE LOWER(rol) IN ('admin', 'root') ORDER BY CASE WHEN LOWER(rol) = 'root' THEN 1 ELSE 2 END, id_usuario ASC";
    $resAdm = @$conexion->query($sqlAdm);
    if ($resAdm && $resAdm->num_rows > 0) {
        while ($ua = $resAdm->fetch_assoc()) {
            $adminsLista[] = $ua;
        }
    }

    // 2. Directorio Completo de Usuarios Registrados
    $sqlTodos = "SELECT id_usuario, nombre, apellido, correo, rol FROM usuarios ORDER BY id_usuario ASC";
    $resTodos = @$conexion->query($sqlTodos);
    if ($resTodos && $resTodos->num_rows > 0) {
        while ($ut = $resTodos->fetch_assoc()) {
            $todosUsuarios[] = $ut;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es-mx">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cuentas Administrativas y Roles - StockMaster POS</title>
    <?php $archivosCss = ['styles', 'app-enterprise', 'admin-accounts']; include __DIR__ . '/../componentes/cargador_css.php'; ?>
    <script src="../js/vendor/lucide.min.js?v=0.469.0" integrity="sha384-hJnF5AwidE18GSWTAGHv3ByzzvfNZ1Tcx5y1UUV3WkauuMCEzBJBMSwSt/PUPXnM"></script>
    <script src="../js/app-header.js?v=<?php echo defined('STOCKMASTER_APP_VERSION') ? STOCKMASTER_APP_VERSION : '3.0.0'; ?>"></script>
</head>
<body>
    <?php include __DIR__ . '/../componentes/cabecera.php'; ?>
    
    <div class="layout-inferior">
        <?php include __DIR__ . '/../componentes/sidebar.php'; ?>

        <main class="area-trabajo">
            <div class="cintillo">
                <p>Gestión de Cuentas, Privilegios de Super Usuario (Root) y Asignación de Permisos.</p>
            </div>
            
            <div class="contenido">
                
                <?php if ($alertaMensaje): ?>
                <div style="padding: 14px 20px; border-radius: 10px; margin-bottom: 22px; font-size: 14px; font-weight: 600;
                    background: <?php echo $alertaTipo === 'success' ? 'rgba(16,185,129,0.15)' : ($alertaTipo === 'warning' ? 'rgba(245,158,11,0.15)' : 'rgba(239,68,68,0.15)'); ?>;
                    color: <?php echo $alertaTipo === 'success' ? '#10b981' : ($alertaTipo === 'warning' ? '#f59e0b' : '#ef4444'); ?>;
                    border: 1px solid currentColor;">
                    <?php echo $alertaMensaje; ?>
                </div>
                <?php endif; ?>

                <!-- Encabezado de página -->
                <div class="dashboard-header" style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 24px; flex-wrap: wrap; gap: 14px;">
                    <div>
                        <h2>Cuentas Administrativas y Roles 🛡️</h2>
                        <p style="color: var(--color-texto-suave); font-weight: 500; margin-top: 4px;">Control de acceso institucional para Super Usuarios, Administradores y promoción de nuevos empleados.</p>
                    </div>
                    <div style="display: flex; gap: 12px; align-items: center; flex-wrap: wrap;">
                        <div class="perfil-activo-pill <?php echo $esRoot ? 'perfil-activo-root' : 'perfil-activo-admin'; ?>">
                            <?php if ($esRoot): ?>
                                <i data-lucide="crown" style="width: 16px; height: 16px; color: #d8b4fe;"></i>
                                <span>Perfil Activo: ROOT (Super Administrador)</span>
                            <?php else: ?>
                                <i data-lucide="shield" style="width: 16px; height: 16px; color: var(--accent);"></i>
                                <span>Perfil Activo: Administrador</span>
                            <?php endif; ?>
                        </div>
                        <a href="../procesos/exportar_usuarios_excel.php" class="btn-primario" style="display: inline-flex; align-items: center; gap: 8px; text-decoration: none; padding: 9px 18px; font-size: 13px; font-weight: 700; background-color: #10b981; border-color: #10b981; color: #ffffff !important; border-radius: 8px;">
                            <i data-lucide="file-spreadsheet" style="width: 16px; height: 16px;"></i> Exportar a Excel (.xls)
                        </a>
                    </div>
                </div>

                <!-- SECCIÓN 1: Tabla de Administradores y Super Usuarios Activos -->
                <div style="margin-bottom: 12px; display: flex; align-items: center; justify-content: space-between;">
                    <h3 style="font-size: 16px; color: var(--color-texto); display: flex; align-items: center; gap: 8px;">
                        <i data-lucide="shield-check" style="width: 18px; height: 18px; color: var(--accent);"></i>
                        Personal con Acceso Administrativo Activo
                    </h3>
                    <span style="font-size: 12px; color: var(--color-texto-suave); font-weight: 600;">
                        Total Autorizados: <?php echo count($adminsLista); ?>
                    </span>
                </div>

                <div class="tabla-contenedor">
                    <table class="tabla-enterprise">
                        <thead>
                            <tr>
                                <th>Usuario</th>
                                <th>Correo</th>
                                <th>Rol Asignado</th>
                                <th>Último Acceso</th>
                                <th style="text-align: center;">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            if (!empty($adminsLista)):
                                foreach ($adminsLista as $uAdm):
                                    $nombComp = trim(($uAdm['nombre'] ?? '') . ' ' . ($uAdm['apellido'] ?? ''));
                                    if (empty($nombComp)) $nombComp = 'Usuario Administrativo';
                                    $esSesionActual = (isset($_SESSION['usuario']) && $_SESSION['usuario']['id'] == $uAdm['id_usuario']);
                                    $rolFmt = strtolower($uAdm['rol'] ?? 'admin');
                            ?>
                                <tr>
                                    <td style="font-weight: 700; color: var(--color-texto);">
                                        <div style="display: flex; align-items: center; gap: 8px;">
                                            <?php if ($rolFmt === 'root'): ?>
                                                <i data-lucide="crown" style="width: 15px; height: 15px; color: #c084fc;"></i>
                                            <?php else: ?>
                                                <i data-lucide="user-check" style="width: 15px; height: 15px; color: var(--accent);"></i>
                                            <?php endif; ?>
                                            <span><?php echo htmlspecialchars($nombComp); ?></span>
                                        </div>
                                    </td>
                                    <td><?php echo htmlspecialchars($uAdm['correo']); ?></td>
                                    <td>
                                        <?php if ($rolFmt === 'root'): ?>
                                            <span class="badge-rol badge-rol-root"><i data-lucide="crown" style="width: 12px; height: 12px;"></i> ROOT / SUPER ADMINISTRADOR</span>
                                        <?php else: ?>
                                            <span class="badge-rol badge-rol-admin"><i data-lucide="shield" style="width: 12px; height: 12px;"></i> ADMIN</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="font-size: 12px; color: var(--color-texto-suave);">
                                        <?php echo $esSesionActual ? '<span style="color:#10b981; font-weight:700;">● Hoy (Sesión Activa)</span>' : 'Registrado en BD'; ?>
                                    </td>
                                    <td style="text-align: center;">
                                        <?php if ($esSesionActual): ?>
                                            <span style="font-size: 12px; color: var(--color-texto-suave); font-style: italic;">Sesión propia</span>
                                        <?php elseif ($rolFmt === 'root' && !$esRoot): ?>
                                            <span style="font-size: 12px; color: #a855f7; font-weight: 700;">👑 Protegido</span>
                                        <?php else: ?>
                                            <button type="button" class="btn-tabla-accion btn-editar-permisos"
                                                data-id="<?php echo $uAdm['id_usuario']; ?>"
                                                data-nombre="<?php echo htmlspecialchars($nombComp); ?>"
                                                data-correo="<?php echo htmlspecialchars($uAdm['correo']); ?>"
                                                data-rol="<?php echo htmlspecialchars($rolFmt); ?>">
                                                Editar Permisos
                                            </button>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; else: ?>
                                <tr>
                                    <td colspan="5" style="text-align: center; color: var(--color-texto-suave); padding: 20px;">No se encontraron administradores registrados en la base de datos.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- SECCIÓN 2: Directorio General de Usuarios y Búsqueda para Promoción -->
                <div class="seccion-directorio-card">
                    <div class="directorio-header">
                        <div>
                            <h3 style="font-size: 17px; color: var(--color-texto); display: flex; align-items: center; gap: 8px;">
                                <i data-lucide="users" style="width: 20px; height: 20px; color: var(--accent);"></i>
                                Directorio General de Usuarios Registrados
                            </h3>
                            <p style="color: var(--color-texto-suave); font-size: 13px; margin-top: 4px;">
                                Busca a cualquier nuevo empleado o cliente registrado para promoverlo a Administrador o Super Usuario.
                            </p>
                        </div>
                        
                        <div class="chips-filtros">
                            <button type="button" class="chip-filtro activo" data-pill-rol="todos">Todos (<span id="pill-count-todos"><?php echo count($todosUsuarios); ?></span>)</button>
                            <button type="button" class="chip-filtro" data-pill-rol="standar">Clientes Estándar</button>
                            <button type="button" class="chip-filtro" data-pill-rol="admin">Admins</button>
                            <button type="button" class="chip-filtro" data-pill-rol="root">Roots</button>
                        </div>
                    </div>

                    <!-- Barra de Búsqueda Interactiva -->
                    <div style="margin-bottom: 20px;">
                        <div class="busqueda-directorio-wrapper">
                            <i data-lucide="search" style="width: 18px; height: 18px;"></i>
                            <input type="text" id="input-busqueda-usuarios" class="input-busqueda-directorio"
                                placeholder="🔍 Buscar por nombre, apellido, correo o ID de usuario...">
                        </div>
                    </div>

                    <!-- Tabla del Directorio General -->
                    <div class="tabla-contenedor" style="max-height: 480px; overflow-y: auto;">
                        <table class="tabla-enterprise" id="tabla-directorio-usuarios">
                            <thead>
                                <tr>
                                    <th style="width: 60px;">ID</th>
                                    <th>Usuario</th>
                                    <th>Correo Electrónico</th>
                                    <th>Rol en el Sistema</th>
                                    <th style="text-align: center;">Asignación de Permisos</th>
                                </tr>
                            </thead>
                            <tbody id="tbody-directorio-usuarios">
                                <?php 
                                if (!empty($todosUsuarios)):
                                    foreach ($todosUsuarios as $u):
                                        $nombComp = trim(($u['nombre'] ?? '') . ' ' . ($u['apellido'] ?? ''));
                                        if (empty($nombComp)) $nombComp = 'Usuario Sin Nombre';
                                        $esSesionActual = (isset($_SESSION['usuario']) && $_SESSION['usuario']['id'] == $u['id_usuario']);
                                        $uRol = strtolower($u['rol'] ?? 'standar');
                                ?>
                                    <tr class="fila-usuario-directorio" 
                                        data-id="<?php echo $u['id_usuario']; ?>"
                                        data-nombre="<?php echo strtolower(htmlspecialchars($nombComp)); ?>"
                                        data-correo="<?php echo strtolower(htmlspecialchars($u['correo'])); ?>"
                                        data-rol="<?php echo $uRol; ?>">
                                        <td style="font-weight: 700; color: var(--color-texto-suave);">#<?php echo $u['id_usuario']; ?></td>
                                        <td style="font-weight: 700; color: var(--color-texto);">
                                            <?php echo htmlspecialchars($nombComp); ?>
                                            <?php if ($esSesionActual): ?>
                                                <span style="font-size: 11px; color: #10b981; font-weight: 600; margin-left: 6px;">(Tú)</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($u['correo']); ?></td>
                                        <td>
                                            <?php if ($uRol === 'root'): ?>
                                                <span class="badge-rol badge-rol-root"><i data-lucide="crown" style="width: 12px; height: 12px;"></i> SUPER ADMIN (ROOT)</span>
                                            <?php elseif ($uRol === 'admin'): ?>
                                                <span class="badge-rol badge-rol-admin"><i data-lucide="shield" style="width: 12px; height: 12px;"></i> ADMIN</span>
                                            <?php else: ?>
                                                <span class="badge-rol badge-rol-standar"><i data-lucide="user" style="width: 12px; height: 12px;"></i> CLIENTE ESTÁNDAR</span>
                                            <?php endif; ?>
                                        </td>
                                        <td style="text-align: center;">
                                            <?php if ($esSesionActual): ?>
                                                <span style="font-size: 12px; color: var(--color-texto-suave); font-style: italic;">Sesión propia</span>
                                            <?php elseif ($uRol === 'root' && !$esRoot): ?>
                                                <span style="font-size: 12px; color: #a855f7; font-weight: 700;">👑 Protegido</span>
                                            <?php else: ?>
                                                <button type="button" class="btn-tabla-accion btn-editar-permisos"
                                                    data-id="<?php echo $u['id_usuario']; ?>"
                                                    data-nombre="<?php echo htmlspecialchars($nombComp); ?>"
                                                    data-correo="<?php echo htmlspecialchars($u['correo']); ?>"
                                                    data-rol="<?php echo htmlspecialchars($uRol); ?>"
                                                    style="background: rgba(204, 255, 0, 0.15); border-color: rgba(204, 255, 0, 0.3); color: var(--accent); font-weight: 700;">
                                                    <i data-lucide="user-cog" style="width: 14px; height: 14px; vertical-align: -2px;"></i> Modificar Rol
                                                </button>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; else: ?>
                                    <tr>
                                        <td colspan="5" style="text-align: center; color: var(--color-texto-suave); padding: 24px;">No hay usuarios registrados en la base de datos.</td>
                                    </tr>
                                <?php endif; ?>
                                <tr id="fila-sin-resultados" style="display: none;">
                                    <td colspan="5" style="text-align: center; color: var(--color-texto-suave); padding: 24px;">
                                        <i data-lucide="search-x" style="width: 24px; height: 24px; margin-bottom: 6px; display: inline-block;"></i>
                                        <div>No se encontraron usuarios que coincidan con la búsqueda.</div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

            </div>
        </main>
    </div>

    <!-- ===== MODAL: Modificar Permisos y Jerarquía de Usuario ===== -->
    <div id="modal-permisos" style="display:none; position:fixed; inset:0; z-index:9999; background:rgba(0,0,0,0.65); backdrop-filter:blur(4px); align-items:center; justify-content:center;">
        <div style="background:var(--fondo-tarjeta); border-radius:14px; padding:32px; width:min(520px,94vw); border:1px solid var(--color-borde); box-shadow:0 24px 70px rgba(0,0,0,0.6);">
            <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 18px;">
                <div style="background: rgba(204,255,0,0.15); padding: 10px; border-radius: 10px; color: var(--accent);">
                    <i data-lucide="shield-alert" style="width: 24px; height: 24px;"></i>
                </div>
                <div>
                    <h3 style="margin:0; color:var(--color-texto); font-size:18px;">Asignación de Roles y Permisos</h3>
                    <span style="font-size: 13px; color: var(--color-texto-suave);">Configura el nivel de acceso para este usuario</span>
                </div>
            </div>

            <div style="background: var(--fondo); border: 1px solid var(--color-borde); border-radius: 10px; padding: 14px; margin-bottom: 20px;">
                <div style="font-size: 14px; font-weight: 700; color: var(--color-texto);" id="modal-permisos-nombre">Usuario</div>
                <div style="font-size: 12px; color: var(--color-texto-suave); margin-top: 3px;" id="modal-permisos-correo">correo@ejemplo.com</div>
            </div>

            <form method="POST" action="">
                <?php echo campoTokenCSRF(); ?>
                <input type="hidden" name="accion" value="cambiar_rol">
                <input type="hidden" name="id_usuario" id="modal-id-usuario" value="">

                <label style="display:block; font-size:13px; font-weight:600; color:var(--color-texto); margin-bottom:8px;">
                    Seleccionar Nuevo Nivel de Rol:
                </label>
                <select name="nuevo_rol" id="modal-nuevo-rol"
                    style="width:100%; padding:12px 14px; border-radius:8px; border:1px solid var(--color-borde); background:var(--fondo); color:var(--color-texto); font-size:14px; margin-bottom:24px; outline:none;">
                    <option value="standar">👤 Cliente Estándar — Acceso únicamente al catálogo</option>
                    <option value="admin">🛡️ Administrador — Gestión de inventario, catálogo, reportes y clientes</option>
                    <?php if ($esRoot): ?>
                        <option value="root">👑 Super Administrador (Root) — Control absoluto del sistema y administración de personal</option>
                    <?php endif; ?>
                </select>

                <div style="display:flex; gap:12px; justify-content:flex-end;">
                    <button type="button" id="btn-cerrar-permisos"
                        style="padding:10px 20px; border-radius:8px; border:1px solid var(--color-borde); background:transparent; color:var(--color-texto); font-size:14px; font-weight: 600; cursor:pointer;">
                        Cancelar
                    </button>
                    <button type="submit"
                        style="padding:10px 22px; border-radius:8px; border:none; background:var(--accent); color:#0f172a; font-size:14px; font-weight:700; cursor:pointer; display: flex; align-items: center; gap: 6px;">
                        <i data-lucide="check" style="width: 16px; height: 16px;"></i> Guardar Permisos
                    </button>
                </div>
            </form>
        </div>
    </div>

    <footer class="pie-pagina" style="display: flex; justify-content: space-between; padding: 16px 30px;">
        <p>&copy; 2026 StockMaster POS. Sistema de Seguridad y Roles Institucionales.</p>
    </footer>

    <script <?php echo function_exists('atributoNonceCSP') ? atributoNonceCSP() : ''; ?>>
    let filtroPillActivo = 'todos';

    function filtrarPorPill(rol, el) {
        filtroPillActivo = rol;
        document.querySelectorAll('.chip-filtro').forEach(btn => btn.classList.remove('activo'));
        el.classList.add('activo');
        ejecutarFiltroDirectorio();
    }

    document.addEventListener('click', (e) => {
        const pill = e.target.closest('[data-pill-rol]');
        if (pill) filtrarPorPill(pill.dataset.pillRol || 'todos', pill);
    });
    document.getElementById('input-busqueda-usuarios')?.addEventListener('input', ejecutarFiltroDirectorio);

    function ejecutarFiltroDirectorio() {
        const busqueda = document.getElementById('input-busqueda-usuarios').value.trim().toLowerCase();
        const filas = document.querySelectorAll('.fila-usuario-directorio');
        let visibles = 0;

        filas.forEach(fila => {
            const nombre = fila.getAttribute('data-nombre') || '';
            const correo = fila.getAttribute('data-correo') || '';
            const idUser = fila.getAttribute('data-id') || '';
            const rol    = fila.getAttribute('data-rol') || '';

            const coincideTexto = !busqueda || nombre.includes(busqueda) || correo.includes(busqueda) || idUser.includes(busqueda);
            const coincideRol   = (filtroPillActivo === 'todos') || (rol === filtroPillActivo);

            if (coincideTexto && coincideRol) {
                fila.style.display = '';
                visibles++;
            } else {
                fila.style.display = 'none';
            }
        });

        const filaSin = document.getElementById('fila-sin-resultados');
        if (filaSin) {
            filaSin.style.display = (visibles === 0) ? '' : 'none';
        }
    }

    // Modal de edición de permisos
    function asignarEventosBotonesPermisos() {
        document.querySelectorAll('.btn-editar-permisos').forEach(btn => {
            btn.onclick = function() {
                document.getElementById('modal-id-usuario').value = this.dataset.id;
                document.getElementById('modal-permisos-nombre').textContent = this.dataset.nombre;
                document.getElementById('modal-permisos-correo').textContent = this.dataset.correo || '—';
                document.getElementById('modal-nuevo-rol').value = this.dataset.rol;
                document.getElementById('modal-permisos').style.display = 'flex';
            };
        });
    }

    asignarEventosBotonesPermisos();

    document.getElementById('btn-cerrar-permisos').addEventListener('click', () => {
        document.getElementById('modal-permisos').style.display = 'none';
    });

    document.getElementById('modal-permisos').addEventListener('click', function(e) {
        if (e.target === this) this.style.display = 'none';
    });

    if (typeof lucide !== 'undefined') lucide.createIcons();
    </script>
</body>
</html>
