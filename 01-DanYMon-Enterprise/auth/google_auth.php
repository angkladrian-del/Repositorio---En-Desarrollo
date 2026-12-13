<?php
// auth/google_auth.php — Autenticación segura con Google Identity Services y OAuth 2.0 (+ 2FA TOTP + Canary)
require_once __DIR__ . '/seguridad.php';
iniciarSesionSegura();
aplicarCabecerasAntiCacheDinamico();
header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Método no permitido.']);
    exit();
}

validarFetchMetadataSegura(true);

require_once __DIR__ . '/config_google.php';
require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/totp.php';
require_once __DIR__ . '/../logs/logger.php';

$inputRaw  = (string)file_get_contents('php://input', false, null, 0, 32768);
$inputData = json_decode($inputRaw, true) ?: [];

$credential  = (string)($inputData['credential']   ?? $_POST['credential']   ?? '');
$accessToken = (string)($inputData['access_token'] ?? $_POST['access_token'] ?? '');

if ($credential === '' && $accessToken === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'No se recibió la credencial ni el token de autenticación de Google.']);
    exit();
}

$googleClientId = defined('GOOGLE_CLIENT_ID') ? trim((string)GOOGLE_CLIENT_ID) : '';
if ($googleClientId === '' || esValorCredencialInvalido($googleClientId)) {
    http_response_code(503);
    echo json_encode(['success' => false, 'message' => 'El acceso con Google no está configurado en este servidor.']);
    exit();
}

$email = '';
$emailVerified = false;
$nombre = '';
$apellido = '';

if ($accessToken !== '') {
    $respTokenRaw = ejecutarPeticionHttpSegura('https://oauth2.googleapis.com/tokeninfo?access_token=' . urlencode($accessToken), ['timeout' => 10]);
    if ($respTokenRaw === null) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'El token de Google no es válido o ha expirado.']);
        exit();
    }
    $tokenInfo = json_decode($respTokenRaw, true) ?: [];
    $tokenAud  = (string)($tokenInfo['aud'] ?? ($tokenInfo['azp'] ?? ''));
    if ($tokenAud !== $googleClientId) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'El token de Google no coincide con el Client ID de StockMaster POS.']);
        exit();
    }
    $email = trim((string)($tokenInfo['email'] ?? ''));
    $emailVerified = (($tokenInfo['email_verified'] ?? false) === true || ($tokenInfo['email_verified'] ?? '') === 'true');

    $respUserRaw = ejecutarPeticionHttpSegura('https://www.googleapis.com/oauth2/v3/userinfo', [
        'timeout' => 10,
        'headers' => ['Authorization: Bearer ' . $accessToken],
    ]);
    if ($respUserRaw !== null) {
        $userInfo = json_decode($respUserRaw, true) ?: [];
        $nombre   = sanitizarTextoSeguridad((string)($userInfo['given_name'] ?? ($userInfo['name'] ?? '')), 60);
        $apellido = sanitizarTextoSeguridad((string)($userInfo['family_name'] ?? ''), 60);
        if ($email === '') {
            $email = trim((string)($userInfo['email'] ?? ''));
            $emailVerified = (($userInfo['email_verified'] ?? false) === true || ($userInfo['email_verified'] ?? '') === 'true');
        }
    }
    if ($nombre === '') {
        $nombre = $email !== '' ? explode('@', $email)[0] : 'Usuario Google';
    }
} else {
    $respRaw = ejecutarPeticionHttpSegura('https://oauth2.googleapis.com/tokeninfo?id_token=' . urlencode($credential), ['timeout' => 10]);
    if ($respRaw === null) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'El token de Google no es válido o ha expirado.']);
        exit();
    }
    $payload = json_decode($respRaw, true) ?: [];
    if ((string)($payload['aud'] ?? '') !== $googleClientId) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'El token de Google no coincide con el Client ID de StockMaster POS.']);
        exit();
    }
    $email = trim((string)($payload['email'] ?? ''));
    $emailVerified = (($payload['email_verified'] ?? false) === true || ($payload['email_verified'] ?? '') === 'true');
    $nombre   = sanitizarTextoSeguridad((string)($payload['given_name'] ?? ($payload['name'] ?? 'Usuario Google')), 60);
    $apellido = sanitizarTextoSeguridad((string)($payload['family_name'] ?? ''), 60);
}

