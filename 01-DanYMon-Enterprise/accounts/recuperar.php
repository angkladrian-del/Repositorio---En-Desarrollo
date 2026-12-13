<?php
// accounts/recuperar.php — Solicitud de Recuperación de Contraseña (CWE-640 Host Seguro + Rate Limit + CSP Nonce)
require_once __DIR__ . '/../auth/seguridad.php';
iniciarSesionSegura();
aplicarCabecerasAntiCacheDinamico();

if (isset($_SESSION['usuario'])) {
    header('Location: profile.php');
    exit();
}

require_once __DIR__ . '/../auth/conexion.php';
require_once __DIR__ . '/../auth/mailer.php';
require_once __DIR__ . '/../logs/logger.php';

$mensaje = '';
$tipoMensaje = '';
$solicitudEnviada = false;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    validarFetchMetadataSegura(false);
    if (!validarTokenCSRF($_POST['csrf_token'] ?? null)) {
        StockMasterLogger::user('Recuperación de Contraseña', 'Fallo CSRF en recuperación de clave', ['ip' => obtenerIpCliente()]);
        $mensaje = 'Sesión o token de seguridad inválido. Por favor intenta de nuevo.';
        $tipoMensaje = 'error';
    } else {
        $correo = trim((string)($_POST['email'] ?? ''));

        if ($correo === '' || !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            $mensaje = 'Por favor ingresa un correo electrónico válido.';
            $tipoMensaje = 'error';
        } elseif (!isset($conexion) || !$conexion || $conexion->connect_error) {
            $mensaje = 'Error de conexión con el servidor. Intenta más tarde.';
            $tipoMensaje = 'error';
        } else {
            [$bloqueado, $segundosRestantes] = verificarRateLimit($conexion, 'recuperar_pass', $correo, 3, 60);
            if ($bloqueado) {
                $minutos = max(1, (int)ceil($segundosRestantes / 60));
                StockMasterLogger::user('Recuperación de Contraseña', 'Bloqueo Rate Limit', ['correo' => $correo]);
                $mensaje = "Has solicitado recuperación demasiadas veces recientemente. Espera {$minutos} minuto(s) antes de intentar de nuevo.";
                $tipoMensaje = 'error';
            } else {
                registrarIntentoRateLimit($conexion, 'recuperar_pass', $correo);

                $sqlTabla = "CREATE TABLE IF NOT EXISTS recuperacion_tokens (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    correo VARCHAR(255) NOT NULL,
                    token VARCHAR(64) NOT NULL,
                    codigo VARCHAR(6) NULL,
                    intentos_fallidos TINYINT NOT NULL DEFAULT 0,
                    expira DATETIME NOT NULL,
                    usado TINYINT(1) NOT NULL DEFAULT 0,
                    creado_el DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_token (token),
                    INDEX idx_codigo (codigo),
                    INDEX idx_correo (correo)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";
                @$conexion->query($sqlTabla);

                $stmt = $conexion->prepare("SELECT id_usuario, nombre FROM usuarios WHERE correo = ? LIMIT 1");
                $stmt->bind_param('s', $correo);
                $stmt->execute();
                $resUsuario = $stmt->get_result();

                if ($resUsuario && $resUsuario->num_rows === 1) {
                    $usuario       = $resUsuario->fetch_assoc();
                    $nombreUsuario = (string)($usuario['nombre'] ?? 'Usuario');

                    $stmtInvalidar = $conexion->prepare("UPDATE recuperacion_tokens SET usado = 1 WHERE correo = ? AND usado = 0");
                    if ($stmtInvalidar) {
                        $stmtInvalidar->bind_param('s', $correo);
                        $stmtInvalidar->execute();
                        $stmtInvalidar->close();
                    }

                    $token  = bin2hex(random_bytes(32));
                    $codigo = strval(random_int(100000, 999999));
                    $expira = date('Y-m-d H:i:s', time() + 900); // 15 min (NIST SP 800-63B)

                    $stmtInsert = $conexion->prepare("INSERT INTO recuperacion_tokens (correo, token, codigo, expira, usado) VALUES (?, ?, ?, ?, 0)");
                    $stmtInsert->bind_param('ssss', $correo, $token, $codigo, $expira);

                    if ($stmtInsert->execute()) {
                        StockMasterLogger::user('Recuperación de Contraseña', 'Token y código generados', ['correo' => $correo]);
                        $_SESSION['recuperacion_correo'] = $correo;

                        // Anti-Host Header Poisoning (CWE-640): usar obtenerHostSeguro()
                        $protocolo  = esPeticionHttps() ? 'https://' : 'http://';
                        $hostSeguro = obtenerHostSeguro();
                        $directorio = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/accounts/recuperar.php'))), '/');
                        $enlaceRestablecer = htmlspecialchars($protocolo . $hostSeguro . $directorio . '/restablecer.php?token=' . $token, ENT_QUOTES, 'UTF-8');
                        $nombreEsc = htmlspecialchars($nombreUsuario, ENT_QUOTES, 'UTF-8');

                        $cuerpoHtml = "
                        <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 25px; border: 1px solid #e2e8f0; border-radius: 10px; background-color: #ffffff;'>
                            <div style='text-align: center; margin-bottom: 20px;'>
                                <h2 style='color: #0f172a; margin: 0;'>StockMaster POS</h2>
                                <p style='color: #64748b; font-size: 13px; margin-top: 4px;'>Seguridad de la Cuenta</p>
                            </div>
                            <h3 style='color: #1e293b; margin-bottom: 10px;'>Hola, {$nombreEsc}</h3>
                            <p style='color: #475569; font-size: 14px; line-height: 1.5;'>Recibimos una solicitud para restablecer tu contraseña:</p>
                            <div style='margin: 24px 0; text-align: center;'>
                                <a href='{$enlaceRestablecer}' style='background-color: #f59e0b; color: #ffffff; padding: 12px 28px; text-decoration: none; border-radius: 6px; font-weight: bold; font-size: 15px; display: inline-block;'>Restablecer mi Contraseña</a>
                            </div>
                            <div style='margin: 24px 0; background-color: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 18px; text-align: center;'>
                                <p style='font-size: 13px; color: #64748b; margin: 0 0 8px 0; font-weight: bold;'>O ingresa este código de seguridad de 6 dígitos</p>
                                <span style='display: inline-block; font-size: 30px; font-weight: 800; letter-spacing: 6px; color: #0f172a; font-family: monospace; background: #ffffff; padding: 8px 20px; border-radius: 6px; border: 1px dashed #cbd5e1;'>{$codigo}</span>
                            </div>
                            <p style='color: #94a3b8; font-size: 12px; line-height: 1.4; border-top: 1px solid #f1f5f9; padding-top: 15px;'>Válido durante <strong>15 minutos</strong>. Si no solicitaste este cambio, ignora este mensaje.</p>
                        </div>";

                        StockMasterMailer::enviar($correo, 'Código de Recuperación de Contraseña - StockMaster POS', $cuerpoHtml, $nombreUsuario);

                        $solicitudEnviada = true;
                        $tipoMensaje = 'exito';
                        $mensaje = 'Hemos enviado las instrucciones a tu correo. Revisa tu bandeja de entrada o spam.';
                    } else {
                        $mensaje = 'Ocurrió un error al generar la solicitud. Intenta nuevamente.';
                        $tipoMensaje = 'error';
                    }
                    $stmtInsert->close();
                } else {
                    StockMasterLogger::user('Recuperación de Contraseña', 'Solicitud con correo no registrado', ['correo' => $correo]);
                    $solicitudEnviada = true;
                    $tipoMensaje = 'info';
                    $mensaje = 'Si la dirección de correo coincide con una cuenta registrada, se enviaron las instrucciones a tu bandeja de entrada.';
                }
                $stmt->close();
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
    <title>Recuperar Contraseña - StockMaster POS</title>
    <?php $archivosCss = ['styles', 'forms', 'app-enterprise', 'auth-recovery']; include __DIR__ . '/../componentes/cargador_css.php'; ?>
    <script src="../js/vendor/lucide.min.js?v=0.469.0" integrity="sha384-hJnF5AwidE18GSWTAGHv3ByzzvfNZ1Tcx5y1UUV3WkauuMCEzBJBMSwSt/PUPXnM"></script>
</head>
<body>
    <div class="recuperar-wrapper">
        <div class="recuperar-card">
            <div class="form-logo">
                <a href="../index.php"><img src="../Logos/logo.svg" alt="StockMaster Logo" style="max-height: 48px; width: auto;"></a>
            </div>
            <h2>¿Olvidaste tu contraseña?</h2>
            <p class="subtitulo">Ingresa tu correo electrónico registrado y te enviaremos un enlace y un código de seguridad.</p>

            <?php if ($mensaje !== ''): ?>
                <div class="alerta-box <?php echo htmlspecialchars($tipoMensaje, ENT_QUOTES, 'UTF-8'); ?>">
                    <i data-lucide="<?php echo $tipoMensaje === 'exito' ? 'mail-check' : ($tipoMensaje === 'error' ? 'alert-circle' : 'info'); ?>" style="width: 20px; height: 20px; flex-shrink: 0;"></i>
                    <div><?php echo htmlspecialchars($mensaje, ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
                <?php if ($solicitudEnviada): ?>
                    <div class="codigo-opcion-box">
                        <p>¿Recibiste tu código de 6 dígitos en tu correo?</p>
                        <a href="restablecer.php" class="btn-ingresar-codigo"><i data-lucide="key-round" style="width: 15px; height: 15px;"></i> Ingresar Código de Seguridad</a>
                    </div>
                <?php endif; ?>
            <?php endif; ?>

            <?php if (!$solicitudEnviada): ?>
                <form action="recuperar.php" method="post" id="form-recuperar">
                    <?php echo campoTokenCSRF(); ?>
                    <div class="input-group" style="text-align: left;">
                        <label for="email">Correo electrónico registrado</label>
                        <input type="email" id="email" name="email" placeholder="ejemplo@correo.com" required autofocus value="<?php echo htmlspecialchars((string)($_POST['email'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <button type="submit" class="btn-form" style="display: flex; align-items: center; justify-content: center; gap: 8px;">
                        <i data-lucide="send" style="width: 16px; height: 16px;"></i> Enviar Instrucciones
                    </button>
                </form>
                <div style="margin-top: 15px;">
                    <a href="restablecer.php" style="font-size: 13px; color: var(--accent); text-decoration: none; font-weight: 600;">¿Ya tienes un código de seguridad? Haz clic aquí</a>
                </div>
            <?php endif; ?>

            <div>
                <a href="../auth/acceso.php" class="btn-volver"><i data-lucide="arrow-left" style="width: 16px; height: 16px;"></i> Regresar al Inicio de Sesión</a>
            </div>
        </div>
    </div>
    <script <?php echo atributoNonceCSP(); ?>>
        if (typeof lucide !== 'undefined') lucide.createIcons();
    </script>
</body>
</html>
