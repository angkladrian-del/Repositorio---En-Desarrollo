<?php
// auth/seguridad.php — Módulo Central de Seguridad Enterprise (v3.0 / 22 Fases)
// StockMaster POS — OWASP Top 10:2025, ASVS 5.0, PCI DSS 4.0.1, NIST SP 800-63-4
if (basename($_SERVER['PHP_SELF'] ?? '') === basename(__FILE__)) {
    http_response_code(403);
    exit('Acceso directo no permitido.');
}

if (is_file(__DIR__ . '/entorno.php')) {
    require_once __DIR__ . '/entorno.php';
}

if (!defined('STOCKMASTER_APP_VERSION')) {
    define('STOCKMASTER_APP_VERSION', '3.0.0');
}
if (!defined('APP_VERSION')) {
    define('APP_VERSION', STOCKMASTER_APP_VERSION);
}

if (!defined('ROLES_ADMIN_BASE')) {
    define('ROLES_ADMIN_BASE', ['admin', 'root']);
}
if (!defined('ROLES_ADMIN_AMPLIADOS')) {
    define('ROLES_ADMIN_AMPLIADOS', ['admin', 'root', 'superadmin', 'super_admin']);
}

if (!function_exists('obtenerRolSesion')) {
    function obtenerRolSesion(): string {
        if (!isset($_SESSION['usuario']) || !is_array($_SESSION['usuario'])) {
            return '';
        }
        return strtolower(trim((string)($_SESSION['usuario']['rol'] ?? '')));
    }
}

if (!function_exists('sesionTieneRol')) {
    function sesionTieneRol($rolesUnoOMas): bool {
        $rol = obtenerRolSesion();
        if ($rol === '') {
            return false;
        }
        return is_array($rolesUnoOMas)
            ? in_array($rol, $rolesUnoOMas, true)
            : $rol === $rolesUnoOMas;
    }
}

if (!function_exists('esUsuarioAdmin')) {
    function esUsuarioAdmin(): bool {
        return sesionTieneRol(ROLES_ADMIN_AMPLIADOS);
    }
}

// Desregistrar stream wrapper phar para mitigar deserialización insegura (OWASP A08)
if (in_array('phar', stream_get_wrappers(), true)) {
    @stream_wrapper_unregister('phar');
}

// =============================================================================
// 1. SESIÓN SEGURA, CANARY TOKEN DUAL-STACK Y CSP ENFORCING CON NONCES
// =============================================================================

function iniciarSesionSegura(): void {
    if (session_status() === PHP_SESSION_ACTIVE) {
        if (function_exists('emitirCabeceraCSPSegura')) {
            emitirCabeceraCSPSegura();
        }
        return;
    }

    if (headers_sent()) {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            @session_start();
        }
        return;
    }

    $esHttps = esPeticionHttps();

    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_strict_mode', '1');

    if (PHP_VERSION_ID >= 70300) {
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'domain'   => '',
            'secure'   => $esHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    } else {
        session_set_cookie_params(0, '/; samesite=Lax', '', $esHttps, true);
    }

    session_start();

    if (function_exists('emitirCabeceraCSPSegura')) {
        emitirCabeceraCSPSegura();
    }

    if (isset($_SESSION['usuario'])) {
        $ahora = time();
        $inactividadMaxima = 1800;  // 30 minutos
        $vidaMaxima        = 28800; // 8 horas

        if (isset($_SESSION['canary_token'])) {
            $canaryActual = generarCanaryToken();
            $uaActual     = generarCanaryUa();
            $famActual    = obtenerFamiliaIpCanary();

            if (!isset($_SESSION['canary_ua'])) {
                $_SESSION['canary_ua'] = $uaActual;
            }
            if (!isset($_SESSION['canary_ip_familia'])) {
                $_SESSION['canary_ip_familia'] = $famActual;
            }

            $coincidePrincipal = hash_equals((string)$_SESSION['canary_token'], $canaryActual);
            $coincideAlt = !empty($_SESSION['canary_token_alt'])
                && is_string($_SESSION['canary_token_alt'])
                && hash_equals($_SESSION['canary_token_alt'], $canaryActual);

            if (!$coincidePrincipal && !$coincideAlt) {
                $uaValido = hash_equals((string)$_SESSION['canary_ua'], $uaActual);
                $cambioFamiliaDualStack = ($famActual !== (string)$_SESSION['canary_ip_familia']);
                if ($uaValido && $cambioFamiliaDualStack && empty($_SESSION['canary_token_alt'])) {
                    $_SESSION['canary_token_alt'] = $canaryActual;
                } else {
                    error_log(sprintf(
                        '[SEC-CANARY] Sesión revocada por cambio de huella (ua_ok=%s, fam_sesion=%s, fam_actual=%s)',
                        $uaValido ? '1' : '0',
                        (string)$_SESSION['canary_ip_familia'],
                        $famActual
                    ));
                    cerrarSesionSegura();
                    return;
                }
            }
        }

        if (isset($_SESSION['ultima_actividad']) && ($ahora - $_SESSION['ultima_actividad']) > $inactividadMaxima) {
            cerrarSesionSegura();
            return;
        }
        $_SESSION['ultima_actividad'] = $ahora;

        if (!isset($_SESSION['creado_en'])) {
            $_SESSION['creado_en'] = $ahora;
        } elseif (($ahora - $_SESSION['creado_en']) > $vidaMaxima) {
            cerrarSesionSegura();
            return;
        }
    }
}