if ($email === '' || !$emailVerified || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'El correo electrónico de Google no está verificado.']);
    exit();
}

if (!isset($conexion) || !$conexion || $conexion->connect_error) {
    http_response_code(503);
    echo json_encode(['success' => false, 'message' => 'Base de datos temporalmente no disponible.']);
    exit();
}

$stmt = $conexion->prepare("SELECT id_usuario, nombre, apellido, correo, contrasena, rol FROM usuarios WHERE correo = ? LIMIT 1");
$stmt->bind_param('s', $email);
$stmt->execute();
$res = $stmt->get_result();

if ($res && $res->num_rows === 1) {
    $usuario = $res->fetch_assoc();
    $stmt->close();

    $datosSesionUsuario = [
        'id'         => intval($usuario['id_usuario']),
        'id_usuario' => intval($usuario['id_usuario']),
        'nombre'     => $usuario['nombre'],
        'apellido'   => $usuario['apellido'] ?? '',
        'correo'     => $usuario['correo'] ?? $email,
        'rol'        => $usuario['rol'],
        'hash_auth'  => $usuario['contrasena'],
    ];

    if (usuarioTieneMfaActivo($conexion, intval($usuario['id_usuario']))) {
        regenerarSesionSegura();
        $_SESSION['mfa_pendiente'] = [
            'usuario'   => $datosSesionUsuario,
            'origen'    => 'google',
            'expira_en' => time() + 300,
        ];
        echo json_encode(['success' => true, 'mfa_required' => true, 'message' => 'Verificación en dos pasos requerida.', 'redirect' => 'verificar_mfa.php']);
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
    $infoLog = ['correo' => $email, 'id_usuario' => $usuario['id_usuario'], 'rol' => $usuario['rol'], 'metodo' => 'Google SSO'];
    if ($esAdmin) {
        StockMasterLogger::admin('Autenticacion / Google', 'Inicio de sesion exitoso con Google', $infoLog);
    } else {
        StockMasterLogger::user('Autenticacion / Google', 'Inicio de sesion exitoso con Google', $infoLog);
    }

    echo json_encode(['success' => true, 'message' => '¡Bienvenido de nuevo, ' . htmlspecialchars((string)$usuario['nombre'], ENT_QUOTES, 'UTF-8') . '!', 'redirect' => '../index.php']);
    exit();
}

$stmt->close();

$passHash      = hashearContrasenaSegura(bin2hex(random_bytes(16)));
$rolPorDefecto = 'standar';
$stmtInsert    = $conexion->prepare("INSERT INTO usuarios (nombre, apellido, correo, contrasena, rol) VALUES (?, ?, ?, ?, ?)");
$stmtInsert->bind_param('sssss', $nombre, $apellido, $email, $passHash, $rolPorDefecto);

if ($stmtInsert->execute()) {
    $nuevoId = $stmtInsert->insert_id;
    $stmtInsert->close();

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
        'apellido'   => $apellido,
        'correo'     => $email,
        'rol'        => $rolPorDefecto,
        'hash_auth'  => $passHash,
    ];

    StockMasterLogger::user('Registro de Usuario / Google', 'Registro mediante Google SSO', ['id_usuario' => $nuevoId, 'correo' => $email]);
    echo json_encode(['success' => true, 'message' => '¡Cuenta creada exitosamente con Google!', 'redirect' => '../index.php']);
    exit();
}

$stmtInsert->close();
http_response_code(500);
echo json_encode(['success' => false, 'message' => 'No se pudo completar el registro con Google.']);
