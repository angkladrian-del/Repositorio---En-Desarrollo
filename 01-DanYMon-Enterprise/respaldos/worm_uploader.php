<?php
/**
 * respaldos/worm_uploader.php — Conector Write-Only S3 / Cloudflare R2 con Object Lock (WORM)
 * StockMaster POS — Fase 21.2 (Inmunidad ante Ransomware — Solo PUT, sin permisos DELETE)
 */

declare(strict_types=1);

require_once __DIR__ . '/../auth/entorno.php';
require_once __DIR__ . '/../auth/seguridad.php';

function construirFirmaSigV4Put(
    string $endpoint,
    string $bucket,
    string $objectKey,
    string $region,
    string $accessKey,
    string $secretKey,
    string $payloadBytes,
    int $retencionDias = 30,
    string $lockMode = 'COMPLIANCE',
    ?int $timestamp = null
): array {
    $ts            = $timestamp ?? time();
    $amzDate       = gmdate('Ymd\THis\Z', $ts);
    $dateStamp     = gmdate('Ymd', $ts);
    $retencionDias = max(1, min(3650, $retencionDias));
    $retainUntil   = gmdate('Y-m-d\TH:i:s\Z', $ts + ($retencionDias * 86400));
    $lockModeNorm  = strtoupper(trim($lockMode)) === 'GOVERNANCE' ? 'GOVERNANCE' : 'COMPLIANCE';

    $endpointClean = rtrim(trim($endpoint), '/');
    $parsed        = parse_url($endpointClean);
    $host          = strtolower((string)($parsed['host'] ?? ''));
    $port          = isset($parsed['port']) ? ':' . intval($parsed['port']) : '';
    $hostHeader    = $host . $port;

    $keyClean     = ltrim(str_replace('\\', '/', trim($objectKey)), '/');
    $encodedKey   = implode('/', array_map('rawurlencode', explode('/', $keyClean)));
    $canonicalUri = '/' . rawurlencode(trim($bucket)) . '/' . $encodedKey;
    $urlFinal     = $endpointClean . $canonicalUri;

    $payloadHash = hash('sha256', $payloadBytes);
    $contentMd5  = base64_encode(md5($payloadBytes, true));

    $headersMap = [
        'content-md5'                         => $contentMd5,
        'host'                                => $hostHeader,
        'x-amz-content-sha256'                => $payloadHash,
        'x-amz-date'                          => $amzDate,
        'x-amz-object-lock-mode'              => $lockModeNorm,
        'x-amz-object-lock-retain-until-date' => $retainUntil,
    ];
    ksort($headersMap);

    $canonicalHeaders  = '';
    $signedHeadersList = [];
    foreach ($headersMap as $k => $v) {
        $canonicalHeaders   .= $k . ':' . trim($v) . "\n";
        $signedHeadersList[] = $k;
    }
    $signedHeaders = implode(';', $signedHeadersList);

    $canonicalRequest = "PUT\n{$canonicalUri}\n\n{$canonicalHeaders}\n{$signedHeaders}\n{$payloadHash}";
    $credentialScope  = "{$dateStamp}/{$region}/s3/aws4_request";
    $stringToSign     = "AWS4-HMAC-SHA256\n{$amzDate}\n{$credentialScope}\n" . hash('sha256', $canonicalRequest);

    $kDate     = hash_hmac('sha256', $dateStamp, 'AWS4' . $secretKey, true);
    $kRegion   = hash_hmac('sha256', $region, $kDate, true);
    $kService  = hash_hmac('sha256', 's3', $kRegion, true);
    $kSigning  = hash_hmac('sha256', 'aws4_request', $kService, true);
    $signature = hash_hmac('sha256', $stringToSign, $kSigning);

    $authorization = "AWS4-HMAC-SHA256 Credential={$accessKey}/{$credentialScope}, SignedHeaders={$signedHeaders}, Signature={$signature}";

    return [
        'url'          => $urlFinal,
        'headers'      => [
            'Authorization: ' . $authorization,
            'Content-Type: application/octet-stream',
            'Content-MD5: ' . $contentMd5,
            'x-amz-content-sha256: ' . $payloadHash,
            'x-amz-date: ' . $amzDate,
            'x-amz-object-lock-mode: ' . $lockModeNorm,
            'x-amz-object-lock-retain-until-date: ' . $retainUntil,
        ],
        'amz_date'     => $amzDate,
        'retain_until' => $retainUntil,
        'signature'    => $signature,
    ];
}

