<?php
// auth/conexion.php — Conexión resiliente a BD (Auto-Failover: Cloud MySQL/TiDB TLS <-> Local XAMPP)
// StockMaster POS — Enterprise Database Connector
if (basename($_SERVER['PHP_SELF'] ?? '') === basename(__FILE__)) {
    http_response_code(403);
    exit('Acceso directo no permitido.');
}

require_once __DIR__ . '/entorno.php';
require_once __DIR__ . '/seguridad.php';

if (date_default_timezone_get() !== 'America/Mexico_City') {
    date_default_timezone_set('America/Mexico_City');
}

mysqli_report(MYSQLI_REPORT_OFF);

$esProdConexion   = esEntornoProduccion();
$preferirNubeEnv  = strtolower(trim(leerVariableEntorno('DB_PREFERIR_NUBE', 'false')));
$USAR_NUBE        = $esProdConexion ? true : in_array($preferirNubeEnv, ['true', '1', 'yes'], true);

if ($esProdConexion) {
    verificarFailClosedBootstrap();
}

$conexion       = null;
$nombre_bd      = 'stockmaster_db';
$conectado      = false;
$error_conexion = '';

if (!function_exists('conectarNube')) {
    function conectarNube(): array {
        $servidor      = leerPrimeraVariableEntorno(['REMOTE_DB_HOST', 'TIDB_HOST', 'CLOUD_DB_HOST'], '');
        $puerto        = intval(leerPrimeraVariableEntorno(['REMOTE_DB_PORT', 'TIDB_PORT', 'CLOUD_DB_PORT'], '4000'));
        $usuario_db    = leerPrimeraVariableEntorno(['REMOTE_DB_USER', 'TIDB_USER', 'CLOUD_DB_USER'], '');
        $contrasena_db = leerPrimeraVariableEntorno(['REMOTE_DB_PASSWORD', 'TIDB_PASSWORD', 'CLOUD_DB_PASSWORD'], '');
        $nombre_bd     = leerPrimeraVariableEntorno(['REMOTE_DB_NAME', 'TIDB_DB', 'CLOUD_DB_NAME'], 'stockmaster_db');

        $dbUrl = leerPrimeraVariableEntorno(['DATABASE_URL', 'TIDB_URL'], '');
        if ($dbUrl !== '' && $servidor === '') {
            $partes = @parse_url($dbUrl);
            if (is_array($partes)) {
                $servidor      = trim((string)($partes['host'] ?? ''));
                $puerto        = intval($partes['port'] ?? 4000);
                $usuario_db    = urldecode((string)($partes['user'] ?? ''));
                $contrasena_db = urldecode((string)($partes['pass'] ?? ''));
                $nombre_bd     = ltrim((string)($partes['path'] ?? '/stockmaster_db'), '/') ?: 'stockmaster_db';
            }
        }

        if ($servidor === '' || esValorCredencialInvalido($servidor)) {
            return [false, null, 'Base de datos en la nube no configurada (host vacío).'];
        }

        $cx = mysqli_init();
        if (!$cx) {
            return [false, null, 'Error al inicializar MySQLi.'];
        }

        $cx->options(MYSQLI_OPT_CONNECT_TIMEOUT, 6);

        $caCandidates = [
            leerVariableEntorno('MYSQL_ATTR_SSL_CA', ''),
            __DIR__ . '/ca.pem',
            '/etc/ssl/certs/ca-certificates.crt',
            '/etc/pki/tls/certs/ca-bundle.crt',
        ];
        $rutaCa = '';
        foreach ($caCandidates as $cand) {
            if ($cand !== '' && is_file($cand)) {
                $rutaCa = $cand;
                break;
            }
        }

        if ($rutaCa !== '') {
            $cx->options(MYSQLI_OPT_SSL_VERIFY_SERVER_CERT, true);
            $cx->ssl_set(NULL, NULL, $rutaCa, NULL, NULL);
        } elseif (esEntornoProduccion()) {
            // Fail-Closed en producción: jamás degradar verificación de certificado TLS
            return [false, null, 'Certificado CA TLS requerido para conectar a base de datos en producción.'];
        } else {
            $cx->options(MYSQLI_OPT_SSL_VERIFY_SERVER_CERT, false);
            $cx->ssl_set(NULL, NULL, NULL, NULL, NULL);
        }

        $ok = @$cx->real_connect($servidor, $usuario_db, $contrasena_db, $nombre_bd, $puerto, NULL, MYSQLI_CLIENT_SSL);
        if ($ok && !$cx->connect_errno) {
            $cx->set_charset('utf8mb4');
            @$cx->query("SET time_zone = '-06:00';");
            @$cx->query("SET SESSION MAX_EXECUTION_TIME = 5000;");
            return [true, $cx, $nombre_bd];
        }
        return [false, $cx, $cx->connect_error ?: 'Error al conectar con la base de datos en la nube.'];
    }
}

