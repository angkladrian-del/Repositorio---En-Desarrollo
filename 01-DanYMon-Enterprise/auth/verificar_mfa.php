<?php
/**
 * auth/verificar_mfa.php — Paso 2 de Autenticación (2FA TOTP / Códigos de Respaldo)
 * StockMaster POS — Fase 20.1 (NIST SP 800-63-4 AAL2, CSP Estricto con Nonce, Anti-CSRF y Rate Limit)
 */

declare(strict_types=1);

require_once __DIR__ . '/seguridad.php';
iniciarSesionSegura();
aplicarCabecerasAntiCacheDinamico();

require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/totp.php';
require_once __DIR__ . '/../logs/logger.php';

if (isset($_SESSION['usuario'])) {
    header('Location: ../index.php');
    exit();
}

$pendiente = $_SESSION['mfa_pendiente'] ?? null;
if (!is_array($pendiente) || empty($pendiente['usuario']) || intval($pendiente['expira_en'] ?? 0) < time()) {
    unset($_SESSION['mfa_pendiente']);
    establecerMensajeFlash('error', 'Tu desafío de verificación en dos pasos expiró. Inicia sesión nuevamente.');
    header('Location: acceso.php');
    exit();
}

$datosUsuario = $pendiente['usuario'];
$idUsuario    = intval($datosUsuario['id_usuario'] ?? ($datosUsuario['id'] ?? 0));
$correo       = (string)($datosUsuario['correo'] ?? '');
$errorMfa     = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    validarFetchMetadataSegura(false);
    if (!validarTokenCSRF($_POST['csrf_token'] ?? null)) {
        $errorMfa = 'Token de seguridad CSRF inválido o expirado. Recarga e intenta de nuevo.';
    } else {
        $accionMfa = trim((string)($_POST['accion_mfa'] ?? 'verificar'));
        if ($accionMfa === 'cancelar') {
            unset($_SESSION['mfa_pendiente']);
            header('Location: acceso.php');
            exit();
        }

        $codigo = trim((string)($_POST['codigo_mfa'] ?? ''));
        $claveRl = 'mfa_u' . $idUsuario . '|' . obtenerIpCliente();
        [$bloqueado, $segRest] = verificarRateLimit($conexion ?? null, 'mfa_verify', $claveRl, 5, 10, true);
        if ($bloqueado) {
            $min = max(1, (int)ceil($segRest / 60));
            $errorMfa = "Demasiados intentos incorrectos de 2FA. Espera {$min} minuto(s) antes de volver a intentar.";
        } else {
            $resMfa = validarYConsumirCodigoMfa($conexion ?? null, $idUsuario, $codigo);
            if ($resMfa['valido']) {
                limpiarRateLimit($conexion ?? null, 'mfa_verify', $claveRl);
                unset($_SESSION['mfa_pendiente']);

                regenerarSesionSegura();
                $ahora = time();
                inicializarCanarySesion();
                $_SESSION['ultima_actividad']            = $ahora;
                $_SESSION['creado_en']                   = $ahora;
                $_SESSION['ultima_revalidacion_usuario'] = $ahora;
                $_SESSION['usuario']                     = $datosUsuario;
                $_SESSION['mfa_verificado_el']           = $ahora;

                $esAdmin = in_array(strtolower((string)($datosUsuario['rol'] ?? '')), ['admin', 'root'], true);
                $infoLog = [
                    'id_usuario' => $idUsuario,
                    'correo'     => $correo,
                    'rol'        => $datosUsuario['rol'] ?? '',
                    'metodo_2fa' => $resMfa['metodo'],
                    'origen'     => $pendiente['origen'] ?? 'password',
                ];
                if ($esAdmin) {
                    StockMasterLogger::admin('Autenticacion / MFA 2FA', 'Verificación 2FA completada con éxito', $infoLog);
                } else {
                    StockMasterLogger::user('Autenticacion / MFA 2FA', 'Verificación 2FA completada con éxito', $infoLog);
                }

                header('Location: ../index.php');
                exit();
            }

            registrarIntentoRateLimit($conexion ?? null, 'mfa_verify', $claveRl);
            StockMasterLogger::app('WARNING', 'Autenticacion / MFA 2FA', 'Código 2FA inválido o reutilizado', [
                'id_usuario' => $idUsuario,
                'motivo'     => $resMfa['metodo'] === 'replay' ? 'replay' : 'invalido',
            ]);
            usleep(400000);
            $errorMfa = ($resMfa['metodo'] === 'replay')
                ? 'Ese código ya fue utilizado. Espera al siguiente código de 6 dígitos en tu app.'
                : 'Código de verificación inválido. Ingresa los 6 dígitos de tu autenticador o un código de respaldo.';
        }
    }
}

