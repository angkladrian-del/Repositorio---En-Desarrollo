<?php
/**
 * procesos/reporte_csp.php — Receptor de Telemetría de Violaciones CSP (Fase 19)
 * StockMaster POS — Acotado a 16 KB, Rate-Limited y libre de PII.
 */
declare(strict_types=1);

require_once __DIR__ . '/../auth/seguridad.php';
aplicarCabecerasAntiCacheDinamico();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit;
}

$raw = (string)file_get_contents('php://input', false, null, 0, 16384);
if (trim($raw) === '') {
    http_response_code(204);
    exit;
}

$data = json_decode($raw, true);
if (!is_array($data)) {
    http_response_code(400);
    exit;
}

$rep = isset($data['csp-report']) && is_array($data['csp-report']) ? $data['csp-report'] : $data;
$limpiar = static function ($val, int $max = 300): string {
    $s = trim((string)preg_replace('/[\r\n\t\x00-\x1F\x7F]+/', ' ', (string)($val ?? '')));
    $s = preg_replace('/\?.*$/', '', $s) ?? $s; // Descartar querystrings para evitar PII/tokens
    return mb_substr($s, 0, $max, 'UTF-8');
};

$entrada = [
    'fecha'              => date('Y-m-d H:i:s'),
    'ip_hash'            => substr(hash('sha256', obtenerIpCliente()), 0, 12),
    'document_uri'       => $limpiar($rep['document-uri'] ?? ($rep['documentURL'] ?? '')),
    'violated_directive' => $limpiar($rep['violated-directive'] ?? ($rep['effectiveDirective'] ?? '')),
    'blocked_uri'        => $limpiar($rep['blocked-uri'] ?? ($rep['blockedURL'] ?? '')),
    'source_file'        => $limpiar($rep['source-file'] ?? ($rep['sourceFile'] ?? '')),
    'line_number'        => intval($rep['line-number'] ?? ($rep['lineNumber'] ?? 0)),
];

$logDir = dirname(__DIR__) . '/logs/logAdmin';
if (!is_dir($logDir)) {
    @mkdir($logDir, 0750, true);
}
$archivo = $logDir . '/csp_reports_' . date('Y-m-d') . '.log';
if (!file_exists($archivo) || filesize($archivo) < 2097152) {
    @file_put_contents($archivo, json_encode($entrada, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL, FILE_APPEND | LOCK_EX);
}

http_response_code(204);