if (!function_exists('asegurarTablasStockMaster')) {
    function asegurarTablasStockMaster($cx, string $nombre_bd): void {
        $check = @$cx->query("SHOW TABLES LIKE 'usuarios'");
        if (!$check || $check->num_rows === 0) {
            $rutaSql = dirname(__DIR__) . '/database/install.sql';
            if (!file_exists($rutaSql)) {
                $rutaSql = dirname(__DIR__) . '/database.sql';
            }
            if (file_exists($rutaSql)) {
                $contenido = (string)file_get_contents($rutaSql);
                if ($contenido !== '') {
                    @$cx->multi_query($contenido);
                    while (@$cx->next_result()) { /* consumir multi queries */ }
                }
            }
        }
    }
}

if (!function_exists('conectarBaseDatos')) {
    function conectarBaseDatos(): array {
        $host_db       = leerPrimeraVariableEntorno(['LOCAL_DB_HOST', 'DB_HOST'], '127.0.0.1');
        $puerto_db     = intval(leerPrimeraVariableEntorno(['LOCAL_DB_PORT', 'DB_PORT'], '3306'));
        $usuario_db    = leerPrimeraVariableEntorno(['LOCAL_DB_USER', 'DB_USER'], 'root');
        $contrasena_db = leerPrimeraVariableEntorno(['LOCAL_DB_PASSWORD', 'DB_PASSWORD'], '');
        $nombre_bd     = leerPrimeraVariableEntorno(['LOCAL_DB_NAME', 'DB_NAME'], 'stockmaster_db');

        // Priorizar 127.0.0.1 sobre localhost para evitar timeouts IPv6 (::1) en Windows
        $hostsIntentar = ($host_db === 'localhost') ? ['127.0.0.1', 'localhost'] : [$host_db];

        foreach ($hostsIntentar as $h) {
            $cx = mysqli_init();
            if (!$cx) continue;
            $cx->options(MYSQLI_OPT_CONNECT_TIMEOUT, 3);
            $ok = @$cx->real_connect($h, $usuario_db, $contrasena_db, $nombre_bd, $puerto_db);
            if ($ok && !$cx->connect_errno) {
                $cx->set_charset('utf8mb4');
                @$cx->query("SET time_zone = '-06:00';");
                @$cx->query("SET SESSION MAX_EXECUTION_TIME = 5000;");
                asegurarTablasStockMaster($cx, $nombre_bd);
                return [true, $cx, $nombre_bd];
            }

            if ($cx->connect_errno === 1049 && preg_match('/^[a-zA-Z0-9_]+$/', $nombre_bd)) {
                $cxServ = @new mysqli($h, $usuario_db, $contrasena_db, '', $puerto_db);
                if ($cxServ && !$cxServ->connect_error) {
                    $cxServ->set_charset('utf8mb4');
                    @$cxServ->query("CREATE DATABASE IF NOT EXISTS `{$nombre_bd}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                    if ($cxServ->select_db($nombre_bd)) {
                        @$cxServ->query("SET time_zone = '-06:00';");
                        asegurarTablasStockMaster($cxServ, $nombre_bd);
                        return [true, $cxServ, $nombre_bd];
                    }
                }
            }
            if (in_array($cx->connect_errno, [2002, 2003], true)) {
                break; // Puerto local cerrado: corte anticipado para failover inmediato
            }
        }

        return [false, null, "Error al conectar con MySQL local ({$host_db}:{$puerto_db})."];
    }
}

if (!function_exists('conectarLocalXAMPP')) {
    function conectarLocalXAMPP(): array {
        return conectarBaseDatos();
    }
}

if ($USAR_NUBE) {
    $resNube = conectarNube();
    if ($resNube[0]) {
        $conectado = true;
        $conexion  = $resNube[1];
        $nombre_bd = $resNube[2];
    } elseif (!$esProdConexion) {
        $resLocal = conectarBaseDatos();
        if ($resLocal[0]) {
            $conectado = true;
            $conexion  = $resLocal[1];
            $nombre_bd = $resLocal[2];
        } else {
            $error_conexion = 'No fue posible conectar a la nube ni a MySQL local.';
        }
    } else {
        $error_conexion = 'Servicio de base de datos temporalmente no disponible.';
    }
} else {
    $resLocal = conectarBaseDatos();
    if ($resLocal[0]) {
        $conectado = true;
        $conexion  = $resLocal[1];
        $nombre_bd = $resLocal[2];
    } else {
        $resNube = conectarNube();
        if ($resNube[0]) {
            $conectado = true;
            $conexion  = $resNube[1];
            $nombre_bd = $resNube[2];
        } else {
            $error_conexion = 'No fue posible conectar a MySQL local ni a la base en la nube.';
        }
    }
}
