<?php
// accounts/profile.php — Perfil de Usuario con Autoservicio 2FA TOTP (RFC 6238), CSP Estricto y Zero-CDN
require_once __DIR__ . '/../auth/seguridad.php';
iniciarSesionSegura();
aplicarCabecerasAntiCacheDinamico();

if (!isset($_SESSION['usuario'])) {
    header('Location: ../auth/acceso.php');
    exit;
}

require_once __DIR__ . '/../auth/conexion.php';
require_once __DIR__ . '/../auth/totp.php';
require_once __DIR__ . '/../logs/logger.php';

if (isset($conexion) && is_object($conexion) && !$conexion->connect_error) {
    if (!revalidarUsuarioSesion($conexion)) {
        header('Location: ../auth/acceso.php');
        exit;
    }
}

$idUsuario       = intval($_SESSION['usuario']['id'] ?? ($_SESSION['usuario']['id_usuario'] ?? 0));
$nombreUsuario   = (string)($_SESSION['usuario']['nombre'] ?? 'Usuario');
$apellidoUsuario = '';
$correoUsuario   = 'No especificado';
$telefonoUsuario = '';
$fechaNacimiento = '';
$rolUsuario      = (string)($_SESSION['usuario']['rol'] ?? 'standar');

if (isset($conexion) && $conexion && !$conexion->connect_error && $idUsuario > 0) {
    $stmtU = $conexion->prepare("SELECT nombre, apellido, correo, rol, telefono, fecha_nacimiento FROM usuarios WHERE id_usuario = ? LIMIT 1");
    $stmtU->bind_param('i', $idUsuario);
    $stmtU->execute();
    $resU = $stmtU->get_result();
    if ($resU && $resU->num_rows === 1) {
        $uInfo = $resU->fetch_assoc();
        $nombreUsuario   = (string)($uInfo['nombre']   ?? $nombreUsuario);
        $apellidoUsuario = (string)($uInfo['apellido'] ?? '');
        $correoUsuario   = (string)($uInfo['correo']   ?? '');
        $rolUsuario      = (string)($uInfo['rol']      ?? $rolUsuario);
        $telefonoUsuario = descifrarPii((string)($uInfo['telefono'] ?? ''));
        $fechaNacimiento = (string)($uInfo['fecha_nacimiento'] ?? '');
    }
    $stmtU->close();
}

$rolLimpio      = strtolower($rolUsuario);
$esRoot         = in_array($rolLimpio, ['root', 'superadmin', 'super_admin'], true);
$esAdmin        = ($esRoot || $rolLimpio === 'admin');
$labelRol       = $esRoot ? 'Super Administrador' : ($esAdmin ? 'Administrador' : 'Cliente');
$iniciales      = strtoupper(mb_substr($nombreUsuario, 0, 1, 'UTF-8') . mb_substr(($apellidoUsuario ?: $nombreUsuario), 1, 1, 'UTF-8'));
$nombreCompleto = trim($nombreUsuario . ' ' . $apellidoUsuario);
$nacimientoMostrar = $fechaNacimiento !== '' ? date('d / m / Y', strtotime($fechaNacimiento)) : '';