function obtenerTokenCSRF(): string {
    iniciarSesionSegura();
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function campoTokenCSRF(): string {
    $token = htmlspecialchars(obtenerTokenCSRF(), ENT_QUOTES, 'UTF-8');
    return '<input type="hidden" name="csrf_token" value="' . $token . '">';
}

function validarTokenCSRF(?string $token): bool {
    iniciarSesionSegura();
    $tokenSesion = $_SESSION['csrf_token'] ?? '';
    if (empty($token) || empty($tokenSesion) || !is_string($token) || !is_string($tokenSesion)) {
        return false;
    }
    return hash_equals($tokenSesion, $token);
}

function regenerarSesionSegura(): void {
    iniciarSesionSegura();
    session_regenerate_id(true);
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function cerrarSesionSegura(): void {
    iniciarSesionSegura();
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        if (PHP_VERSION_ID >= 70300) {
            setcookie(session_name(), '', [
                'expires'  => time() - 42000,
                'path'     => $params['path'] ?? '/',
                'domain'   => $params['domain'] ?? '',
                'secure'   => $params['secure'] ?? false,
                'httponly' => $params['httponly'] ?? true,
                'samesite' => $params['samesite'] ?? 'Lax',
            ]);
        } else {
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }

    if (!headers_sent()) {
        header('Clear-Site-Data: "cache", "cookies", "storage"');
    }
}

function normalizarUserAgentCanary(string $ua): string {
    $ua = trim($ua);
    if ($ua === '') {
        return 'empty_ua';
    }
    $navegador = 'desconocido';
    if (preg_match('/EdgA?\/(\d+)/i', $ua, $m)) {
        $navegador = 'edge:' . $m[1];
    } elseif (preg_match('/OPR\/(\d+)/i', $ua, $m)) {
        $navegador = 'opera:' . $m[1];
    } elseif (preg_match('/SamsungBrowser\/(\d+)/i', $ua, $m)) {
        $navegador = 'samsung:' . $m[1];
    } elseif (preg_match('/Firefox\/(\d+)/i', $ua, $m) || preg_match('/FxiOS\/(\d+)/i', $ua, $m)) {
        $navegador = 'firefox:' . $m[1];
    } elseif (preg_match('/(?:Chrome|CriOS)\/(\d+)/i', $ua, $m)) {
        $navegador = 'chrome:' . $m[1];
    } elseif (preg_match('/Version\/(\d+).*Safari/i', $ua, $m)) {
        $navegador = 'safari:' . $m[1];
    } else {
        $navegador = substr(hash('sha256', $ua), 0, 16);
    }

    $familiaSo = 'otro';
    if (stripos($ua, 'Windows') !== false) {
        $familiaSo = 'win';
    } elseif (stripos($ua, 'Android') !== false || stripos($ua, 'Linux') !== false || stripos($ua, 'X11') !== false) {
        $familiaSo = 'linux_android';
    } elseif (stripos($ua, 'iPhone') !== false || stripos($ua, 'iPad') !== false || stripos($ua, 'Macintosh') !== false) {
        $familiaSo = 'apple';
    }
    return $navegador . '|' . $familiaSo;
}

function obtenerSecretoCanary(): string {
    $salt = leerVariableEntorno('CANARY_SECRET', '');
    if ($salt === '') {
        static $warnEmitido = false;
        if (!$warnEmitido && esEntornoProduccion()) {
            $warnEmitido = true;
            error_log('[SEC-WARN] CANARY_SECRET no definido en producción; configure una clave aleatoria en variables de entorno.');
        }
        $salt = 'StockMasterEnterpriseSecCanarySalt2026';
    }
    return $salt;
}

function obtenerSegmentoIpCanary(string $ip): string {
    $ip = trim($ip);
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        return preg_replace('/^(\d+\.\d+\.\d+)\.\d+$/', '$1.0', $ip) ?: $ip;
    }
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
        $bin = @inet_pton($ip);
        if ($bin !== false && strlen($bin) === 16) {
            return bin2hex(substr($bin, 0, 6));
        }
    }
    return $ip;
}