function subirRespaldoWormS3(string $rutaArchivo, ?string $nombreObjeto = null): array {
    $endpoint  = trim(leerVariableEntorno('WORM_S3_ENDPOINT', ''));
    $bucket    = trim(leerVariableEntorno('WORM_S3_BUCKET', ''));
    $region    = trim(leerVariableEntorno('WORM_S3_REGION', 'auto'));
    $accessKey = trim(leerPrimeraVariableEntorno(['WORM_S3_ACCESS_KEY', 'WORM_S3_ACCESS_KEY_ID'], ''));
    $secretKey = trim(leerPrimeraVariableEntorno(['WORM_S3_SECRET_KEY', 'WORM_S3_SECRET_ACCESS_KEY'], ''));
    $diasRet   = max(1, intval(leerPrimeraVariableEntorno(['WORM_RETENTION_DAYS', 'WORM_S3_RETENTION_DAYS'], '30')));
    $lockMode  = trim(leerVariableEntorno('WORM_OBJECT_LOCK_MODE', 'COMPLIANCE'));

    if ($endpoint === '' || $bucket === '' || $accessKey === '' || $secretKey === '') {
        return ['ok' => false, 'configurado' => false, 'codigo_http' => 0, 'mensaje' => 'Replicación WORM S3/R2 no configurada.'];
    }
    if (!is_file($rutaArchivo)) {
        return ['ok' => false, 'configurado' => true, 'codigo_http' => 0, 'mensaje' => 'Archivo de respaldo no encontrado.'];
    }
    $bytes = @file_get_contents($rutaArchivo);
    if ($bytes === false || $bytes === '') {
        return ['ok' => false, 'configurado' => true, 'codigo_http' => 0, 'mensaje' => 'No se pudo leer el archivo de respaldo.'];
    }

    $key   = $nombreObjeto ?: ('stockmaster-backups/' . date('Y/m/') . basename($rutaArchivo));
    $firma = construirFirmaSigV4Put($endpoint, $bucket, $key, $region, $accessKey, $secretKey, $bytes, $diasRet, $lockMode);

    $chkSsrf = validarUrlEgressSegura($firma['url'], true, true);
    if (empty($chkSsrf['valida']) || empty($chkSsrf['ip_fija'])) {
        return ['ok' => false, 'configurado' => true, 'codigo_http' => 0, 'mensaje' => 'Endpoint WORM bloqueado Anti-SSRF: ' . ($chkSsrf['error'] ?? 'inválido')];
    }
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'configurado' => true, 'codigo_http' => 0, 'mensaje' => 'Extensión cURL no disponible.'];
    }

    $host = $chkSsrf['host'];
    $port = intval($chkSsrf['port']);
    $ip   = str_contains($chkSsrf['ip_fija'], ':') ? "[{$chkSsrf['ip_fija']}]" : $chkSsrf['ip_fija'];

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $firma['url']);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PUT');
    curl_setopt($ch, CURLOPT_POSTFIELDS, $bytes);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $firma['headers']);
    curl_setopt($ch, CURLOPT_RESOLVE, ["{$host}:{$port}:{$ip}"]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
    if (defined('CURLOPT_PROTOCOLS_STR')) {
        curl_setopt($ch, CURLOPT_PROTOCOLS_STR, 'https');
    } elseif (defined('CURLPROTO_HTTPS')) {
        curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
    }

    curl_exec($ch);
    $errno    = curl_errno($ch);
    $err      = curl_error($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($errno !== 0) {
        return ['ok' => false, 'configurado' => true, 'codigo_http' => 0, 'mensaje' => 'Error de red WORM: ' . $err];
    }
    $ok = ($httpCode >= 200 && $httpCode < 300);
    return [
        'ok'           => $ok,
        'configurado'  => true,
        'codigo_http'  => $httpCode,
        'retain_until' => $firma['retain_until'],
        'mensaje'      => $ok ? "Respaldo inmutable WORM replicado (retención hasta {$firma['retain_until']})." : "Error HTTP {$httpCode} al replicar respaldo WORM.",
    ];
}