$mensajeAccion = ''; $tipoMensaje = '';
$mensajePass   = ''; $tipoMensajePass = '';
$mensajeMfa    = ''; $tipoMensajeMfa = '';
$codigosRespaldoMostrar = [];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    validarFetchMetadataSegura(false);
    if (!validarTokenCSRF($_POST['csrf_token'] ?? '')) {
        $mensajeAccion = $mensajePass = $mensajeMfa = 'Acción bloqueada: Token CSRF no válido o expirado.';
        $tipoMensaje   = $tipoMensajePass = $tipoMensajeMfa = 'error';
    } else {
        $datosDTO = filtrarParametrosDTO($_POST, [
            'action', 'csrf_token', 'nombre', 'apellido', 'telefono', 'fecha_nacimiento',
            'pass_actual', 'pass_nueva', 'pass_confirm', 'codigo_totp_activar', 'pass_mfa_confirm',
        ]);
        $action = (string)($datosDTO['action'] ?? '');

        if ($action === 'editar_perfil') {
            $nuevoNombre   = sanitizarTextoSeguridad((string)($datosDTO['nombre'] ?? ''), 60);
            $nuevoApellido = sanitizarTextoSeguridad((string)($datosDTO['apellido'] ?? ''), 60);
            $nuevoTel      = sanitizarTextoSeguridad((string)($datosDTO['telefono'] ?? ''), 20);
            $nuevaNac      = trim((string)($datosDTO['fecha_nacimiento'] ?? ''));

            if ($nuevoNombre === '') {
                $mensajeAccion = 'El nombre no puede estar vacío.';
                $tipoMensaje   = 'error';
            } elseif (isset($conexion) && $conexion && !$conexion->connect_error) {
                $stmtE  = $conexion->prepare("UPDATE usuarios SET nombre=?, apellido=?, telefono=?, fecha_nacimiento=? WHERE id_usuario=?");
                $nacVal = $nuevaNac !== '' ? $nuevaNac : null;
                $stmtE->bind_param('ssssi', $nuevoNombre, $nuevoApellido, $nuevoTel, $nacVal, $idUsuario);
                if ($stmtE->execute()) {
                    StockMasterLogger::user('Perfil de Usuario', 'Datos de perfil actualizados', ['id_usuario' => $idUsuario]);
                    $_SESSION['usuario']['nombre'] = $nuevoNombre;
                    $nombreUsuario = $nuevoNombre;
                    $apellidoUsuario = $nuevoApellido;
                    $telefonoUsuario = $nuevoTel;
                    $fechaNacimiento = $nuevaNac;
                    $nombreCompleto = trim($nombreUsuario . ' ' . $apellidoUsuario);
                    $nacimientoMostrar = $nuevaNac !== '' ? date('d / m / Y', strtotime($nuevaNac)) : '';
                    $iniciales = strtoupper(mb_substr($nombreUsuario, 0, 1, 'UTF-8') . mb_substr(($apellidoUsuario ?: $nombreUsuario), 1, 1, 'UTF-8'));
                    $mensajeAccion = '¡Perfil actualizado correctamente!';
                    $tipoMensaje   = 'exito';
                } else {
                    $mensajeAccion = 'Error al guardar los cambios.';
                    $tipoMensaje   = 'error';
                }
                $stmtE->close();
            }
        } elseif ($action === 'cambiar_pass') {
            $passActual  = (string)($datosDTO['pass_actual'] ?? '');
            $passNueva   = (string)($datosDTO['pass_nueva'] ?? '');
            $passConfirm = (string)($datosDTO['pass_confirm'] ?? '');
            [$valPassOk, $valPassMsg] = validarPoliticaContrasena($passNueva);

            if ($passActual === '' || $passNueva === '' || $passConfirm === '') {
                $mensajePass = 'Completa todos los campos.';
                $tipoMensajePass = 'error';
            } elseif (!$valPassOk) {
                $mensajePass = $valPassMsg;
                $tipoMensajePass = 'error';
            } elseif ($passNueva !== $passConfirm) {
                $mensajePass = 'La nueva contraseña y su confirmación no coinciden.';
                $tipoMensajePass = 'error';
            } else {
                $stmtV = $conexion->prepare("SELECT contrasena FROM usuarios WHERE id_usuario = ? LIMIT 1");
                $stmtV->bind_param('i', $idUsuario);
                $stmtV->execute();
                $rowV = $stmtV->get_result()->fetch_assoc();
                $stmtV->close();

                if ($rowV && password_verify($passActual, (string)$rowV['contrasena'])) {
                    $nuevoHash = hashearContrasenaSegura($passNueva);
                    $stmtUp = $conexion->prepare("UPDATE usuarios SET contrasena = ? WHERE id_usuario = ?");
                    $stmtUp->bind_param('si', $nuevoHash, $idUsuario);
                    if ($stmtUp->execute()) {
                        $_SESSION['usuario']['hash_auth'] = $nuevoHash;
                        StockMasterLogger::user('Seguridad', 'Contraseña actualizada desde perfil', ['id_usuario' => $idUsuario]);
                        $mensajePass = '¡Contraseña actualizada correctamente!';
                        $tipoMensajePass = 'exito';
                    } else {
                        $mensajePass = 'Error al guardar la nueva contraseña.';
                        $tipoMensajePass = 'error';
                    }
                    $stmtUp->close();
                } else {
                    $mensajePass = 'La contraseña actual no es correcta.';
                    $tipoMensajePass = 'error';
                }
            }
        } elseif ($action === 'iniciar_setup_mfa') {
            $_SESSION['mfa_setup_secreto'] = generarSecretoTotp(20);
            $mensajeMfa = 'Escanea o ingresa la clave secreta en Google Authenticator / Aegis y escribe el código de 6 dígitos para confirmar.';
            $tipoMensajeMfa = 'exito';
        } elseif ($action === 'activar_mfa') {
            $secretoSetup = (string)($_SESSION['mfa_setup_secreto'] ?? '');
            $codAct       = (string)($datosDTO['codigo_totp_activar'] ?? '');
            if ($secretoSetup === '') {
                $mensajeMfa = 'Genera primero una clave secreta 2FA.';
                $tipoMensajeMfa = 'error';
            } else {
                $resAct = activarMfaUsuario($conexion ?? null, $idUsuario, $secretoSetup, $codAct);
                if (!empty($resAct['ok'])) {
                    unset($_SESSION['mfa_setup_secreto']);
                    $codigosRespaldoMostrar = $resAct['codigos_respaldo'] ?? [];
                    StockMasterLogger::user('Seguridad MFA', '2FA TOTP activado en la cuenta', ['id_usuario' => $idUsuario]);
                    $mensajeMfa = '¡2FA TOTP activado! Guarda tus 8 códigos de respaldo en un lugar seguro (solo se muestran una vez).';
                    $tipoMensajeMfa = 'exito';
                } else {
                    $mensajeMfa = (string)($resAct['error'] ?? 'No se pudo activar 2FA.');
                    $tipoMensajeMfa = 'error';
                }
            }
        } elseif ($action === 'regenerar_codigos_mfa') {
            $resReg = regenerarCodigosRespaldoUsuario($conexion ?? null, $idUsuario);
            if (!empty($resReg['ok'])) {
                $codigosRespaldoMostrar = $resReg['codigos_respaldo'] ?? [];
                StockMasterLogger::user('Seguridad MFA', 'Códigos de respaldo 2FA regenerados', ['id_usuario' => $idUsuario]);
                $mensajeMfa = 'Se generaron 8 nuevos códigos de respaldo (los anteriores quedaron invalidados).';
                $tipoMensajeMfa = 'exito';
            } else {
                $mensajeMfa = (string)($resReg['error'] ?? 'Error al regenerar códigos.');
                $tipoMensajeMfa = 'error';
            }
        } elseif ($action === 'desactivar_mfa') {
            $passConf = (string)($datosDTO['pass_mfa_confirm'] ?? '');
            $stmtV = $conexion->prepare("SELECT contrasena FROM usuarios WHERE id_usuario = ? LIMIT 1");
            $stmtV->bind_param('i', $idUsuario);
            $stmtV->execute();
            $rowV = $stmtV->get_result()->fetch_assoc();
            $stmtV->close();
            if ($rowV && password_verify($passConf, (string)$rowV['contrasena'])) {
                desactivarMfaUsuario($conexion ?? null, $idUsuario);
                unset($_SESSION['mfa_setup_secreto']);
                StockMasterLogger::user('Seguridad MFA', '2FA TOTP desactivado por el usuario', ['id_usuario' => $idUsuario]);
                $mensajeMfa = 'Autenticación en dos pasos desactivada.';
                $tipoMensajeMfa = 'exito';
            } else {
                $mensajeMfa = 'Debes confirmar tu contraseña actual para desactivar 2FA.';
                $tipoMensajeMfa = 'error';
            }
        } elseif ($action === 'eliminar_cuenta' && !$esAdmin) {
            if ($idUsuario > 0 && isset($conexion) && $conexion && !$conexion->connect_error) {
                $stmtDel = $conexion->prepare("DELETE FROM usuarios WHERE id_usuario = ? AND LOWER(rol) NOT IN ('admin','root','superadmin','super_admin')");
                $stmtDel->bind_param('i', $idUsuario);
                if ($stmtDel->execute() && $stmtDel->affected_rows > 0) {
                    StockMasterLogger::user('Cuenta', 'Cliente eliminó su propia cuenta', ['id_usuario' => $idUsuario]);
                    $stmtTok = $conexion->prepare("DELETE FROM recuperacion_tokens WHERE correo = ?");
                    if ($stmtTok) { $stmtTok->bind_param('s', $correoUsuario); $stmtTok->execute(); $stmtTok->close(); }
                    cerrarSesionSegura();
                    header('Location: ../index.php?cuenta_eliminada=1');
                    exit;
                }
                $stmtDel->close();
            }
        }
    }
}