function obtenerFamiliaIpCanary(?string $ip = null): string {
    $ipEval = $ip ?? obtenerIpCliente();
    if (filter_var($ipEval, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
        return 'v6';
    }
    if (filter_var($ipEval, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        return 'v4';
    }
    return 'other';
}

function generarCanaryUa(): string {
    $uaNorm = normalizarUserAgentCanary((string)($_SERVER['HTTP_USER_AGENT'] ?? 'Unknown_UA'));
    return hash_hmac('sha256', 'ua|' . $uaNorm, obtenerSecretoCanary());
}

function generarCanaryToken(): string {
    $uaNorm     = normalizarUserAgentCanary((string)($_SERVER['HTTP_USER_AGENT'] ?? 'Unknown_UA'));
    $ipSegmento = obtenerSegmentoIpCanary(obtenerIpCliente());
    return hash_hmac('sha256', $uaNorm . '|' . $ipSegmento, obtenerSecretoCanary());
}

function inicializarCanarySesion(): void {
    $_SESSION['canary_token']      = generarCanaryToken();
    $_SESSION['canary_ua']         = generarCanaryUa();
    $_SESSION['canary_ip_familia'] = obtenerFamiliaIpCanary();
    unset($_SESSION['canary_token_alt']);
}

// =============================================================================
// 2. ENTORNO, HTTPS, PROXY CLOUDFLARE/RENDER Y RBAC
// =============================================================================

function esEntornoProduccion(): bool {
    $appEnv = strtolower(trim(leerVariableEntorno('APP_ENV', '')));
    return ($appEnv === 'production')
        || (leerVariableEntorno('RENDER', '') !== '')
        || (leerVariableEntorno('RENDER_SERVICE_ID', '') !== '')
        || (leerVariableEntorno('KOYEB_APP_NAME', '') !== '');
}

function esPeticionHttps(): bool {
    if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443) {
        return true;
    }
    $detrasDeProxy = !empty(getenv('RENDER'))
        || !empty(getenv('RENDER_SERVICE_ID'))
        || !empty(getenv('KOYEB_APP_NAME'))
        || !empty(getenv('TRUSTED_PROXY'))
        || !empty(getenv('CLOUDFLARE_PROXY'));
    if ($detrasDeProxy) {
        $proto = strtolower(trim((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')));
        if ($proto !== '') {
            $primero = trim(explode(',', $proto)[0]);
            if ($primero === 'https') {
                return true;
            }
        }
        return strtolower((string)($_SERVER['HTTP_X_FORWARDED_SSL'] ?? '')) === 'on';
    }
    return false;
}

function esIpLoopbackReal(): bool {
    if (esEntornoProduccion()) {
        return false;
    }
    $remoteAddr = trim((string)($_SERVER['REMOTE_ADDR'] ?? ''));
    return in_array($remoteAddr, ['127.0.0.1', '::1'], true);
}

function esValorCredencialInvalido(?string $valor): bool {
    $v = trim((string)$valor);
    if ($v === '') {
        return true;
    }
    $lower = strtolower($v);
    return str_contains($lower, 'placeholder')
        || str_contains($lower, 'cambiar')
        || str_starts_with($lower, 'tu_')
        || str_starts_with($lower, 'your_');
}

function exigirAccesoAdmin($conexion = null, bool $comoJson = false, string $urlRedireccion = '../index.php', bool $permitirSuperRoles = false): bool {
    iniciarSesionSegura();
    aplicarCabecerasAntiCacheDinamico();

    if ($conexion && function_exists('revalidarUsuarioSesion') && !empty($_SESSION['usuario'])) {
        revalidarUsuarioSesion($conexion);
    }

    $autorizado = false;
    if (!empty($_SESSION['usuario'])) {
        $autorizado = $permitirSuperRoles ? esUsuarioAdmin() : sesionTieneRol(ROLES_ADMIN_BASE);
    }

    if ($autorizado) {
        return true;
    }

    $msg = 'Acceso denegado. Se requieren permisos de administrador.';
    if ($comoJson) {
        if (!headers_sent()) {
            http_response_code(empty($_SESSION['usuario']) ? 401 : 403);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode(['ok' => false, 'success' => false, 'error' => $msg, 'message' => $msg], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if (!headers_sent()) {
        header('Location: ' . $urlRedireccion);
    }
    exit;
}

function exigirAdminExportacion(?mysqli $conexion = null): void {
    iniciarSesionSegura();

    $revalidacionOk = true;
    if ($conexion !== null && !empty($_SESSION['usuario'])) {
        $revalidacionOk = revalidarUsuarioSesion($conexion);
    }

    if ($revalidacionOk && !empty($_SESSION['usuario']) && sesionTieneRol(ROLES_ADMIN_BASE)) {
        return;
    }

    if (!headers_sent()) {
        aplicarCabecerasAntiCacheDinamico();
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
    }
    echo 'Acceso denegado.';
    exit;
}

function verificarFailClosedBootstrap(): void {
    if (!esEntornoProduccion()) {
        return;
    }

    $cloudHost = leerPrimeraVariableEntorno(['REMOTE_DB_HOST', 'TIDB_HOST', 'CLOUD_DB_HOST', 'DB_HOST'], '');
    $cloudUser = leerPrimeraVariableEntorno(['REMOTE_DB_USER', 'TIDB_USER', 'CLOUD_DB_USER', 'DB_USER'], '');
    $cloudPass = leerPrimeraVariableEntorno(['REMOTE_DB_PASSWORD', 'TIDB_PASSWORD', 'CLOUD_DB_PASSWORD', 'DB_PASSWORD'], '');

    $dbUrl = leerPrimeraVariableEntorno(['DATABASE_URL', 'TIDB_URL'], '');
    if ($dbUrl !== '') {
        $partes = @parse_url($dbUrl);
        if (is_array($partes)) {
            if ($cloudHost === '' && !empty($partes['host'])) {
                $cloudHost = trim((string)$partes['host']);
            }
            if ($cloudUser === '' && !empty($partes['user'])) {
                $cloudUser = urldecode((string)$partes['user']);
            }
            if ($cloudPass === '' && isset($partes['pass'])) {
                $cloudPass = urldecode((string)$partes['pass']);
            }
        }
    }

    foreach (['REMOTE_DB_HOST' => $cloudHost, 'REMOTE_DB_USER' => $cloudUser, 'REMOTE_DB_PASSWORD' => $cloudPass] as $nombre => $valor) {
        if (esValorCredencialInvalido($valor)) {
            http_response_code(500);
            error_log("[FATAL - Fail-Closed Bootstrap] Secreto crítico {$nombre} no configurado para producción.");
            exit('Error de configuración del sistema: el entorno no cumple con los requisitos mínimos de seguridad.');
        }
    }
}

// =============================================================================
// 3. CONTRASEÑAS (ARGON2ID + NIST SP 800-63-4)
// =============================================================================

function hashearContrasenaSegura(string $password): string {
    if (defined('PASSWORD_ARGON2ID')) {
        return password_hash($password, PASSWORD_ARGON2ID, [
            'memory_cost' => 65536,
            'time_cost'   => 4,
            'threads'     => 2,
        ]);
    }
    return password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
}

function validarPoliticaContrasena(string $password): array {
    $longitud = mb_strlen($password, 'UTF-8');
    if ($longitud < 12) {
        return [false, 'La contraseña debe tener al menos 12 caracteres (estándar NIST SP 800-63-4).'];
    }
    if ($longitud > 128) {
        return [false, 'La contraseña no puede exceder los 128 caracteres.'];
    }

    static $comunes = [
        '123456789012', '1234567890123', 'password1234', 'password123!',
        'qwerty123456', 'qwertyuiop12', 'admin1234567', 'administrador',
        'contrasena12', 'contraseña12', 'stockmaster1', 'stockmaster12',
        'iloveyou1234', 'welcome12345', 'letmein12345', 'abc123456789',
        '000000000000', '111111111111', 'passw0rd1234', 'p@ssw0rd1234',
    ];
    $norm = strtolower(preg_replace('/\s+/', '', $password) ?? '');
    if (in_array($norm, $comunes, true)) {
        return [false, 'Esa contraseña aparece en listas de claves filtradas comunes. Elige una frase única más segura.'];
    }
    if (preg_match('/^(.)\1{11,}$/u', $password) || preg_match('/^(.{2})\1{5,}$/u', $password)) {
        return [false, 'La contraseña es demasiado predecible (caracteres repetidos). Combina varias palabras o caracteres.'];
    }
    return [true, ''];
}

// =============================================================================
// 4. IP CLIENTE (CLOUDFLARE CIDRs) Y RATE LIMITING
// =============================================================================

function esIpEnCidr(string $ip, string $cidr): bool {
    if (!str_contains($cidr, '/')) {
        return $ip === $cidr;
    }
    [$red, $prefijoStr] = explode('/', $cidr, 2);
    $ipBin  = @inet_pton($ip);
    $redBin = @inet_pton($red);
    if ($ipBin === false || $redBin === false || strlen($ipBin) !== strlen($redBin)) {
        return false;
    }
    $maxBits = strlen($ipBin) * 8;
    $bits = intval($prefijoStr);
    if ($bits < 0 || $bits > $maxBits) {
        return false;
    }
    $bytesCompletos = intdiv($bits, 8);
    $bitsRestantes  = $bits % 8;
    if ($bytesCompletos > 0 && substr($ipBin, 0, $bytesCompletos) !== substr($redBin, 0, $bytesCompletos)) {
        return false;
    }
    if ($bitsRestantes > 0) {
        $mascara = (~((1 << (8 - $bitsRestantes)) - 1)) & 0xFF;
        if ((ord($ipBin[$bytesCompletos]) & $mascara) !== (ord($redBin[$bytesCompletos]) & $mascara)) {
            return false;
        }
    }
    return true;
}

function esIpProxyCloudflare(string $ip): bool {
    static $rangosCloudflare = [
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
        '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
        '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
        '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
        '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
    ];
    foreach ($rangosCloudflare as $cidr) {
        if (esIpEnCidr($ip, $cidr)) {
            return true;
        }
    }
    return false;
}

function obtenerIpCliente(): string {
    $remoteIp = trim((string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'));
    if (!filter_var($remoteIp, FILTER_VALIDATE_IP)) {
        $remoteIp = '127.0.0.1';
    }

    $enRender = !empty(getenv('RENDER')) || !empty(getenv('RENDER_SERVICE_ID'));
    $detrasDeCloudflare = $enRender || !empty(getenv('CLOUDFLARE_PROXY'));
    $detrasDeProxy = $detrasDeCloudflare || !empty(getenv('KOYEB_APP_NAME')) || !empty(getenv('TRUSTED_PROXY'));

    if ($detrasDeProxy) {
        if ($detrasDeCloudflare) {
            foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_TRUE_CLIENT_IP'] as $hdrCf) {
                if (!empty($_SERVER[$hdrCf])) {
                    $cfIp = trim((string)$_SERVER[$hdrCf]);
                    if (filter_var($cfIp, FILTER_VALIDATE_IP)) {
                        return $cfIp;
                    }
                }
            }
        }
        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $partes = array_values(array_filter(array_map('trim', explode(',', (string)$_SERVER['HTTP_X_FORWARDED_FOR']))));
            $ultimaValida = null;
            for ($i = count($partes) - 1; $i >= 0; $i--) {
                $candidata = $partes[$i];
                if (!filter_var($candidata, FILTER_VALIDATE_IP)) {
                    continue;
                }
                if ($ultimaValida === null) {
                    $ultimaValida = $candidata;
                }
                if (!filter_var($candidata, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                    continue;
                }
                if ($detrasDeCloudflare && esIpProxyCloudflare($candidata)) {
                    continue;
                }
                return $candidata;
            }
            if ($ultimaValida !== null) {
                return $ultimaValida;
            }
        }
    }
    return $remoteIp;
}

function verificarRateLimit($conexion, string $tipo, string $identificador, int $maxIntentos = 5, int $minutosVentana = 15, bool $verificarIp = true): array {
    if (!$conexion || (isset($conexion->connect_error) && $conexion->connect_error)) {
        return [false, 0];
    }

    if (mt_rand(1, 40) === 1) {
        @$conexion->query("DELETE FROM rate_limiting_intentos WHERE creado_el < DATE_SUB(NOW(), INTERVAL 24 HOUR)");
    }

    $ip = obtenerIpCliente();
    $esLocalhost = esIpLoopbackReal();
    $ventana = date('Y-m-d H:i:s', time() - ($minutosVentana * 60));
    $identificadorNorm = trim(mb_strtolower($identificador, 'UTF-8'));

    $stmt = @$conexion->prepare("SELECT COUNT(*) as total, MAX(creado_el) as ultimo FROM rate_limiting_intentos WHERE tipo = ? AND LOWER(identificador) = ? AND creado_el >= ?");
    if (!$stmt) {
        if (($conexion->errno ?? 0) === 1146) {
            @$conexion->query("CREATE TABLE IF NOT EXISTS rate_limiting_intentos (
                id INT AUTO_INCREMENT PRIMARY KEY,
                ip VARCHAR(45) NOT NULL,
                identificador VARCHAR(255) NOT NULL,
                tipo VARCHAR(50) NOT NULL,
                creado_el DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_busqueda (tipo, identificador, ip, creado_el)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");
            $stmt = @$conexion->prepare("SELECT COUNT(*) as total, MAX(creado_el) as ultimo FROM rate_limiting_intentos WHERE tipo = ? AND LOWER(identificador) = ? AND creado_el >= ?");
        }
        if (!$stmt) {
            return [false, 0];
        }
    }

    $stmt->bind_param('sss', $tipo, $identificadorNorm, $ventana);
    $stmt->execute();
    $res = $stmt->get_result();
    $fila = $res ? $res->fetch_assoc() : null;
    $stmt->close();

    if (intval($fila['total'] ?? 0) >= $maxIntentos) {
        $expiraEn = strtotime($fila['ultimo'] ?? 'now') + ($minutosVentana * 60);
        return [true, max(1, $expiraEn - time())];
    }

    if ($verificarIp && !$esLocalhost && $tipo !== 'recuperar_pass') {
        $maxIntentosIp = max(30, $maxIntentos * 6);
        $stmtIp = @$conexion->prepare("SELECT COUNT(*) as total_ip, MAX(creado_el) as ultimo_ip FROM rate_limiting_intentos WHERE tipo = ? AND ip = ? AND creado_el >= ?");
        if ($stmtIp) {
            $stmtIp->bind_param('sss', $tipo, $ip, $ventana);
            $stmtIp->execute();
            $resIp = $stmtIp->get_result();
            $filaIp = $resIp ? $resIp->fetch_assoc() : null;
            $stmtIp->close();

            if (intval($filaIp['total_ip'] ?? 0) >= $maxIntentosIp) {
                $expiraEn = strtotime($filaIp['ultimo_ip'] ?? 'now') + ($minutosVentana * 60);
                return [true, max(1, $expiraEn - time())];
            }
        }
    }

    return [false, 0];
}

function registrarIntentoRateLimit($conexion, string $tipo, string $identificador): void {
    if (!$conexion || (isset($conexion->connect_error) && $conexion->connect_error)) {
        return;
    }
    $ip = obtenerIpCliente();
    $identificadorNorm = trim(mb_strtolower($identificador, 'UTF-8'));
    $stmt = @$conexion->prepare("INSERT INTO rate_limiting_intentos (ip, identificador, tipo) VALUES (?, ?, ?)");
    if ($stmt) {
        $stmt->bind_param('sss', $ip, $identificadorNorm, $tipo);
        $stmt->execute();
        $stmt->close();
    }
}

function limpiarRateLimit($conexion, string $tipo, string $identificador): void {
    if (!$conexion || (isset($conexion->connect_error) && $conexion->connect_error)) {
        return;
    }
    $identificadorNorm = trim(mb_strtolower($identificador, 'UTF-8'));
    $stmt = @$conexion->prepare("DELETE FROM rate_limiting_intentos WHERE tipo = ? AND LOWER(identificador) = ?");
    if ($stmt) {
        $stmt->bind_param('ss', $tipo, $identificadorNorm);
        $stmt->execute();
        $stmt->close();
    }
}

// =============================================================================
// 5. MENSAJES FLASH, REVALIDACIÓN, DTO Y SANITIZACIÓN
// =============================================================================

function establecerMensajeFlash(string $tipo, string $mensaje): void {
    iniciarSesionSegura();
    $_SESSION['flash_alerta'] = ['tipo' => $tipo, 'mensaje' => $mensaje];
}

function obtenerMensajeFlash(): ?array {
    iniciarSesionSegura();
    if (isset($_SESSION['flash_alerta'])) {
        $flash = $_SESSION['flash_alerta'];
        unset($_SESSION['flash_alerta']);
        return $flash;
    }
    return null;
}

function revalidarUsuarioSesion($conexion, bool $forzar = false): bool {
    if (!isset($_SESSION['usuario'])) {
        return false;
    }
    if (!$conexion || (isset($conexion->connect_error) && $conexion->connect_error)) {
        return true;
    }

    $idUsuario = intval($_SESSION['usuario']['id_usuario'] ?? ($_SESSION['usuario']['id'] ?? 0));
    if ($idUsuario <= 0) {
        cerrarSesionSegura();
        return false;
    }

    $ahora = time();
    if (!$forzar && isset($_SESSION['ultima_revalidacion_usuario']) && ($ahora - $_SESSION['ultima_revalidacion_usuario']) < 60) {
        return true;
    }

    $stmt = @$conexion->prepare("SELECT id_usuario, rol, contrasena FROM usuarios WHERE id_usuario = ? LIMIT 1");
    if (!$stmt) {
        return true;
    }

    $stmt->bind_param('i', $idUsuario);
    $stmt->execute();
    $res = $stmt->get_result();

    if (!$res || $res->num_rows !== 1) {
        $stmt->close();
        cerrarSesionSegura();
        return false;
    }

    $fila = $res->fetch_assoc();
    $stmt->close();

    $rolActualBd = strtolower((string)($fila['rol'] ?? 'standar'));
    if ($rolActualBd !== strtolower((string)($_SESSION['usuario']['rol'] ?? 'standar'))) {
        $_SESSION['usuario']['rol'] = $rolActualBd;
    }

    if (!empty($_SESSION['usuario']['hash_auth']) && !hash_equals((string)$_SESSION['usuario']['hash_auth'], (string)$fila['contrasena'])) {
        cerrarSesionSegura();
        return false;
    }

    $_SESSION['ultima_revalidacion_usuario'] = $ahora;
    return true;
}

function filtrarParametrosDTO(array $datosEntrada, array $camposPermitidos): array {
    $salida = [];
    foreach ($camposPermitidos as $campo) {
        if (array_key_exists($campo, $datosEntrada)) {
            $salida[$campo] = $datosEntrada[$campo];
        }
    }
    return $salida;
}

function sanitizarIdentificadorSQL(string $identificador, array $permitidos, string $defecto): string {
    $limpio = trim($identificador);
    return in_array($limpio, $permitidos, true) ? $limpio : $defecto;
}

function validarRangoNumerico($valor, $minimo = 0, $maximo = PHP_INT_MAX, $defecto = 0) {
    if (!is_numeric($valor)) {
        return $defecto;
    }
    $num = (is_float($minimo) || is_float($maximo)) ? floatval($valor) : intval($valor);
    return ($num < $minimo || $num > $maximo) ? $defecto : $num;
}

function sanitizarTextoSeguridad(?string $dato, int $longitudMaxima = 255): string {
    $limpio = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string)($dato ?? ''));
    $limpio = trim((string)preg_replace('/\s+/u', ' ', (string)$limpio));
    if ($longitudMaxima > 0 && mb_strlen($limpio, 'UTF-8') > $longitudMaxima) {
        $limpio = mb_substr($limpio, 0, $longitudMaxima, 'UTF-8');
    }
    return $limpio;
}

function sanitizarParaExcel($valor): string {
    if ($valor === null || $valor === '') {
        return '';
    }
    $str = trim((string)$valor);
    if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
        return "'" . $str;
    }
    return $str;
}

function validarFirmaWebhook(string $cuerpoCrudo, string $firmaRecibida, string $secretoWebhook, ?int $timestamp = null, int $toleranciaSegundos = 300): bool {
    if ($firmaRecibida === '' || $secretoWebhook === '') {
        return false;
    }
    if ($timestamp !== null) {
        if (abs(time() - $timestamp) > $toleranciaSegundos) {
            return false;
        }
        $payloadFirmar = $timestamp . '.' . $cuerpoCrudo;
    } else {
        $payloadFirmar = $cuerpoCrudo;
    }
    return hash_equals(hash_hmac('sha256', $payloadFirmar, $secretoWebhook), $firmaRecibida);
}

/**
 * Valida la firma HMAC-SHA256 oficial de Mercado Pago (`x-signature`: `ts=...,v1=...`)
 * con manifiesto `id:[data.id];request-id:[x-request-id];ts:[ts];` y ventana anti-replay.
 */
function validarFirmaWebhookMercadoPago(
    string $cabeceraXSignature,
    string $xRequestId,
    string $dataId,
    string $secretoWebhook,
    int $toleranciaSegundos = 300,
    ?int $ahoraTs = null
): bool {
    $secretoWebhook = trim($secretoWebhook);
    if ($secretoWebhook === '' || trim($cabeceraXSignature) === '') {
        return false;
    }
    $ts = null;
    $v1 = null;
    foreach (explode(',', $cabeceraXSignature) as $parte) {
        $kv = explode('=', trim($parte), 2);
        if (count($kv) !== 2) {
            continue;
        }
        $k = strtolower(trim($kv[0]));
        $v = trim($kv[1]);
        if ($k === 'ts' && ctype_digit($v)) {
            $ts = intval($v);
        } elseif ($k === 'v1' && ctype_xdigit($v)) {
            $v1 = strtolower($v);
        }
    }
    if ($ts === null || $v1 === null) {
        return false;
    }
    $now = $ahoraTs ?? time();
    if (abs($now - $ts) > $toleranciaSegundos) {
        return false;
    }
    $partesManifest = [];
    $idLimpio = strtolower(trim($dataId));
    if ($idLimpio !== '') {
        $partesManifest[] = "id:{$idLimpio};";
    }
    $reqLimpio = trim($xRequestId);
    if ($reqLimpio !== '') {
        $partesManifest[] = "request-id:{$reqLimpio};";
    }
    $partesManifest[] = "ts:{$ts};";
    $manifest = implode('', $partesManifest);

    $esperada = strtolower(hash_hmac('sha256', $manifest, $secretoWebhook));
    return hash_equals($esperada, $v1);
}

/**
 * Normaliza un correo electrónico para prevenir abuso de cupones vía sub-addressing (`+alias`)
 * o puntos en Gmail/Googlemail (OWASP OAT-011).
 */
function normalizarCorreoCanonico(?string $correo): string {
    $c = mb_strtolower(trim((string)($correo ?? '')), 'UTF-8');
    if ($c === '' || !str_contains($c, '@')) {
        return $c;
    }
    [$local, $dominio] = explode('@', $c, 2);
    if ($dominio === 'googlemail.com') {
        $dominio = 'gmail.com';
    }
    $plusPos = strpos($local, '+');
    if ($plusPos !== false) {
        $local = substr($local, 0, $plusPos);
    }
    if ($dominio === 'gmail.com') {
        $local = str_replace('.', '', $local);
    }
    return $local . '@' . $dominio;
}

function verificarIdempotenciaWebhook($conexion, string $eventoId, string $proveedor = 'webhook'): bool {
    $eventoId  = trim($eventoId);
    $proveedor = trim($proveedor) ?: 'webhook';
    if ($eventoId === '' || !$conexion || (isset($conexion->connect_error) && $conexion->connect_error)) {
        return false;
    }
    @$conexion->query("CREATE TABLE IF NOT EXISTS `webhooks_idempotencia` (
        `evento_id` VARCHAR(128) NOT NULL,
        `proveedor` VARCHAR(64) NOT NULL,
        `creado_en` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`evento_id`, `proveedor`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

    $stmt = @$conexion->prepare("INSERT INTO webhooks_idempotencia (evento_id, proveedor) VALUES (?, ?)");
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('ss', $eventoId, $proveedor);
    $exito = @$stmt->execute();
    $stmt->close();
    return (bool)$exito;
}

// =============================================================================
// 6. PROTECCIÓN EGRESS ANTI-SSRF Y DNS PINNING (OWASP A01:2025 / CWE-918)
// =============================================================================

function esIpPrivadaOReservada(string $ip): bool {
    $ip = trim($ip);
    if (!filter_var($ip, FILTER_VALIDATE_IP)) {
        return true;
    }
    if (stripos($ip, '::ffff:') === 0) {
        $v4Embed = substr($ip, 7);
        if (filter_var($v4Embed, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return esIpPrivadaOReservada($v4Embed);
        }
    }
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        return true;
    }
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        $long = ip2long($ip);
        if ($long === false) {
            return true;
        }
        $unsigned = (float)sprintf('%u', $long);
        if (($unsigned >= 2851995648.0 && $unsigned <= 2852061183.0) || ($unsigned >= 1681915904.0 && $unsigned <= 1711276031.0)) {
            return true;
        }
    } else {
        $bin = @inet_pton($ip);
        if ($bin === false || strlen($bin) !== 16) {
            return true;
        }
        $b0 = ord($bin[0]);
        $b1 = ord($bin[1]);
        if (($b0 & 0xfe) === 0xfc || ($b0 === 0xfe && ($b1 & 0xc0) === 0x80) || $b0 === 0xff) {
            return true;
        }
    }
    return false;
}

function validarUrlEgressSegura(string $url, bool $soloHttps = true, bool $resolverDns = true): array {
    $url = trim($url);
    $resBase = ['valida' => false, 'error' => '', 'host' => '', 'port' => 443, 'ips' => [], 'ip_fija' => ''];

    if ($url === '' || preg_match('/[\x00-\x1F\x7F\s]/', $url)) {
        $resBase['error'] = 'URL vacía o con caracteres de control inválidos.';
        return $resBase;
    }
    $parsed = @parse_url($url);
    if (!is_array($parsed) || empty($parsed['scheme']) || empty($parsed['host'])) {
        $resBase['error'] = 'Formato de URL inválido.';
        return $resBase;
    }
    $scheme = strtolower((string)$parsed['scheme']);
    if (!in_array($scheme, $soloHttps ? ['https'] : ['https', 'http'], true)) {
        $resBase['error'] = $soloHttps ? 'Solo se permiten URLs HTTPS seguras.' : 'Esquema de URL no permitido.';
        return $resBase;
    }
    if (isset($parsed['user']) || isset($parsed['pass'])) {
        $resBase['error'] = 'No se permiten credenciales incrustadas en la URL.';
        return $resBase;
    }
    $host = strtolower(trim((string)$parsed['host'], '[]'));
    $port = isset($parsed['port']) ? intval($parsed['port']) : ($scheme === 'https' ? 443 : 80);
    if (!in_array($port, $soloHttps ? [443] : [443, 80], true)) {
        $resBase['error'] = 'Puerto de destino no permitido para webhooks salientes.';
        return $resBase;
    }
    if (
        $host === 'localhost'
        || str_ends_with($host, '.localhost')
        || str_ends_with($host, '.local')
        || str_ends_with($host, '.internal')
        || str_ends_with($host, '.home.arpa')
        || $host === 'metadata.google.internal'
    ) {
        $resBase['error'] = 'Host interno o reservado bloqueado por política Anti-SSRF.';
        return $resBase;
    }
    if (filter_var($host, FILTER_VALIDATE_IP)) {
        if (esIpPrivadaOReservada($host)) {
            $resBase['error'] = 'Dirección IP privada, loopback o reservada bloqueada por política Anti-SSRF.';
            return $resBase;
        }
        return ['valida' => true, 'error' => '', 'host' => $host, 'port' => $port, 'ips' => [$host], 'ip_fija' => $host];
    }
    if (!str_contains($host, '.')) {
        $resBase['error'] = 'El destino debe ser un dominio público completamente calificado.';
        return $resBase;
    }

    $ipsResueltas = [];
    if ($resolverDns) {
        $registros = @dns_get_record($host, DNS_A | DNS_AAAA);
        if (is_array($registros)) {
            foreach ($registros as $reg) {
                if (!empty($reg['ip'])) $ipsResueltas[] = $reg['ip'];
                if (!empty($reg['ipv6'])) $ipsResueltas[] = $reg['ipv6'];
            }
        }
        if (empty($ipsResueltas)) {
            $listaV4 = @gethostbynamel($host);
            if (is_array($listaV4)) {
                $ipsResueltas = $listaV4;
            }
        }
        $ipsResueltas = array_values(array_unique($ipsResueltas));
        if (empty($ipsResueltas)) {
            $resBase['error'] = 'No fue posible resolver DNS público para el host indicado.';
            return $resBase;
        }
        foreach ($ipsResueltas as $ipCand) {
            if (esIpPrivadaOReservada($ipCand)) {
                $resBase['error'] = 'El dominio resuelve a una dirección IP privada o reservada (bloqueado Anti-SSRF).';
                return $resBase;
            }
        }
    }

    return [
        'valida'  => true,
        'error'   => '',
        'host'    => $host,
        'port'    => $port,
        'ips'     => $ipsResueltas,
        'ip_fija' => $ipsResueltas[0] ?? '',
    ];
}

function ejecutarPeticionHttpSegura(string $url, array $opciones = []): ?string {
    $soloHttps = array_key_exists('solo_https', $opciones) ? (bool)$opciones['solo_https'] : true;
    $check = validarUrlEgressSegura($url, $soloHttps, true);
    if (empty($check['valida']) || empty($check['ip_fija'])) {
        error_log('[Anti-SSRF] Bloqueo de petición saliente: ' . ($check['error'] ?? 'URL rechazada'));
        return null;
    }

    $host      = $check['host'];
    $port      = intval($check['port']);
    $ipDestino = $check['ip_fija'];
    $ipResolve = str_contains($ipDestino, ':') ? "[{$ipDestino}]" : $ipDestino;

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RESOLVE, ["{$host}:{$port}:{$ipResolve}"]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, intval($opciones['timeout'] ?? 10));
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, min(6, intval($opciones['timeout'] ?? 10)));
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
    if (defined('CURLOPT_PROTOCOLS_STR')) {
        curl_setopt($ch, CURLOPT_PROTOCOLS_STR, $soloHttps ? 'https' : 'https,http');
    } elseif (defined('CURLPROTO_HTTPS')) {
        curl_setopt($ch, CURLOPT_PROTOCOLS, $soloHttps ? CURLPROTO_HTTPS : (CURLPROTO_HTTPS | CURLPROTO_HTTP));
    }
    if (!empty($opciones['headers'])) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, $opciones['headers']);
    }
    if (!empty($opciones['post_data'])) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $opciones['post_data']);
    }

    $resp = curl_exec($ch);
    if (curl_errno($ch)) {
        error_log('[HTTP Egress] Error cURL: ' . curl_error($ch));
        curl_close($ch);
        return null;
    }
    curl_close($ch);
    return is_string($resp) ? $resp : null;
}

