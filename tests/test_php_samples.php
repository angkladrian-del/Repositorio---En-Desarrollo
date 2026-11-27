<?php
/**
 * Pruebas unitarias verificables para las muestras PHP puras de 01-DanYMon-Enterprise/src-samples/
 * Ejecutar con: php tests/test_php_samples.php
 */

declare(strict_types=1);

require_once __DIR__ . '/../01-DanYMon-Enterprise/src-samples/security/logger_hashchain_sample.php';
require_once __DIR__ . '/../01-DanYMon-Enterprise/src-samples/ui/cargador_css_sample.php';
require_once __DIR__ . '/../01-DanYMon-Enterprise/src-samples/controllers/ventas_transaccion_sample.php';

use DanYMon\Architecture\Security\AuditLoggerSample;

function assertTrue(bool $cond, string $msg): void
{
    if (!$cond) {
        fwrite(STDERR, "FAIL: {$msg}\n");
        exit(1);
    }
}

// 1. Prevención de CRLF Log Injection
$sanitizedLine = AuditLoggerSample::sanitizeLogString("login\r\n[ADMIN] falso\tok");
assertTrue(!str_contains($sanitizedLine, "\r") && !str_contains($sanitizedLine, "\n"), 'Debe eliminar saltos de línea CRLF');

// 2. Enmascaramiento recursivo de claves sensibles
$payload = [
    'usuario'   => 'cliente_demo',
    'password'  => 'secreto123',
    'api_token' => 'tok_abc',
    'nested'    => ['clave_privada' => 'xyz', 'rol' => 'cliente'],
];
$clean = AuditLoggerSample::sanitizeData($payload);
assertTrue($clean['usuario'] === 'cliente_demo', 'Campos no sensibles deben mantenerse');
assertTrue($clean['password'] === '[PROTEGIDO]', 'password debe enmascararse');
assertTrue($clean['api_token'] === '[PROTEGIDO]', 'api_token debe enmascararse');
assertTrue($clean['nested']['clave_privada'] === '[PROTEGIDO]', 'Claves sensibles anidadas deben enmascararse');
assertTrue($clean['nested']['rol'] === 'cliente', 'Subcampos seguros deben mantenerse');

// 3. Encadenamiento criptográfico SHA-256
$genesis = str_repeat('0', 64);
$entry1 = AuditLoggerSample::computeChainedLine($genesis, 'EVENTO_1');
$entry2 = AuditLoggerSample::computeChainedLine($entry1['hash'], 'EVENTO_2');
assertTrue(strlen($entry1['hash']) === 64, 'El hash SHA-256 debe medir 64 caracteres hex');
assertTrue($entry1['hash'] !== $entry2['hash'], 'El segundo eslabón de la cadena debe generar un hash distinto');
assertTrue($entry2['hash'] === hash('sha256', $entry1['hash'] . '|EVENTO_2'), 'Debe encadenarse sobre prevHash | evento');

// 4. Generación de etiquetas CSS responsivas y sanitización de nombre de módulo
$htmlTags = renderAdaptiveCssTags(['styles', '../evil'], 'css/', '2.0');
assertTrue(substr_count($htmlTags, '<link ') === 6, 'Debe emitir 3 perfiles por cada módulo válido');
assertTrue(str_contains($htmlTags, 'data-perfil="CSSP"'), 'Debe incluir perfil CSSP');
assertTrue(str_contains($htmlTags, 'data-perfil="CSST"'), 'Debe incluir perfil CSST');
assertTrue(str_contains($htmlTags, 'data-perfil="CSSM"'), 'Debe incluir perfil CSSM');
assertTrue(!str_contains($htmlTags, '..'), 'Debe limpiar secuencias de traversal .. en nombres de módulo');

echo "PASS: Todas las pruebas PHP sobre logger_hashchain_sample y cargador_css_sample pasaron.\n";
