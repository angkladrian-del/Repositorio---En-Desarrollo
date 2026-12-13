<?php
/**
 * 01-DanYMon-Enterprise/src-samples/auth/conexion_failover_sample.php
 * Muestra Arquitectónica: Motor de Conexión Resiliente Cloud TLS <-> Local (PHP 8.3)
 *
 * Características:
 * - Resolución centralizada de entorno (.env en local, variables seguras en contenedor)
 * - Verificación estricta de certificados CA TLS en producción (CWE-295 Fail-Closed)
 * - Conmutación transparente (Auto-Failover) entre TiDB Cloud / Cloud MySQL y réplica local
 * - Timeout de consulta acotado (MAX_EXECUTION_TIME) para prevenir agotamiento de recursos
 */

declare(strict_types=1);

namespace StockMaster\Architecture\Database;

class DatabaseConnector
{
    private static ?\mysqli $conexion = null;
    private static string $ambiente = 'desconocido';

    public static function conectar(bool $preferirNube = true): array
    {
        if (self::$conexion !== null) {
            return [true, self::$conexion, self::$ambiente];
        }

        if ($preferirNube) {
            $resNube = self::conectarNube();
            if ($resNube['success']) {
                self::$conexion = $resNube['cx'];
                self::$ambiente = 'cloud_tls';
                return [true, self::$conexion, self::$ambiente];
            }

            $resLocal = self::conectarLocal();
            if ($resLocal['success']) {
                self::$conexion = $resLocal['cx'];
                self::$ambiente = 'local_fallback';
                return [true, self::$conexion, self::$ambiente];
            }

            return [false, null, "Fallo en ambos entornos: {$resNube['error']} | {$resLocal['error']}"];
        }

        $resLocal = self::conectarLocal();
        if ($resLocal['success']) {
            self::$conexion = $resLocal['cx'];
            self::$ambiente = 'local';
            return [true, self::$conexion, self::$ambiente];
        }

        $resNube = self::conectarNube();
        if ($resNube['success']) {
            self::$conexion = $resNube['cx'];
            self::$ambiente = 'cloud_fallback';
            return [true, self::$conexion, self::$ambiente];
        }

        return [false, null, 'No fue posible establecer conexión con las bases de datos.'];
    }

    private static function conectarNube(): array
    {
        $host = trim((string)(getenv('CLOUD_DB_HOST') ?: getenv('TIDB_HOST') ?: ''));
        $port = intval(getenv('CLOUD_DB_PORT') ?: getenv('TIDB_PORT') ?: 4000);
        $user = trim((string)(getenv('CLOUD_DB_USER') ?: getenv('TIDB_USER') ?: ''));
        $pass = (string)(getenv('CLOUD_DB_PASSWORD') ?: getenv('TIDB_PASSWORD') ?: '');
        $db   = trim((string)(getenv('CLOUD_DB_NAME') ?: getenv('TIDB_DB') ?: 'stockmaster_db'));

        if ($host === '' || $user === '') {
            return ['success' => false, 'error' => 'Credenciales Cloud no configuradas'];
        }

        $caCandidates = array_values(array_filter([
            getenv('MYSQL_ATTR_SSL_CA') ?: '',
            '/etc/ssl/certs/ca-certificates.crt',
            '/etc/pki/tls/certs/ca-bundle.crt',
            __DIR__ . '/ca.pem',
        ], static fn(string $p): bool => $p !== '' && is_file($p)));

        $esProd = strtolower((string)(getenv('APP_ENV') ?: 'local')) === 'production';
        if ($esProd && empty($caCandidates)) {
            return ['success' => false, 'error' => 'Certificado CA TLS requerido en producción (Fail-Closed)'];
        }

        $cx = @mysqli_init();
        if (!$cx) {
            return ['success' => false, 'error' => 'Error al inicializar MySQLi'];
        }

        $cx->options(MYSQLI_OPT_CONNECT_TIMEOUT, 4);
        $caPath = $caCandidates[0] ?? null;
        $cx->options(MYSQLI_OPT_SSL_VERIFY_SERVER_CERT, $caPath !== null);
        $cx->ssl_set(null, null, $caPath, null, null);

        $ok = @$cx->real_connect($host, $user, $pass, $db, $port, null, MYSQLI_CLIENT_SSL);
        if ($ok && !$cx->connect_errno) {
            $cx->set_charset('utf8mb4');
            @$cx->query("SET SESSION MAX_EXECUTION_TIME = 5000");
            return ['success' => true, 'cx' => $cx];
        }

        return ['success' => false, 'error' => $cx->connect_error ?: 'Timeout en conexión Cloud TLS'];
    }

    private static function conectarLocal(): array
    {
        $user = trim((string)(getenv('LOCAL_DB_USER') ?: 'root'));
        $pass = (string)(getenv('LOCAL_DB_PASSWORD') ?: '');
        $db   = trim((string)(getenv('LOCAL_DB_NAME') ?: 'stockmaster_db'));
        $port = intval(getenv('LOCAL_DB_PORT') ?: 3306);

        // Priorizar 127.0.0.1 para evitar latencia de resolución IPv6 (::1) en Windows
        foreach (['127.0.0.1', 'localhost'] as $host) {
            $cx = @mysqli_init();
            if (!$cx) continue;
            $cx->options(MYSQLI_OPT_CONNECT_TIMEOUT, 2);
            if (@$cx->real_connect($host, $user, $pass, $db, $port) && !$cx->connect_errno) {
                $cx->set_charset('utf8mb4');
                return ['success' => true, 'cx' => $cx];
            }
        }

        return ['success' => false, 'error' => 'Instancia MySQL local no disponible'];
    }
}