$estadoMfa    = obtenerEstadoMfaUsuario($conexion ?? null, $idUsuario);
$secretoSetup = (string)($_SESSION['mfa_setup_secreto'] ?? '');
$uriOtpSetup  = ($secretoSetup !== '') ? construirUriOtpAuth($correoUsuario, $secretoSetup, 'StockMaster') : '';
?>
<!DOCTYPE html>
<html lang="es-mx">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mi Perfil — StockMaster POS</title>
    <?php $archivosCss = ['styles', 'app-enterprise', 'profile']; include __DIR__ . '/../componentes/cargador_css.php'; ?>
    <script src="../js/vendor/lucide.min.js?v=0.469.0" integrity="sha384-hJnF5AwidE18GSWTAGHv3ByzzvfNZ1Tcx5y1UUV3WkauuMCEzBJBMSwSt/PUPXnM"></script>
    <script src="../js/app-header.js?v=<?php echo STOCKMASTER_APP_VERSION; ?>"></script>
</head>
<body>
    <?php include __DIR__ . '/../componentes/cabecera.php'; ?>

    <div class="layout-inferior">
        <?php include __DIR__ . '/../componentes/sidebar.php'; ?>

        <main class="area-trabajo">
            <div class="cintillo"><p>Mi Perfil y Seguridad de Cuenta</p></div>

            <div class="contenido">
                <div class="panel-box" style="max-width: 740px; margin: 0 auto;">

                    <!-- Identidad -->
                    <div style="display:flex; align-items:center; gap:18px; border-bottom:1px solid var(--color-borde); padding-bottom:20px; margin-bottom:20px; flex-wrap:wrap;">
                        <div style="width:68px; height:68px; border-radius:50%; background:linear-gradient(135deg, var(--accent), #6366f1); color:#fff; display:flex; align-items:center; justify-content:center; font-size:26px; font-weight:800; flex-shrink:0;">
                            <?php echo htmlspecialchars($iniciales, ENT_QUOTES, 'UTF-8'); ?>
                        </div>
                        <div>
                            <h3 style="margin:0 0 6px 0; font-size:19px; font-weight:800; color:var(--color-texto);"><?php echo htmlspecialchars($nombreCompleto, ENT_QUOTES, 'UTF-8'); ?></h3>
                            <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
                                <span class="badge-status" style="background:<?php echo $esRoot ? 'rgba(168,85,247,0.18)' : ($esAdmin ? 'rgba(99,102,241,0.15)' : 'rgba(16,185,129,0.15)'); ?>; color:<?php echo $esRoot ? '#c084fc' : ($esAdmin ? '#6366f1' : '#10b981'); ?>; font-size:12px;">
                                    <i data-lucide="<?php echo $esRoot ? 'crown' : ($esAdmin ? 'shield-check' : 'user-check'); ?>" style="width:12px;height:12px;"></i> <?php echo $labelRol; ?>
                                </span>
                                <span class="badge-status" style="background:rgba(16,185,129,0.1); color:#10b981; font-size:12px;">● Sesión activa</span>
                                <?php if ($estadoMfa['mfa_activo']): ?>
                                    <span class="badge-status" style="background:rgba(37,99,235,0.12); color:#2563eb; font-size:12px;">🔐 2FA Activo</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <?php if ($mensajeAccion !== ''): ?>
                    <div style="padding:10px 14px; border-radius:7px; font-size:13px; margin-bottom:16px; display:flex; align-items:center; gap:8px; <?php echo $tipoMensaje === 'exito' ? 'background:rgba(16,185,129,0.12); color:#065f46; border:1px solid rgba(16,185,129,0.3);' : 'background:rgba(239,68,68,0.1); color:#991b1b; border:1px solid rgba(239,68,68,0.3);'; ?>">
                        <i data-lucide="<?php echo $tipoMensaje === 'exito' ? 'check-circle' : 'alert-triangle'; ?>" style="width:15px;height:15px;flex-shrink:0;"></i>
                        <span><?php echo htmlspecialchars($mensajeAccion, ENT_QUOTES, 'UTF-8'); ?></span>
                    </div>
                    <?php endif; ?>

                    <!-- Información personal -->
                    <div style="margin-bottom:20px; background:var(--fondo-principal); border-radius:10px; border:1px solid var(--color-borde); padding:16px 18px;">
                        <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:12px;">
                            <div style="display:flex; align-items:center; gap:8px;">
                                <i data-lucide="user-circle" style="width:16px;height:16px;color:var(--accent);"></i>
                                <h4 style="margin:0; font-size:14px; font-weight:700; color:var(--color-texto);">Información personal</h4>
                            </div>
                            <button type="button" id="btn-editar-toggle" data-profile-action="toggle-editar" style="display:inline-flex; align-items:center; gap:6px; font-size:12px; font-weight:600; cursor:pointer; background:transparent; border:1px solid var(--color-borde); color:var(--color-texto); padding:5px 12px; border-radius:6px;">
                                <i data-lucide="pencil" style="width:13px;height:13px;"></i> Editar
                            </button>
                        </div>

                        <div id="vista-lectura">
                            <div class="perfil-fila">
                                <div class="perfil-fila-icono"><i data-lucide="user" style="width:15px;height:15px;"></i></div>
                                <div class="perfil-fila-info">
                                    <span class="perfil-fila-label">Nombre completo</span>
                                    <span class="perfil-fila-valor"><?php echo $nombreCompleto !== '' ? htmlspecialchars($nombreCompleto, ENT_QUOTES, 'UTF-8') : '<span class="perfil-fila-vacio">Sin configurar</span>'; ?></span>
                                </div>
                            </div>
                            <div class="perfil-fila">
                                <div class="perfil-fila-icono"><i data-lucide="mail" style="width:15px;height:15px;"></i></div>
                                <div class="perfil-fila-info">
                                    <span class="perfil-fila-label">Correo electrónico</span>
                                    <span class="perfil-fila-valor"><?php echo htmlspecialchars($correoUsuario, ENT_QUOTES, 'UTF-8'); ?></span>
                                </div>
                            </div>
                            <div class="perfil-fila">
                                <div class="perfil-fila-icono"><i data-lucide="phone" style="width:15px;height:15px;"></i></div>
                                <div class="perfil-fila-info">
                                    <span class="perfil-fila-label">Teléfono</span>
                                    <span class="perfil-fila-valor"><?php echo $telefonoUsuario !== '' ? htmlspecialchars($telefonoUsuario, ENT_QUOTES, 'UTF-8') : '<span class="perfil-fila-vacio">Sin configurar</span>'; ?></span>
                                </div>
                            </div>
                            <div class="perfil-fila">
                                <div class="perfil-fila-icono"><i data-lucide="calendar" style="width:15px;height:15px;"></i></div>
                                <div class="perfil-fila-info">
                                    <span class="perfil-fila-label">Fecha de nacimiento</span>
                                    <span class="perfil-fila-valor"><?php echo $nacimientoMostrar !== '' ? htmlspecialchars($nacimientoMostrar, ENT_QUOTES, 'UTF-8') : '<span class="perfil-fila-vacio">Sin configurar</span>'; ?></span>
                                </div>
                            </div>
                        </div>

                        <form id="form-editar" action="profile.php" method="post" style="display:none; margin-top:14px;">
                            <?php echo campoTokenCSRF(); ?>
                            <input type="hidden" name="action" value="editar_perfil">
                            <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(200px,1fr)); gap:12px; margin-bottom:12px;">
                                <div>
                                    <label style="display:block; font-size:12px; font-weight:600; color:var(--color-texto-suave); margin-bottom:4px;">Nombre(s)</label>
                                    <input type="text" name="nombre" value="<?php echo htmlspecialchars($nombreUsuario, ENT_QUOTES, 'UTF-8'); ?>" required style="width:100%; padding:8px 12px; border-radius:6px; border:1px solid var(--color-borde); background:var(--fondo-tarjeta); color:var(--color-texto); font-size:14px;">
                                </div>
                                <div>
                                    <label style="display:block; font-size:12px; font-weight:600; color:var(--color-texto-suave); margin-bottom:4px;">Apellido(s)</label>
                                    <input type="text" name="apellido" value="<?php echo htmlspecialchars($apellidoUsuario, ENT_QUOTES, 'UTF-8'); ?>" style="width:100%; padding:8px 12px; border-radius:6px; border:1px solid var(--color-borde); background:var(--fondo-tarjeta); color:var(--color-texto); font-size:14px;">
                                </div>
                                <div>
                                    <label style="display:block; font-size:12px; font-weight:600; color:var(--color-texto-suave); margin-bottom:4px;">Teléfono</label>
                                    <input type="tel" name="telefono" value="<?php echo htmlspecialchars($telefonoUsuario, ENT_QUOTES, 'UTF-8'); ?>" placeholder="Ej. 55 1234 5678" style="width:100%; padding:8px 12px; border-radius:6px; border:1px solid var(--color-borde); background:var(--fondo-tarjeta); color:var(--color-texto); font-size:14px;">
                                </div>
                                <div>
                                    <label style="display:block; font-size:12px; font-weight:600; color:var(--color-texto-suave); margin-bottom:4px;">Fecha de nacimiento</label>
                                    <input type="date" name="fecha_nacimiento" value="<?php echo htmlspecialchars($fechaNacimiento, ENT_QUOTES, 'UTF-8'); ?>" style="width:100%; padding:8px 12px; border-radius:6px; border:1px solid var(--color-borde); background:var(--fondo-tarjeta); color:var(--color-texto); font-size:14px;">
                                </div>
                            </div>
                            <div style="display:flex; gap:10px; justify-content:flex-end;">
                                <button type="button" data-profile-action="toggle-editar" class="btn-secundario" style="font-size:13px; padding:8px 16px;">Cancelar</button>
                                <button type="submit" class="btn-primario" style="font-size:13px; padding:8px 16px; display:inline-flex; align-items:center; gap:6px;">
                                    <i data-lucide="save" style="width:14px;height:14px;"></i> Guardar cambios
                                </button>
                            </div>
                        </form>
                    </div>

                    <!-- Seguridad Contraseña -->
                    <div style="margin-bottom:20px; background:var(--fondo-principal); border-radius:10px; border:1px solid var(--color-borde); padding:18px 20px;">
                        <div style="display:flex; align-items:center; gap:8px; margin-bottom:14px;">
                            <i data-lucide="shield-alert" style="width:16px;height:16px;color:var(--accent);"></i>
                            <h4 style="margin:0; font-size:14px; font-weight:700; color:var(--color-texto);">Seguridad — Contraseña (NIST SP 800-63-4)</h4>
                        </div>
                        <?php if ($mensajePass !== ''): ?>
                        <div style="padding:10px 14px; border-radius:6px; font-size:13px; margin-bottom:14px; display:flex; align-items:center; gap:8px; <?php echo $tipoMensajePass === 'exito' ? 'background:rgba(16,185,129,0.12); color:#065f46; border:1px solid rgba(16,185,129,0.3);' : 'background:rgba(239,68,68,0.1); color:#991b1b; border:1px solid rgba(239,68,68,0.3);'; ?>">
                            <i data-lucide="<?php echo $tipoMensajePass === 'exito' ? 'check-circle' : 'alert-triangle'; ?>" style="width:15px;height:15px;flex-shrink:0;"></i>
                            <span><?php echo htmlspecialchars($mensajePass, ENT_QUOTES, 'UTF-8'); ?></span>
                        </div>
                        <?php endif; ?>
                        <form action="profile.php" method="post" style="display:grid; grid-template-columns:repeat(auto-fit,minmax(190px,1fr)); gap:12px; align-items:flex-end;">
                            <?php echo campoTokenCSRF(); ?>
                            <input type="hidden" name="action" value="cambiar_pass">
                            <div>
                                <label style="display:block; font-size:12px; font-weight:600; color:var(--color-texto-suave); margin-bottom:4px;">Contraseña actual</label>
                                <input type="password" name="pass_actual" placeholder="••••••••" required style="width:100%; padding:8px 12px; border-radius:6px; border:1px solid var(--color-borde); background:var(--fondo-tarjeta); color:var(--color-texto); font-size:14px;">
                            </div>
                            <div>
                                <label style="display:block; font-size:12px; font-weight:600; color:var(--color-texto-suave); margin-bottom:4px;">Nueva contraseña</label>
                                <input type="password" name="pass_nueva" placeholder="Mín. 12 caracteres" required minlength="12" maxlength="128" style="width:100%; padding:8px 12px; border-radius:6px; border:1px solid var(--color-borde); background:var(--fondo-tarjeta); color:var(--color-texto); font-size:14px;">
                            </div>
                            <div>
                                <label style="display:block; font-size:12px; font-weight:600; color:var(--color-texto-suave); margin-bottom:4px;">Confirmar contraseña</label>
                                <input type="password" name="pass_confirm" placeholder="Repite la nueva clave" required minlength="12" maxlength="128" style="width:100%; padding:8px 12px; border-radius:6px; border:1px solid var(--color-borde); background:var(--fondo-tarjeta); color:var(--color-texto); font-size:14px;">
                            </div>
                            <div>
                                <button type="submit" class="btn-primario" style="width:100%; padding:9px 14px; font-size:13px; font-weight:700; display:inline-flex; align-items:center; justify-content:center; gap:6px;">
                                    <i data-lucide="key" style="width:14px;height:14px;"></i> Actualizar clave
                                </button>
                            </div>
                        </form>
                    </div>

                    <!-- Autenticación en Dos Pasos (2FA TOTP RFC 6238) -->
                    <div style="margin-bottom:20px; background:var(--fondo-principal); border-radius:10px; border:1px solid var(--color-borde); padding:18px 20px;">
                        <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; margin-bottom:12px; flex-wrap:wrap;">
                            <div style="display:flex; align-items:center; gap:8px;">
                                <i data-lucide="smartphone" style="width:16px;height:16px;color:var(--accent);"></i>
                                <h4 style="margin:0; font-size:14px; font-weight:700; color:var(--color-texto);">Autenticación en Dos Pasos (2FA TOTP — RFC 6238)</h4>
                            </div>
                            <span class="badge-status" style="font-size:11.5px; background:<?php echo $estadoMfa['mfa_activo'] ? 'rgba(16,185,129,0.15)' : 'rgba(245,158,11,0.15)'; ?>; color:<?php echo $estadoMfa['mfa_activo'] ? '#059669' : '#b45309'; ?>;">
                                <?php echo $estadoMfa['mfa_activo'] ? 'Activo (' . intval($estadoMfa['respaldos_restantes']) . ' códigos de respaldo)' : 'Inactivo'; ?>
                            </span>
                        </div>

                        <?php if ($mensajeMfa !== ''): ?>
                        <div style="padding:10px 14px; border-radius:6px; font-size:13px; margin-bottom:14px; <?php echo $tipoMensajeMfa === 'exito' ? 'background:rgba(16,185,129,0.12); color:#065f46; border:1px solid rgba(16,185,129,0.3);' : 'background:rgba(239,68,68,0.1); color:#991b1b; border:1px solid rgba(239,68,68,0.3);'; ?>">
                            <?php echo htmlspecialchars($mensajeMfa, ENT_QUOTES, 'UTF-8'); ?>
                        </div>
                        <?php endif; ?>

                        <?php if (!empty($codigosRespaldoMostrar)): ?>
                        <div style="background:#0f172a; color:#f8fafc; padding:14px 16px; border-radius:8px; margin-bottom:14px;">
                            <div style="font-size:12px; color:#93c5fd; font-weight:700; margin-bottom:8px;">Códigos de respaldo de un solo uso (guárdalos ahora):</div>
                            <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(120px,1fr)); gap:8px; font-family:monospace; font-size:14px; font-weight:700;">
                                <?php foreach ($codigosRespaldoMostrar as $codR): ?>
                                    <div style="background:rgba(255,255,255,0.08); padding:6px 8px; border-radius:6px; text-align:center;"><?php echo htmlspecialchars($codR, ENT_QUOTES, 'UTF-8'); ?></div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php endif; ?>

                        <?php if (!$estadoMfa['mfa_activo']): ?>
                            <?php if ($secretoSetup === ''): ?>
                                <p style="margin:0 0 12px; font-size:13px; color:var(--color-texto-suave);">Protege tu cuenta con códigos dinámicos de 6 dígitos usando Google Authenticator, Aegis, Bitwarden o 1Password.</p>
                                <form action="profile.php" method="post" style="margin:0;">
                                    <?php echo campoTokenCSRF(); ?>
                                    <input type="hidden" name="action" value="iniciar_setup_mfa">
                                    <button type="submit" class="btn-primario" style="font-size:13px; padding:8px 16px;">Configurar 2FA TOTP</button>
                                </form>
                            <?php else: ?>
                                <div style="background:var(--fondo-tarjeta); border:1px solid var(--color-borde); border-radius:8px; padding:14px; margin-bottom:12px;">
                                    <div style="font-size:12.5px; color:var(--color-texto-suave); margin-bottom:6px;">Clave secreta Base32 (agrega manualmente en tu app autenticadora):</div>
                                    <code style="display:block; font-size:15px; font-weight:800; letter-spacing:2px; padding:8px 10px; background:var(--fondo-principal); border-radius:6px; word-break:break-all;"><?php echo htmlspecialchars($secretoSetup, ENT_QUOTES, 'UTF-8'); ?></code>
                                    <div style="font-size:11.5px; color:var(--color-texto-suave); margin-top:6px; word-break:break-all;">URI: <code><?php echo htmlspecialchars($uriOtpSetup, ENT_QUOTES, 'UTF-8'); ?></code></div>
                                </div>
                                <form action="profile.php" method="post" style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
                                    <?php echo campoTokenCSRF(); ?>
                                    <input type="hidden" name="action" value="activar_mfa">
                                    <input type="text" name="codigo_totp_activar" placeholder="Código de 6 dígitos" maxlength="6" pattern="[0-9]{6}" required style="padding:8px 12px; border-radius:6px; border:1px solid var(--color-borde); background:var(--fondo-tarjeta); color:var(--color-texto); font-size:14px; width:180px;">
                                    <button type="submit" class="btn-primario" style="font-size:13px; padding:9px 16px;">Confirmar y Activar 2FA</button>
                                </form>
                            <?php endif; ?>
                        <?php else: ?>
                            <div style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
                                <form action="profile.php" method="post" style="margin:0;">
                                    <?php echo campoTokenCSRF(); ?>
                                    <input type="hidden" name="action" value="regenerar_codigos_mfa">
                                    <button type="submit" class="btn-secundario" style="font-size:12.5px; padding:8px 14px;">Regenerar 8 códigos de respaldo</button>
                                </form>
                                <form action="profile.php" method="post" style="display:flex; gap:8px; flex-wrap:wrap; align-items:center; margin:0;">
                                    <?php echo campoTokenCSRF(); ?>
                                    <input type="hidden" name="action" value="desactivar_mfa">
                                    <input type="password" name="pass_mfa_confirm" placeholder="Contraseña actual para desactivar" required style="padding:7px 10px; border-radius:6px; border:1px solid var(--color-borde); background:var(--fondo-tarjeta); color:var(--color-texto); font-size:12.5px;">
                                    <button type="submit" class="btn-danger-outline" style="font-size:12.5px; padding:7px 12px;">Desactivar 2FA</button>
                                </form>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Acciones -->
                    <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap; border-top:1px solid var(--color-borde); padding-top:18px; margin-bottom:20px;">
                        <a href="../index.php" class="btn-secundario" style="text-decoration:none; padding:9px 16px; font-size:13px; font-weight:600; display:inline-flex; align-items:center; gap:6px;">
                            <i data-lucide="arrow-left" style="width:14px;height:14px;"></i> Ir a Inicio
                        </a>
                        <div style="display:flex; gap:10px;">
                            <?php if ($esAdmin): ?>
                            <a href="../dashboard.php" class="btn-primario" style="text-decoration:none; padding:9px 16px; font-size:13px; font-weight:700; display:inline-flex; align-items:center; gap:6px;">
                                <i data-lucide="layout-dashboard" style="width:14px;height:14px;"></i> Dashboard
                            </a>
                            <?php endif; ?>
                            <a href="../auth/cerrar_sesion.php" class="btn-secundario" style="text-decoration:none; padding:9px 16px; font-size:13px; font-weight:700; color:#ef4444; border-color:rgba(239,68,68,0.4); display:inline-flex; align-items:center; gap:6px;">
                                <i data-lucide="log-out" style="width:14px;height:14px;"></i> Cerrar Sesión
                            </a>
                        </div>
                    </div>

                    <?php if (!$esAdmin): ?>
                    <div class="zona-peligro">
                        <h4><i data-lucide="alert-triangle" style="width:14px;height:14px;"></i> Zona de peligro</h4>
                        <p>Eliminar tu cuenta es permanente e irreversible. Todos tus datos serán borrados del sistema.</p>
                        <button type="button" class="btn-danger-outline" data-profile-action="abrir-modal-eliminar">
                            <i data-lucide="trash-2" style="width:14px;height:14px;"></i> Eliminar mi cuenta
                        </button>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>

    <?php if (!$esAdmin): ?>
    <div class="modal-overlay" id="modal-eliminar" role="dialog" aria-modal="true">
        <div class="modal-caja">
            <h3><i data-lucide="trash-2" style="width:18px;height:18px;"></i> ¿Eliminar tu cuenta?</h3>
            <p>Esta acción borrará de forma <strong>permanente</strong> tu cuenta (<strong><?php echo htmlspecialchars($correoUsuario, ENT_QUOTES, 'UTF-8'); ?></strong>).</p>
            <div class="modal-botones">
                <button type="button" class="btn-secundario" style="font-size:13px; padding:9px 16px;" data-profile-action="cerrar-modal-eliminar">Cancelar</button>
                <form action="profile.php" method="post" style="margin:0;">
                    <?php echo campoTokenCSRF(); ?>
                    <input type="hidden" name="action" value="eliminar_cuenta">
                    <button type="submit" style="display:inline-flex; align-items:center; gap:7px; padding:9px 18px; border-radius:7px; font-size:13px; font-weight:700; cursor:pointer; border:none; background:#ef4444; color:#fff;">
                        <i data-lucide="trash-2" style="width:14px;height:14px;"></i> Sí, eliminar
                    </button>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <footer class="pie-pagina" style="display:flex; justify-content:space-between; align-items:center; padding:16px 30px;">
        <p>&copy; 2026 StockMaster POS. Todos los derechos reservados.</p>
    </footer>

    <script <?php echo atributoNonceCSP(); ?>>
        if (typeof lucide !== 'undefined') lucide.createIcons();

        function toggleEditar() {
            const lectura = document.getElementById('vista-lectura');
            const form    = document.getElementById('form-editar');
            const btn     = document.getElementById('btn-editar-toggle');
            if (!lectura || !form || !btn) return;
            const abierto = form.style.display !== 'none';
            lectura.style.display = abierto ? '' : 'none';
            form.style.display    = abierto ? 'none' : '';
            btn.innerHTML = abierto
                ? '<i data-lucide="pencil" style="width:13px;height:13px;"></i> Editar'
                : '<i data-lucide="x" style="width:13px;height:13px;"></i> Cancelar';
            if (typeof lucide !== 'undefined') lucide.createIcons();
        }

        document.addEventListener('click', (e) => {
            const act = e.target.closest('[data-profile-action]');
            if (act) {
                const tipo = act.dataset.profileAction;
                if (tipo === 'toggle-editar') toggleEditar();
                else if (tipo === 'abrir-modal-eliminar') document.getElementById('modal-eliminar')?.classList.add('activo');
                else if (tipo === 'cerrar-modal-eliminar') document.getElementById('modal-eliminar')?.classList.remove('activo');
            }
            if (e.target && e.target.id === 'modal-eliminar') {
                e.target.classList.remove('activo');
            }
        });
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') document.getElementById('modal-eliminar')?.classList.remove('activo');
        });
    </script>
</body>
</html>
