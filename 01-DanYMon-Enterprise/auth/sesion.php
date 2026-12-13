<?php
// auth/sesion.php — Procesamiento seguro de inicio de sesión (Argon2id + Rate Limit + 2FA TOTP + Canary Dual-Stack)
require_once __DIR__ . '/seguridad.php';
iniciarSesionSegura();
aplicarCabecerasAntiCacheDinamico();

if (isset($_SESSION['usuario'])) {
    header('Location: ../index.php');
    exit();
}

require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/totp.php';
require_once __DIR__ . '/../logs/logger.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    validarFetchMetadataSegura(false);

    if (!$conexion || !$conectado) {
        StockMasterLogger::app('ERROR', 'Autenticacion / Login', 'Base de datos no disponible durante login');
        establecerMensajeFlash('error', 'No se pudo conectar con la base de datos. Si es una instalación nueva, ejecuta install.php o revisa tu archivo .env.');
        header('Location: acceso.php');
        exit();
    }

    if (!empty($_POST['hp_field'])) {
        StockMasterLogger::user('Autenticacion / Login', 'Bloqueo bot por trampa honeypot', ['ip' => obtenerIpCliente()]);
        header('Location: acceso.php');
        exit();
    }

    if (!validarTokenCSRF($_POST['csrf_token'] ?? null)) {
        StockMasterLogger::user('Autenticacion / Login', 'Fallo CSRF en inicio de sesion', ['ip' => obtenerIpCliente()]);
        establecerMensajeFlash('error', 'Sesión o token de seguridad inválido. Por favor intenta nuevamente.');
        header('Location: acceso.php');
        exit();
    }

    $correo   = trim((string)($_POST['email'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if ($correo === '' || $password === '') {
        establecerMensajeFlash('error', 'Por favor ingresa tu correo y contraseña.');
        header('Location: acceso.php');
        exit();
    }

    [$bloqueado, $segundosRestantes] = verificarRateLimit($conexion, 'login', $correo, 5, 15);
    if ($bloqueado) {
        $minutos = max(1, (int)ceil($segundosRestantes / 60));
        StockMasterLogger::user('Autenticacion / Login', 'Bloqueo temporal por Rate Limit', ['correo' => $correo, 'espera' => $segundosRestantes]);
        establecerMensajeFlash('error', "Demasiados intentos fallidos. Por seguridad intenta de nuevo en {$minutos} minuto(s).");
        header('Location: acceso.php');
        exit();
    }

    $stmt = $conexion->prepare("SELECT id_usuario, nombre, apellido, correo, contrasena, rol FROM usuarios WHERE correo = ? LIMIT 1");
    $stmt->bind_param('s', $correo);
    $stmt->execute();
    $resultado = $stmt->get_result();

    $usuario = null;
    if ($resultado && $resultado->num_rows === 1) {
        $usuario = $resultado->fetch_assoc();
        $hashComparar = (string)$usuario['contrasena'];
    } else {
        $hashComparar = '$argon2id$v=19$m=65536,t=4,p=2$ZHVtbXlzYWx0Zm9ydGltaW5n$fictitioushashfortimingattackmitigation123456';
    }
    $stmt->close();

    if (password_verify($password, $hashComparar) && $usuario !== null) {
        limpiarRateLimit($conexion, 'login', $correo);

        $algoritmoObjetivo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
        if (password_needs_rehash($usuario['contrasena'], $algoritmoObjetivo, ['memory_cost' => 65536, 'time_cost' => 4, 'threads' => 2])) {
            $nuevoHash = hashearContrasenaSegura($password);
            $stmtRehash = $conexion->prepare("UPDATE usuarios SET contrasena = ? WHERE id_usuario = ?");
            if ($stmtRehash) {
                $stmtRehash->bind_param('si', $nuevoHash, $usuario['id_usuario']);
                $stmtRehash->execute();
                $stmtRehash->close();
                $usuario['contrasena'] = $nuevoHash;
            }
        }

        $datosSesionUsuario = [
            'id'         => intval($usuario['id_usuario']),
            'id_usuario' => intval($usuario['id_usuario']),
            'nombre'     => $usuario['nombre'],
            'apellido'   => $usuario['apellido'] ?? '',
            'correo'     => $usuario['correo'] ?? $correo,
            'rol'        => $usuario['rol'],
            'hash_auth'  => $usuario['contrasena'],
        ];

        // Fase 20.1: Interceptar 2FA TOTP si el usuario lo tiene habilitado
        if (usuarioTieneMfaActivo($conexion, intval($usuario['id_usuario']))) {
            regenerarSesionSegura();
            $_SESSION['mfa_pendiente'] = [
                'usuario'   => $datosSesionUsuario,
                'origen'    => 'password',
                'expira_en' => time() + 300,
            ];
            header('Location: verificar_mfa.php');
            exit();
        }

        regenerarSesionSegura();
        $ahora = time();
        inicializarCanarySesion();
        $_SESSION['ultima_actividad']            = $ahora;
        $_SESSION['creado_en']                   = $ahora;
        $_SESSION['ultima_revalidacion_usuario'] = $ahora;
        $_SESSION['usuario']                     = $datosSesionUsuario;

        $esAdmin = in_array(strtolower((string)($usuario['rol'] ?? '')), ['admin', 'root'], true);
        $info = ['correo' => $correo, 'id_usuario' => $usuario['id_usuario'], 'nombre' => $usuario['nombre'], 'rol' => $usuario['rol']];
        if ($esAdmin) {
            StockMasterLogger::admin('Autenticacion / Login', 'Inicio de sesion exitoso', $info);
        } else {
            StockMasterLogger::user('Autenticacion / Login', 'Inicio de sesion exitoso', $info);
        }

        header('Location: ../index.php');
        exit();
    }

    registrarIntentoRateLimit($conexion, 'login', $correo);
    StockMasterLogger::user('Autenticacion / Login', 'Credenciales incorrectas', ['correo' => $correo]);
    establecerMensajeFlash('error', 'Correo o contraseña incorrectos.');
    header('Location: acceso.php');
    exit();
}

header('Location: acceso.php');
exit();
