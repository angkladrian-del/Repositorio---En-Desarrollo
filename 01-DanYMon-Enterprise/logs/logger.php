<?php
// logs/logger.php — Motor de auditoría forense con Hash-Chaining SHA-256 (StockMaster POS)
if (session_status() === PHP_SESSION_NONE) {
    if (function_exists('iniciarSesionSegura')) {
        iniciarSesionSegura();
    } else {
        require_once __DIR__ . '/../auth/seguridad.php';
        iniciarSesionSegura();
    }
}

class StockMasterLogger {
    private static $adminDir = __DIR__ . '/logAdmin';
    private static $userDir  = __DIR__ . '/logUser';

    private static function initDirs(): void {
        if (!file_exists(self::$adminDir)) {
            @mkdir(self::$adminDir, 0750, true);
        }
        if (!file_exists(self::$userDir)) {
            @mkdir(self::$userDir, 0750, true);
        }
    }

    public static function getClientIP(): string {
        if (function_exists('obtenerIpCliente')) {
            return obtenerIpCliente();
        }
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '127.0.0.1';
    }

    public static function sanitizeLogString($str): string {
        if (!is_string($str)) {
            $str = (string)$str;
        }
        $limpio = preg_replace('/[\r\n\t\x00-\x1F\x7F]+/', ' ', trim($str)) ?? '';
        $limpio = preg_replace('/([?&](?:token|t|code|otp|key)=)[^&\s]+/i', '$1[PROTEGIDO]', $limpio) ?? $limpio;
        return $limpio;
    }

    public static function sanitizeData($data) {
        if (!is_array($data)) {
            return is_string($data) ? self::sanitizeLogString($data) : $data;
        }
        $sensitiveKeys = ['password', 'contrasena', 'contraseña', 'confirm-password', 'pass', 'clave', 'token', 'secret', 'authorization', 'totp', 'otp', 'api_key', 'apikey'];
        $clean = [];
        foreach ($data as $key => $val) {
            $keyClean = self::sanitizeLogString($key);
            $keyLower = strtolower($keyClean);
            $esSensible = false;
            foreach ($sensitiveKeys as $sens) {
                if (str_contains($keyLower, $sens)) {
                    $esSensible = true;
                    break;
                }
            }
            if ($esSensible) {
                $clean[$keyClean] = '[PROTEGIDO]';
            } elseif (is_array($val)) {
                $clean[$keyClean] = self::sanitizeData($val);
            } elseif (is_string($val)) {
                $clean[$keyClean] = self::sanitizeLogString($val);
            } else {
                $clean[$keyClean] = $val;
            }
        }
        return $clean;
    }

    private static function appendWithHashChain(string $dir, string $prefix, string $fecha, string $lineaBase): void {
        $logFile   = $dir . "/{$prefix}_{$fecha}.log";
        $chainFile = $dir . "/{$prefix}_{$fecha}.chain";

        $prevHash = str_repeat('0', 64);
        if (file_exists($chainFile)) {
            $savedHash = trim((string)@file_get_contents($chainFile));
            if (strlen($savedHash) === 64 && ctype_xdigit($savedHash)) {
                $prevHash = $savedHash;
            }
        }

        $currentHash = hash('sha256', $prevHash . '|' . $lineaBase);
        @file_put_contents($chainFile, $currentHash, LOCK_EX);

        $lineaFinal = "[HASH: {$currentHash}] [PREV: " . substr($prevHash, 0, 16) . "...] " . $lineaBase . PHP_EOL;
        @file_put_contents($logFile, $lineaFinal, FILE_APPEND | LOCK_EX);
    }

