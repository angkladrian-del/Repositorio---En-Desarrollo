<?php
/**
 * 01-DanYMon-Enterprise/src-samples/auth/conexion_failover_sample.php
 * Muestra Arquitectónica Sanitizada: Motor de Conexión Resiliente (Auto-Failover)
 *
 * Características:
 * - Lectura exclusiva desde variables de entorno (.env / contenedor), sin secretos en código
 * - Priorización inteligente: Intenta Nube (TiDB Cloud Serverless / MySQL) con cifrado TLS/SSL
 * - Conmutación transparente (Failover): Si la nube no responde en < 4s, conmuta a réplica local
 */

namespace DanYMon\Architecture\Database;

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
                return [true, self::$conexion, 'cloud_tls'];
            }

            $resLocal = self::conectarLocal();
            if ($resLocal['success']) {
                self::$conexion = $resLocal['cx'];
                self::$ambiente = 'local_fallback';
                return [true, self::$conexion, 'local_fallback'];
            }

            return [false, null, 'No fue posible establecer conexión con ningún nodo de base de datos.'];
        }

        $resLocal = self::conectarLocal();
        if ($resLocal['success']) {
            self::$conexion = $resLocal['cx'];
            self::$ambiente = 'local';
            return [true, self::$conexion, 'local'];
        }

        return [false, null, 'Instancia MySQL local no disponible.'];
    }

    private static function conectarNube(): array
    {
        $host = trim((string)(getenv('CLOUD_DB_HOST') ?: ''));
        $port = intval(getenv('CLOUD_DB_PORT') ?: 4000);
        $user = trim((string)(getenv('CLOUD_DB_USER') ?: ''));
        $pass = (string)(getenv('CLOUD_DB_PASSWORD') ?: '');
        $db   = trim((string)(getenv('CLOUD_DB_NAME') ?: 'danymon_demo'));

        if ($host === '' || $user === '' || $pass === '') {
            return ['success' => false, 'error' => 'Variables de entorno de nube no configuradas.'];
        }

        $cx = mysqli_init();
        if (!$cx) {
            return ['success' => false, 'error' => 'Error al inicializar MySQLi'];
        }

        $cx->options(MYSQLI_OPT_CONNECT_TIMEOUT, 4);

        $caPath = getenv('CLOUD_DB_CA_PATH') ?: (__DIR__ . '/ca.pem');
        if (file_exists($caPath)) {
            $cx->options(MYSQLI_OPT_SSL_VERIFY_SERVER_CERT, true);
            $cx->ssl_set(null, null, $caPath, null, null);
        } else {
            $cx->options(MYSQLI_OPT_SSL_VERIFY_SERVER_CERT, false);
            $cx->ssl_set(null, null, null, null, null);
        }

        $ok = @$cx->real_connect($host, $user, $pass, $db, $port, null, MYSQLI_CLIENT_SSL);
        if ($ok && !$cx->connect_errno) {
            $cx->set_charset('utf8mb4');
            return ['success' => true, 'cx' => $cx];
        }

        return ['success' => false, 'error' => 'Timeout o rechazo de conexión en la nube'];
    }

    private static function conectarLocal(): array
    {
        $user = trim((string)(getenv('LOCAL_DB_USER') ?: 'root'));
        $pass = (string)(getenv('LOCAL_DB_PASSWORD') ?: '');
        $db   = trim((string)(getenv('LOCAL_DB_NAME') ?: 'danymon_demo'));

        foreach (['127.0.0.1', 'localhost'] as $host) {
            $cx = @new \mysqli($host, $user, $pass, $db, 3306);
            if ($cx && !$cx->connect_error) {
                $cx->set_charset('utf8mb4');
                return ['success' => true, 'cx' => $cx];
            }
        }

        return ['success' => false, 'error' => 'Instancia MySQL local no disponible'];
    }
}
