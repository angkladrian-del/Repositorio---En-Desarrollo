<?php
/**
 * 01-DanYMon-Enterprise/src-samples/auth/conexion_failover_sample.php
 * Muestra Arquitectónica: Motor de Conexión Resiliente con Conmutación por Error (Auto-Failover)
 *
 * Características:
 * - Detección automática de variables de entorno (.env / variables de contenedor)
 * - Priorización inteligente: Intenta Nube (Cluster Aiven Cloud) con SSL
 * - Conmutación transparente (Failover): Si la nube no responde en < 4s, conmuta a réplica local
 * - Manejo controlado de excepciones para evitar caídas fatales de la aplicación
 */

namespace DanYMon\Architecture\Database;

class DatabaseConnector {

    private static $conexion = null;
    private static $ambiente = 'desconocido';

    /**
     * Establece conexión resiliente con soporte de Failover Nube <-> Local
     */
    public static function conectar(bool $preferirNube = true): array {
        if (self::$conexion !== null) {
            return [true, self::$conexion, self::$ambiente];
        }

        if ($preferirNube) {
            // 1. Intento primario: Base de datos gestionada en la nube (Aiven MySQL)
            $resNube = self::conectarNube();
            if ($resNube['success']) {
                self::$conexion = $resNube['cx'];
                self::$ambiente = 'aiven_cloud';
                return [true, self::$conexion, 'aiven_cloud'];
            }

            // 2. Conmutación por error: Fallback a instancia local (XAMPP / On-Premise)
            $resLocal = self::conectarLocal();
            if ($resLocal['success']) {
                self::$conexion = $resLocal['cx'];
                self::$ambiente = 'local_fallback';
                return [true, self::$conexion, 'local_fallback'];
            }

            return [false, null, "Fallo en ambos entornos: {$resNube['error']} | {$resLocal['error']}"];
        }

        // Si la prioridad es local (ej. desarrollo offline)
        $resLocal = self::conectarLocal();
        if ($resLocal['success']) {
            self::$conexion = $resLocal['cx'];
            self::$ambiente = 'local';
            return [true, self::$conexion, 'local'];
        }

        $resNube = self::conectarNube();
        if ($resNube['success']) {
            self::$conexion = $resNube['cx'];
            self::$ambiente = 'nube_fallback';
            return [true, self::$conexion, 'nube_fallback'];
        }

        return [false, null, 'No fue posible establecer conexión a bases de datos.'];
    }

    private static function conectarNube(): array {
        $host = getenv('AIVEN_HOST') ?: 'cloud-cluster.aivencloud.com';
        $port = intval(getenv('AIVEN_PORT') ?: 15620);
        $user = getenv('AIVEN_USER') ?: 'app_admin';
        $pass = getenv('AIVEN_PASSWORD') ?: '';
        $db   = getenv('AIVEN_DB') ?: 'DanYMonOn';

        $cx = mysqli_init();
        if (!$cx) return ['success' => false, 'error' => 'Error al inicializar MySQLi'];

        $cx->options(MYSQLI_OPT_CONNECT_TIMEOUT, 4); // Timeout ágil de 4 segundos

        // Configuración de cifrado TLS/SSL
        $caPath = __DIR__ . '/ca.pem';
        if (file_exists($caPath)) {
            $cx->ssl_set(null, null, $caPath, null, null);
        }

        $ok = @$cx->real_connect($host, $user, $pass, $db, $port, null, MYSQLI_CLIENT_SSL);
        if ($ok && !$cx->connect_errno) {
            $cx->set_charset('utf8mb4');
            return ['success' => true, 'cx' => $cx];
        }

        return ['success' => false, 'error' => $cx->connect_error ?: 'Timeout o rechazo de conexión en la nube'];
    }

    private static function conectarLocal(): array {
        $user = getenv('LOCAL_DB_USER') ?: 'root';
        $pass = getenv('LOCAL_DB_PASSWORD') ?: '';
        $db   = getenv('LOCAL_DB_NAME') ?: 'danymon';

        $opciones = [
            ['host' => '127.0.0.1', 'port' => 3306],
            ['host' => 'localhost', 'port' => 3306]
        ];

        foreach ($opciones as $opt) {
            $cx = @new \mysqli($opt['host'], $user, $pass, $db, $opt['port']);
            if ($cx && !$cx->connect_error) {
                $cx->set_charset('utf8mb4');
                return ['success' => true, 'cx' => $cx];
            }
        }

        return ['success' => false, 'error' => 'Instancia MySQL local no disponible'];
    }
}