    public static function admin($seccion, $accion, $detalles = []): void {
        self::initDirs();
        $fechaHoy = date('Y-m-d');
        $hora = date('Y-m-d H:i:s');
        $ip = self::getClientIP();

        $adminInfo = 'Invitado/Desconocido';
        if (isset($_SESSION['usuario'])) {
            $u = $_SESSION['usuario'];
            $adminInfo = 'ID:' . ($u['id'] ?? $u['id_usuario'] ?? '0') . ' | ' . ($u['nombre'] ?? 'Admin');
        }

        $detallesLimpios = is_array($detalles) ? self::sanitizeData($detalles) : self::sanitizeLogString($detalles);
        $detallesStr = is_array($detallesLimpios)
            ? (!empty($detallesLimpios) ? ' | Info: ' . json_encode($detallesLimpios, JSON_UNESCAPED_UNICODE) : '')
            : ' | Info: ' . $detallesLimpios;

        $lineaBase = "[{$hora}] [IP: {$ip}] [ADMIN: " . self::sanitizeLogString($adminInfo) . '] [SECCIÓN: ' . self::sanitizeLogString($seccion) . '] [ACCIÓN: ' . self::sanitizeLogString($accion) . "]{$detallesStr}";
        self::appendWithHashChain(self::$adminDir, 'admin', $fechaHoy, $lineaBase);
    }

    public static function user($seccion, $accion, $detalles = []): void {
        self::initDirs();
        $fechaHoy = date('Y-m-d');
        $hora = date('Y-m-d H:i:s');
        $ip = self::getClientIP();

        $userInfo = 'Visitante Anónimo';
        if (isset($_SESSION['usuario'])) {
            $u = $_SESSION['usuario'];
            $userInfo = 'ID:' . ($u['id'] ?? $u['id_usuario'] ?? '0') . ' | ' . ($u['nombre'] ?? 'Usuario');
        }

        $detallesLimpios = is_array($detalles) ? self::sanitizeData($detalles) : self::sanitizeLogString($detalles);
        $detallesStr = is_array($detallesLimpios)
            ? (!empty($detallesLimpios) ? ' | Info: ' . json_encode($detallesLimpios, JSON_UNESCAPED_UNICODE) : '')
            : ' | Info: ' . $detallesLimpios;

        $lineaBase = "[{$hora}] [IP: {$ip}] [USER: " . self::sanitizeLogString($userInfo) . '] [SECCIÓN: ' . self::sanitizeLogString($seccion) . '] [ACCIÓN: ' . self::sanitizeLogString($accion) . "]{$detallesStr}";
        self::appendWithHashChain(self::$userDir, 'user', $fechaHoy, $lineaBase);
    }

    /**
     * Registra eventos de sistema/seguridad (INFO, WARNING, ERROR, CRITICAL) con hash-chaining y error_log en críticos.
     */
    public static function app(string $nivel, string $seccion, string $accion, $detalles = []): void {
        self::initDirs();
        $nivelNorm = strtoupper(self::sanitizeLogString($nivel ?: 'INFO'));
        $fechaHoy  = date('Y-m-d');
        $hora      = date('Y-m-d H:i:s');
        $ip        = self::getClientIP();

        $detallesLimpios = is_array($detalles) ? self::sanitizeData($detalles) : self::sanitizeLogString($detalles);
        $detallesStr = is_array($detallesLimpios)
            ? (!empty($detallesLimpios) ? ' | Info: ' . json_encode($detallesLimpios, JSON_UNESCAPED_UNICODE) : '')
            : ' | Info: ' . $detallesLimpios;

        $lineaBase = "[{$hora}] [NIVEL: {$nivelNorm}] [IP: {$ip}] [SECCIÓN: " . self::sanitizeLogString($seccion) . '] [ACCIÓN: ' . self::sanitizeLogString($accion) . "]{$detallesStr}";
        self::appendWithHashChain(self::$adminDir, 'app', $fechaHoy, $lineaBase);

        if (in_array($nivelNorm, ['ERROR', 'CRITICAL', 'ALERT'], true)) {
            error_log('[StockMaster:' . $nivelNorm . '] ' . self::sanitizeLogString($seccion) . ' — ' . self::sanitizeLogString($accion));
        }
    }
}