$correoEnmascarado = preg_replace('/(^[^@]{2})[^@]*(@.*$)/', '$1***$2', $correo) ?? $correo;
$segundosRestantes = max(0, intval($pendiente['expira_en'] ?? 0) - time());
?>
<!DOCTYPE html>
<html lang="es-mx">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verificación en Dos Pasos (2FA) - StockMaster POS</title>
    <?php
        $archivosCss = ['styles', 'forms', 'auth-recovery'];
        include __DIR__ . '/../componentes/cargador_css.php';
    ?>
    <style>
        .mfa-card { max-width: 440px; width: 92%; margin: 48px auto; background: #fff; border-radius: 16px; padding: 30px 28px; box-shadow: 0 18px 45px rgba(15, 23, 42, 0.14); border: 1px solid #e2e8f0; }
        .mfa-badge { display: inline-flex; align-items: center; gap: 6px; padding: 5px 11px; border-radius: 999px; background: #eff6ff; color: #1d4ed8; font-size: 12px; font-weight: 700; margin-bottom: 14px; }
        .mfa-input { width: 100%; padding: 14px 16px; font-size: 20px; letter-spacing: 5px; text-align: center; font-weight: 800; border: 2px solid #cbd5e1; border-radius: 10px; box-sizing: border-box; text-transform: uppercase; }
        .mfa-input:focus { outline: none; border-color: #2563eb; box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.15); }
        .mfa-actions { display: flex; flex-direction: column; gap: 10px; margin-top: 18px; }
        .mfa-btn-primary { width: 100%; padding: 13px; border: 0; border-radius: 10px; background: #175391; color: #fff; font-weight: 800; font-size: 14px; cursor: pointer; }
        .mfa-btn-secondary { width: 100%; padding: 10px; border: 1px solid #cbd5e1; border-radius: 10px; background: #f8fafc; color: #475569; font-weight: 700; font-size: 13px; cursor: pointer; }
    </style>
</head>
<body class="body-acceso">
    <main class="mfa-card">
        <div class="mfa-badge">🔐 Protección 2FA TOTP (RFC 6238)</div>
        <h1 style="margin: 0 0 8px; font-size: 22px; color: #0f172a;">Verificación en dos pasos</h1>
        <p style="margin: 0 0 18px; font-size: 13.5px; color: #475569; line-height: 1.5;">
            Cuenta: <strong><?php echo htmlspecialchars($correoEnmascarado, ENT_QUOTES, 'UTF-8'); ?></strong>.<br>
            Ingresa el código de <strong>6 dígitos</strong> de tu app autenticadora o uno de tus <strong>códigos de respaldo</strong> (<code>XXXX-XXXX</code>).
        </p>

        <?php if ($errorMfa !== ''): ?>
            <div class="alerta-box error" style="margin-bottom: 14px; font-size: 13px; padding: 10px 12px;">
                <?php echo htmlspecialchars($errorMfa, ENT_QUOTES, 'UTF-8'); ?>
            </div>
        <?php endif; ?>

        <form method="post" action="verificar_mfa.php" autocomplete="off">
            <?php echo campoTokenCSRF(); ?>
            <input type="hidden" name="accion_mfa" value="verificar">
            <label for="codigo_mfa" style="display:block; font-size:12.5px; font-weight:700; color:#334155; margin-bottom:6px;">Código de verificación</label>
            <input type="text" id="codigo_mfa" name="codigo_mfa" class="mfa-input" maxlength="12" inputmode="text" placeholder="000000" autofocus required>
            <div class="mfa-actions">
                <button type="submit" class="mfa-btn-primary">Verificar e Iniciar Sesión</button>
            </div>
        </form>

        <form method="post" action="verificar_mfa.php" style="margin-top: 10px;">
            <?php echo campoTokenCSRF(); ?>
            <input type="hidden" name="accion_mfa" value="cancelar">
            <button type="submit" class="mfa-btn-secondary">Cancelar y volver al acceso</button>
        </form>

        <p style="margin: 14px 0 0; font-size: 11.5px; color: #64748b; text-align: center;">
            Desafío vigente por <?php echo intval(ceil($segundosRestantes / 60)); ?> min • StockMaster POS
        </p>
    </main>
</body>
</html>
