<?php
// accounts/restablecer.php — Restablecimiento de Contraseña (OTP Atómico Anti-Carrera + Zero-CDN + CSP Nonce)
require_once __DIR__ . '/../auth/seguridad.php';
iniciarSesionSegura();
aplicarCabecerasAntiCacheDinamico();

require_once __DIR__ . '/../auth/conexion.php';
require_once __DIR__ . '/../logs/logger.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    validarFetchMetadataSegura(false);
}

$token           = trim((string)($_GET['token'] ?? ($_POST['token'] ?? '')));
$codigoIngresado = trim((string)($_POST['codigo'] ?? ($_GET['codigo'] ?? '')));
$correoIngresado = trim((string)($_POST['email'] ?? ($_SESSION['recuperacion_correo'] ?? '')));

$errorToken        = '';
$registroToken     = null;
$mensaje           = '';
$tipoMensaje       = '';
$exitoRestablecido = false;

if ($token !== '') {
    if (strlen($token) !== 64 || !ctype_xdigit($token)) {
        $errorToken = 'El enlace de recuperación no es válido o está incompleto.';
    } elseif (!isset($conexion) || !$conexion || $conexion->connect_error) {
        $errorToken = 'Error de conexión con la base de datos.';
    } else {
        $stmtToken = $conexion->prepare("SELECT id, correo, expira, usado FROM recuperacion_tokens WHERE token = ? ORDER BY id DESC LIMIT 1");
        $stmtToken->bind_param('s', $token);
        $stmtToken->execute();
        $resToken = $stmtToken->get_result();

        if ($resToken && $resToken->num_rows === 1) {
            $registroToken = $resToken->fetch_assoc();
            if (intval($registroToken['usado']) === 1) {
                $errorToken = 'Este enlace o código ya fue utilizado. Solicita uno nuevo.';
                $registroToken = null;
            } elseif (strtotime((string)$registroToken['expira']) < time()) {
                $errorToken = 'Este enlace de recuperación ha caducado. Solicita uno nuevo.';
                $registroToken = null;
            }
        } else {
            $errorToken = 'El enlace de recuperación no existe o ha expirado.';
        }
        $stmtToken->close();
    }
} elseif ($codigoIngresado !== '' && $correoIngresado !== '') {
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && !validarTokenCSRF($_POST['csrf_token'] ?? null)) {
        $errorToken = 'Token de seguridad CSRF inválido o expirado.';
    } elseif (!isset($conexion) || !$conexion || $conexion->connect_error) {
        $errorToken = 'Error de conexión con la base de datos.';
    } else {
        $stmtCod = $conexion->prepare("SELECT id, correo, token, codigo, intentos_fallidos, expira, usado FROM recuperacion_tokens WHERE correo = ? AND usado = 0 ORDER BY id DESC LIMIT 1");
        $stmtCod->bind_param('s', $correoIngresado);
        $stmtCod->execute();
        $resCod = $stmtCod->get_result();

        if ($resCod && $resCod->num_rows === 1) {
            $registroToken = $resCod->fetch_assoc();
            $idTok = intval($registroToken['id']);
            $intentos = intval($registroToken['intentos_fallidos'] ?? 0);

            if (strtotime((string)$registroToken['expira']) < time()) {
                $errorToken = 'El código de seguridad ha caducado. Solicita uno nuevo.';
                $registroToken = null;
            } elseif ($intentos >= 5) {
                $stmtBlk = $conexion->prepare("UPDATE recuperacion_tokens SET usado = 1 WHERE id = ?");
                if ($stmtBlk) { $stmtBlk->bind_param('i', $idTok); $stmtBlk->execute(); $stmtBlk->close(); }
                $errorToken = 'Has superado el límite de 5 intentos permitidos. El código fue bloqueado.';
                $registroToken = null;
            } elseif (hash_equals(trim((string)($registroToken['codigo'] ?? '')), $codigoIngresado)) {
                $token = (string)$registroToken['token'];
            } else {
                // Incremento atómico anti-condición de carrera (S14 / CWE-362)
                usleep(500000);
                $stmtInc = $conexion->prepare("UPDATE recuperacion_tokens SET intentos_fallidos = intentos_fallidos + 1, usado = IF(intentos_fallidos + 1 >= 5, 1, usado) WHERE id = ? AND usado = 0");
                if ($stmtInc) {
                    $stmtInc->bind_param('i', $idTok);
                    $stmtInc->execute();
                    $stmtInc->close();
                }
                $stmtCheck = $conexion->prepare("SELECT intentos_fallidos, usado FROM recuperacion_tokens WHERE id = ? LIMIT 1");
                $actualizados = $intentos + 1;
                if ($stmtCheck) {
                    $stmtCheck->bind_param('i', $idTok);
                    $stmtCheck->execute();
                    $rowChk = $stmtCheck->get_result()->fetch_assoc();
                    $stmtCheck->close();
                    if ($rowChk) {
                        $actualizados = intval($rowChk['intentos_fallidos']);
                    }
                }
                $restantes = max(0, 5 - $actualizados);
                $errorToken = ($restantes <= 0)
                    ? 'Código incorrecto. Has agotado tus 5 intentos; el código ha sido cancelado por seguridad.'
                    : "El código de seguridad no es correcto. Te quedan {$restantes} intento(s).";
                $registroToken = null;
            }
        } else {
            usleep(500000);
            $errorToken = 'No hay solicitudes de recuperación activas para este correo o el código ya fue utilizado.';
        }
        $stmtCod->close();
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['action'] ?? '') === 'guardar_pass' && $registroToken) {
    if (!validarTokenCSRF($_POST['csrf_token'] ?? null)) {
        $mensaje = 'Sesión o token de seguridad inválido. Por favor intenta de nuevo.';
        $tipoMensaje = 'error';
    } else {
        $password        = (string)($_POST['password'] ?? '');
        $confirmPassword = (string)($_POST['confirm-password'] ?? '');

        [$validaPass, $msgErrorPass] = validarPoliticaContrasena($password);
        if ($password === '') {
            $mensaje = 'Por favor ingresa tu nueva contraseña.';
            $tipoMensaje = 'error';
        } elseif (!$validaPass) {
            $mensaje = $msgErrorPass;
            $tipoMensaje = 'error';
        } elseif ($password !== $confirmPassword) {
            $mensaje = 'Las contraseñas no coinciden. Verifica ambos campos.';
            $tipoMensaje = 'error';
        } else {
            $correoUsuario = (string)$registroToken['correo'];
            $passHash      = hashearContrasenaSegura($password);

            $stmtUpdate = $conexion->prepare("UPDATE usuarios SET contrasena = ? WHERE correo = ?");
            $stmtUpdate->bind_param('ss', $passHash, $correoUsuario);
            if ($stmtUpdate->execute()) {
                $idToken = intval($registroToken['id']);
                $stmtMarcar = $conexion->prepare("UPDATE recuperacion_tokens SET usado = 1 WHERE id = ?");
                if ($stmtMarcar) { $stmtMarcar->bind_param('i', $idToken); $stmtMarcar->execute(); $stmtMarcar->close(); }
                StockMasterLogger::user('Restablecimiento de Contraseña', 'Contraseña restablecida exitosamente', ['correo' => $correoUsuario]);
                $exitoRestablecido = true;
                $tipoMensaje = 'exito';
                $mensaje = '¡Tu contraseña ha sido actualizada con éxito! Ya puedes iniciar sesión.';
            } else {
                $mensaje = 'Ocurrió un error al actualizar la contraseña.';
                $tipoMensaje = 'error';
            }
            $stmtUpdate->close();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es-mx">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Restablecer Contraseña - StockMaster POS</title>
    <?php $archivosCss = ['styles', 'forms', 'app-enterprise', 'auth-recovery']; include __DIR__ . '/../componentes/cargador_css.php'; ?>
    <script src="../js/vendor/lucide.min.js?v=0.469.0" integrity="sha384-hJnF5AwidE18GSWTAGHv3ByzzvfNZ1Tcx5y1UUV3WkauuMCEzBJBMSwSt/PUPXnM"></script>
</head>
<body>
    <div class="restablecer-wrapper">
        <div class="restablecer-card">
            <div class="form-logo">
                <a href="../index.php"><img src="../Logos/logo.svg" alt="StockMaster Logo" style="max-height: 48px; width: auto;"></a>
            </div>

            <?php if ($exitoRestablecido): ?>
                <h2>¡Todo listo!</h2>
                <div class="alerta-box exito">
                    <i data-lucide="check-circle-2" style="width: 20px; height: 20px; flex-shrink: 0; color: #10b981;"></i>
                    <div><?php echo htmlspecialchars($mensaje, ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
                <div>
                    <a href="../auth/acceso.php" class="btn-form" style="display: inline-flex; align-items: center; justify-content: center; gap: 8px; text-decoration: none;">
                        <i data-lucide="log-in" style="width: 16px; height: 16px;"></i> Iniciar Sesión Ahora
                    </a>
                </div>
            <?php elseif ($errorToken !== '' && !$registroToken): ?>
                <h2>Enlace o Código No Válido</h2>
                <div class="alerta-box error">
                    <i data-lucide="alert-triangle" style="width: 20px; height: 20px; flex-shrink: 0; color: #ef4444;"></i>
                    <div><?php echo htmlspecialchars($errorToken, ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
                <div>
                    <a href="recuperar.php" class="btn-form" style="display: inline-flex; align-items: center; justify-content: center; gap: 8px; text-decoration: none;">
                        <i data-lucide="refresh-cw" style="width: 16px; height: 16px;"></i> Solicitar nuevo código o enlace
                    </a>
                </div>
                <div><a href="../auth/acceso.php" class="btn-volver"><i data-lucide="arrow-left" style="width: 16px; height: 16px;"></i> Regresar al Inicio de Sesión</a></div>
            <?php elseif ($registroToken): ?>
                <h2>Nueva Contraseña</h2>
                <p class="subtitulo">Ingresa tu nueva contraseña para la cuenta:<br><strong><?php echo htmlspecialchars((string)($registroToken['correo'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></strong></p>

                <?php if ($mensaje !== ''): ?>
                    <div class="alerta-box <?php echo htmlspecialchars($tipoMensaje, ENT_QUOTES, 'UTF-8'); ?>">
                        <i data-lucide="alert-circle" style="width: 20px; height: 20px; flex-shrink: 0; color: #ef4444;"></i>
                        <div><?php echo htmlspecialchars($mensaje, ENT_QUOTES, 'UTF-8'); ?></div>
                    </div>
                <?php endif; ?>

                <form action="restablecer.php" method="post" id="form-restablecer">
                    <?php echo campoTokenCSRF(); ?>
                    <input type="hidden" name="token" value="<?php echo htmlspecialchars($token, ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="action" value="guardar_pass">

                    <div class="input-group" style="text-align: left;">
                        <label for="password">Nueva contraseña</label>
                        <div class="password-toggle-wrapper">
                            <input type="password" id="password" name="password" placeholder="Mínimo 12 caracteres" required minlength="12" maxlength="128" autofocus>
                            <button type="button" class="password-toggle-btn" data-toggle-pass="password" title="Ver / Ocultar">
                                <i data-lucide="eye" style="width: 16px; height: 16px;"></i>
                            </button>
                        </div>
                    </div>

                    <div class="input-group" style="text-align: left;">
                        <label for="confirm-password">Confirmar nueva contraseña</label>
                        <div class="password-toggle-wrapper">
                            <input type="password" id="confirm-password" name="confirm-password" placeholder="Repite tu contraseña" required minlength="12" maxlength="128">
                            <button type="button" class="password-toggle-btn" data-toggle-pass="confirm-password" title="Ver / Ocultar">
                                <i data-lucide="eye" style="width: 16px; height: 16px;"></i>
                            </button>
                        </div>
                    </div>

                    <button type="submit" class="btn-form" style="display: flex; align-items: center; justify-content: center; gap: 8px;">
                        <i data-lucide="lock" style="width: 16px; height: 16px;"></i> Actualizar Contraseña
                    </button>
                </form>
                <div><a href="../auth/acceso.php" class="btn-volver"><i data-lucide="arrow-left" style="width: 16px; height: 16px;"></i> Cancelar y Volver</a></div>
            <?php else: ?>
                <h2>Código de Seguridad</h2>
                <p class="subtitulo">Ingresa el código de 6 dígitos enviado a
                    <?php if (!empty($_SESSION['recuperacion_correo'])): ?>
                        <br><strong><?php echo htmlspecialchars((string)$_SESSION['recuperacion_correo'], ENT_QUOTES, 'UTF-8'); ?></strong>
                    <?php else: ?>
                        tu correo electrónico.
                    <?php endif; ?>
                </p>

                <?php if ($errorToken !== ''): ?>
                    <div class="alerta-box error">
                        <i data-lucide="alert-circle" style="width: 20px; height: 20px; flex-shrink: 0; color: #ef4444;"></i>
                        <div><?php echo htmlspecialchars($errorToken, ENT_QUOTES, 'UTF-8'); ?></div>
                    </div>
                <?php endif; ?>

                <form action="restablecer.php" method="post" id="form-codigo">
                    <?php echo campoTokenCSRF(); ?>
                    <?php if (!empty($_SESSION['recuperacion_correo'])): ?>
                        <input type="hidden" name="email" value="<?php echo htmlspecialchars((string)$_SESSION['recuperacion_correo'], ENT_QUOTES, 'UTF-8'); ?>">
                    <?php else: ?>
                        <div class="input-group" style="text-align: left;">
                            <label for="email">Tu Correo Electrónico</label>
                            <input type="email" id="email" name="email" placeholder="ejemplo@correo.com" required value="">
                        </div>
                    <?php endif; ?>
                    <div class="input-group" style="text-align: left;">
                        <label for="codigo">Código de 6 dígitos</label>
                        <input type="text" id="codigo" name="codigo" class="codigo-input" placeholder="000000" maxlength="6" pattern="[0-9]{6}" required autofocus inputmode="numeric">
                    </div>
                    <button type="submit" class="btn-form" style="display: flex; align-items: center; justify-content: center; gap: 8px;">
                        <i data-lucide="shield-check" style="width: 16px; height: 16px;"></i> Validar Código
                    </button>
                </form>
                <div><a href="recuperar.php" class="btn-volver"><i data-lucide="arrow-left" style="width: 16px; height: 16px;"></i> ¿No tienes un código? Solicita uno nuevo</a></div>
            <?php endif; ?>
        </div>
    </div>

    <script <?php echo atributoNonceCSP(); ?>>
        if (typeof lucide !== 'undefined') lucide.createIcons();
        document.addEventListener('click', (e) => {
            const btn = e.target.closest('[data-toggle-pass]');
            if (!btn) return;
            const input = document.getElementById(btn.dataset.togglePass);
            if (!input) return;
            const mostrar = input.type === 'password';
            input.type = mostrar ? 'text' : 'password';
            btn.innerHTML = mostrar ? '<i data-lucide="eye-off" style="width: 16px; height: 16px;"></i>' : '<i data-lucide="eye" style="width: 16px; height: 16px;"></i>';
            if (typeof lucide !== 'undefined') lucide.createIcons();
        });
    </script>
</body>
</html>
