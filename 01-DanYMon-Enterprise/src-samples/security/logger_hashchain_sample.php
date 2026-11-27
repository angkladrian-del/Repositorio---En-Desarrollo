<?php
/**
 * 01-DanYMon-Enterprise/src-samples/security/logger_hashchain_sample.php
 * Muestra Arquitectónica: Auditoría con Sanitización y Hash-Chaining SHA-256
 *
 * Patrones implementados:
 * - Prevención de CRLF Log Injection (CWE-117)
 * - Enmascaramiento recursivo de claves sensibles (password, token, secret, etc.)
 * - Encadenamiento criptográfico SHA-256 (prevHash | entry) para detectar alteraciones en logs
 */

namespace DanYMon\Architecture\Security;

class AuditLoggerSample
{
    private const SENSITIVE_KEYS = ['password', 'contrasena', 'pass', 'clave', 'token', 'secret', 'authorization'];

    public static function sanitizeLogString($value): string
    {
        return preg_replace('/[\r\n\t\x00-\x1F\x7F]+/', ' ', trim((string)$value)) ?? '';
    }

    public static function sanitizeData($data)
    {
        if (!is_array($data)) {
            return is_string($data) ? self::sanitizeLogString($data) : $data;
        }

        $clean = [];
        foreach ($data as $key => $val) {
            $keyClean = self::sanitizeLogString($key);
            $keyLower = strtolower($keyClean);

            $isSensitive = false;
            foreach (self::SENSITIVE_KEYS as $needle) {
                if (str_contains($keyLower, $needle)) {
                    $isSensitive = true;
                    break;
                }
            }

            if ($isSensitive) {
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

    public static function computeChainedLine(string $prevHash, string $eventLine): array
    {
        $cleanLine = self::sanitizeLogString($eventLine);
        $nextHash  = hash('sha256', $prevHash . '|' . $cleanLine);

        return [
            'line' => "{$cleanLine} | hash={$nextHash}",
            'hash' => $nextHash,
        ];
    }
}