// =============================================================================
// 7. EXCEPCIONES OPACAS, CABECERAS L7, FETCH METADATA, HOST SEGURO Y CSP NONCES
// =============================================================================

function capturarExcepcionSegura(Throwable $e, string $contexto = 'General'): string {
    $incidenteId = 'ERR-' . bin2hex(random_bytes(8));
    error_log(sprintf(
        '[%s] [INCIDENTE: %s] [CONTEXTO: %s] %s en %s:%d',
        date('Y-m-d H:i:s'),
        $incidenteId,
        $contexto,
        $e->getMessage(),
        $e->getFile(),
        $e->getLine()
    ));
    return $incidenteId;
}

function requireRole(array $rolesPermitidos, bool $comoJson = false): void {
    iniciarSesionSegura();
    $usuario   = $_SESSION['usuario'] ?? null;
    $rolActual = strtolower((string)($usuario['rol'] ?? $_SESSION['rol'] ?? ''));
    $permitidos = array_map('strtolower', $rolesPermitidos);

    if (empty($usuario) || !in_array($rolActual, $permitidos, true)) {
        if ($comoJson || (isset($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json'))) {
            header('Content-Type: application/json; charset=utf-8');
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Acceso denegado: privilegios insuficientes.']);
            exit();
        }
        http_response_code(403);
        $rutaRaiz = file_exists('index.php') ? 'index.php' : (file_exists('../index.php') ? '../index.php' : '../../index.php');
        header("Location: {$rutaRaiz}?error=acceso_denegado");
        exit();
    }
}

function aplicarCabecerasAntiCacheDinamico(): void {
    if (!headers_sent()) {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private');
        header('Pragma: no-cache');
        header('Expires: 0');
    }
}

function validarFetchMetadataSegura(bool $comoJson = true): void {
    $secFetchSite = strtolower(trim((string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '')));
    if ($secFetchSite === 'cross-site' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        http_response_code(403);
        if ($comoJson) {
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode(['exito' => false, 'success' => false, 'mensaje' => 'Petición bloqueada por política Cross-Site (Sec-Fetch-Site).']);
            exit;
        }
        exit('Acceso denegado por política de aislamiento de origen (Sec-Fetch-Site).');
    }
}

function obtenerHostSeguro(): string {
    $appUrl = trim(leerVariableEntorno('APP_URL', ''));
    if ($appUrl !== '') {
        $parsedHost = parse_url($appUrl, PHP_URL_HOST);
        $parsedPort = parse_url($appUrl, PHP_URL_PORT);
        if ($parsedHost) {
            return $parsedPort ? "{$parsedHost}:{$parsedPort}" : $parsedHost;
        }
    }

    $hostRaw = strtolower(trim((string)($_SERVER['HTTP_HOST'] ?? 'localhost')));
    $hostLimpio = preg_replace('/[^a-z0-9.\-:]/', '', $hostRaw) ?: 'localhost';
    $hostSinPuerto = explode(':', $hostLimpio)[0];

    $hostsPermitidos = ['localhost', '127.0.0.1'];
    $renderHost = strtolower(trim(leerVariableEntorno('RENDER_EXTERNAL_HOSTNAME', '')));
    if ($renderHost !== '') {
        $hostsPermitidos[] = preg_replace('/[^a-z0-9.\-]/', '', $renderHost);
    }
    $extraHosts = trim(leerVariableEntorno('ALLOWED_HOSTS', ''));
    if ($extraHosts !== '') {
        foreach (explode(',', $extraHosts) as $eh) {
            $ehLimpio = strtolower((string)preg_replace('/[^a-z0-9.\-]/', '', trim($eh)));
            if ($ehLimpio !== '') {
                $hostsPermitidos[] = $ehLimpio;
            }
        }
    }

    if (in_array($hostSinPuerto, $hostsPermitidos, true)) {
        return $hostLimpio;
    }
    return $renderHost !== '' ? $renderHost : 'localhost';
}

function obtenerNonceCSP(): string {
    static $noncePeticion = null;
    if ($noncePeticion === null) {
        $noncePeticion = base64_encode(random_bytes(16));
    }
    return $noncePeticion;
}

function atributoNonceCSP(): string {
    return 'nonce="' . htmlspecialchars(obtenerNonceCSP(), ENT_QUOTES, 'UTF-8') . '"';
}

function calcularPrefijoWebApp(): string {
    $scriptName = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
    $prefijo = preg_replace('#/(auth|Inventario|accounts|respaldos|mantenimiento|frame|MenuLateral|procesos|tienda|admin|catalogo)(/.*)?$#i', '', $scriptName);
    if ($prefijo === $scriptName) {
        $prefijo = rtrim(dirname($scriptName), '/');
    }
    $prefijo = rtrim((string)$prefijo, '/');
    return ($prefijo === '.' || $prefijo === '/') ? '' : $prefijo;
}

function emitirCabeceraCSPSegura(?bool $enforcing = null): void {
    static $emitida = false;
    if ($emitida || php_sapi_name() === 'cli' || headers_sent()) {
        return;
    }
    $emitida = true;

    if ($enforcing === null) {
        $ro     = strtolower(trim(leerVariableEntorno('CSP_REPORT_ONLY', '')));
        $enfEnv = strtolower(trim(leerVariableEntorno('CSP_ENFORCING', '')));
        $enforcing = !in_array($ro, ['1', 'true', 'yes'], true) && !in_array($enfEnv, ['0', 'false', 'no'], true);
    }

    $nonce = obtenerNonceCSP();
    $reportUri = calcularPrefijoWebApp() . '/procesos/reporte_csp.php';
    $upgradeInsecure = esPeticionHttps() ? 'upgrade-insecure-requests; ' : '';

    // Permitir Google Identity Services únicamente si GOOGLE_CLIENT_ID está configurado
    $googleClientId = trim(leerVariableEntorno('GOOGLE_CLIENT_ID', ''));
    $googleScriptSrc = ($googleClientId !== '' && !esValorCredencialInvalido($googleClientId)) ? ' https://accounts.google.com' : '';
    $googleConnect   = $googleScriptSrc;
    $googleFrame     = $googleScriptSrc;

    $politica = "default-src 'self'; "
        . "script-src 'self' 'nonce-{$nonce}'{$googleScriptSrc}; "
        . "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com{$googleScriptSrc}; "
        . "font-src 'self' https://fonts.gstatic.com data:; "
        . "img-src 'self' data: https:; "
        . "connect-src 'self'{$googleConnect}; "
        . "frame-src 'self'{$googleFrame}; "
        . "frame-ancestors 'self'; "
        . "form-action 'self'; "
        . "object-src 'none'; "
        . "base-uri 'self'; "
        . $upgradeInsecure
        . "report-uri {$reportUri};";

    header(($enforcing ? 'Content-Security-Policy: ' : 'Content-Security-Policy-Report-Only: ') . $politica);
}
