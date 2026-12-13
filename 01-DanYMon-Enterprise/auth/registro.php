<?php
// auth/registro.php — Procesamiento seguro de registro de usuarios (Rate Limit + NIST 800-63-4 + Argon2id + Canary)
require_once __DIR__ . '/seguridad.php';
iniciarSesionSegura();
aplicarCabecerasAntiCacheDinamico();

if (isset($_SESSION['usuario'])) {
    header('Location: ../index.php');
    exit();
}

require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/../logs/logger.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    validarFetchMetadataSegura(false);

    if (!$conexion || !$conectado) {
        StockMasterLogger::app('ERROR', 'Registro de Usuario', 'Base de datos no disponible durante registro');
        establecerMensajeFlash('error', 'No se pudo conectar con la base de datos. Ejecuta install.php o revisa tu archivo .env.');
        header('Location: acceso.php?action=register');
        exit();
    }

    if (!empty($_POST['hp_field'])) {
        StockMasterLogger::user('Registro de Usuario', 'Bloqueo bot por trampa honeypot', ['ip' => obtenerIpCliente()]);
        header('Location: acceso.php?action=register');
        exit();
    }

    if (!validarTokenCSRF($_POST['csrf_token'] ?? null)) {
        StockMasterLogger::user('Registro de Usuario', 'Fallo CSRF en registro', ['ip' => obtenerIpCliente()]);
        establecerMensajeFlash('error', 'Sesión o token de seguridad inválido. Por favor intenta de nuevo.');
        header('Location: acceso.php?action=register');
        exit();
    }

    $nombre       = sanitizarTextoSeguridad($_POST['username'] ?? '', 60);
    $correo       = trim((string)($_POST['email'] ?? ''));
    $pass         = (string)($_POST['password'] ?? '');
    $confirm_pass = (string)($_POST['confirm-password'] ?? '');

    if ($nombre === '' || $correo === '' || $pass === '') {
        establecerMensajeFlash('error', 'Por favor completa todos los campos requeridos.');
        header('Location: acceso.php?action=register');
        exit();
    }

    if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        establecerMensajeFlash('error', 'Por favor ingresa un correo electrónico válido.');
        header('Location: acceso.php?action=register');
        exit();
    }

    // Rate limiting anti-abuso de registro (máx. 5 intentos cada 30 min por IP/correo)
    $claveReg = 'reg|' . obtenerIpCliente();
    [$bloqReg, $segReg] = verificarRateLimit($conexion, 'registro', $claveReg, 5, 30, true);
    if ($bloqReg) {
        $minReg = max(1, (int)ceil($segReg / 60));
        establecerMensajeFlash('error', "Demasiados intentos de registro. Espera {$minReg} minuto(s) antes de intentar nuevamente.");
        header('Location: acceso.php?action=register');
        exit();
    }
    registrarIntentoRateLimit($conexion, 'registro', $claveReg);

    [$passValida, $msgErrorPass] = validarPoliticaContrasena($pass);
    if (!$passValida) {
        establecerMensajeFlash('error', $msgErrorPass);
        header('Location: acceso.php?action=register');
        exit();
    }

    if ($pass !== $confirm_pass) {
        establecerMensajeFlash('error', 'Las contraseñas ingresadas no coinciden. Por favor verifica ambos campos.');
        header('Location: acceso.php?action=register');
        exit();
    }

    $pass_fuerte = hashearContrasenaSegura($pass);

    $stmt = $conexion->prepare("INSERT INTO usuarios (nombre, correo, contrasena, rol) VALUES (?, ?, ?, 'standar')");
    $stmt->bind_param('sss', $nombre, $correo, $pass_fuerte);

    if ($stmt->execute()) {
        $nuevoId = $stmt->insert_id ?: $conexion->insert_id;
        $stmt->close();

        StockMasterLogger::user('Registro de Usuario', 'Registro de cuenta exitoso', ['nombre' => $nombre, 'correo' => $correo]);

        require_once __DIR__ . '/mailer.php';
        $nombreEsc = htmlspecialchars($nombre, ENT_QUOTES, 'UTF-8');
        $correoEsc = htmlspecialchars($correo, ENT_QUOTES, 'UTF-8');
        $cuerpoBienvenida = "
        <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 25px; border: 1px solid #e2e8f0; border-radius: 10px; background-color: #ffffff;'>
            <div style='text-align: center; margin-bottom: 20px;'>
                <h2 style='color: #0f172a; margin: 0;'>StockMaster POS</h2>
                <p style='color: #64748b; font-size: 13px; margin-top: 4px;'>Plataforma de Punto de Venta e Inventario</p>
            </div>
            <h3 style='color: #1e293b;'>¡Hola, {$nombreEsc}!</h3>
            <p style='color: #475569; font-size: 14px; line-height: 1.5;'>Tu cuenta ha sido creada exitosamente. Te damos la bienvenida a StockMaster POS.</p>
            <div style='background-color: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 15px; margin: 20px 0;'>
                <p style='margin: 0 0 6px 0; font-size: 13px; color: #475569;'><strong>Correo registrado:</strong> {$correoEsc}</p>
                <p style='margin: 0; font-size: 13px; color: #475569;'><strong>Nivel de acceso:</strong> Cliente</p>
            </div>
        </div>";
        StockMasterMailer::enviar($correo, '¡Bienvenido a StockMaster POS!', $cuerpoBienvenida, $nombre);

        regenerarSesionSegura();
        $ahora = time();
        inicializarCanarySesion();
        $_SESSION['ultima_actividad']            = $ahora;
        $_SESSION['creado_en']                   = $ahora;
        $_SESSION['ultima_revalidacion_usuario'] = $ahora;
        $_SESSION['usuario'] = [
            'id'         => intval($nuevoId),
            'id_usuario' => intval($nuevoId),
            'nombre'     => $nombre,
            'apellido'   => '',
            'correo'     => $correo,
            'rol'        => 'standar',
            'hash_auth'  => $pass_fuerte,
        ];

        header('Location: ../accounts/profile.php');
        exit();
    }

    $stmt->close();
    StockMasterLogger::user('Registro de Usuario', 'Fallo de registro: Correo duplicado', ['correo' => $correo]);
    establecerMensajeFlash('error', 'El correo electrónico ya se encuentra registrado. Puedes iniciar sesión o recuperar tu contraseña.');
    header('Location: acceso.php?action=register');
    exit();
}

header('Location: acceso.php?action=register');
exit();
