<?php
/**
 * auth/cifrado_pii.php — Cifrado de Datos Personales en Reposo (AES-256-GCM + Blind Index HKDF)
 * StockMaster POS — Fases 20 & 21 (LFPDPPP / OWASP A04:2025)
 *
 * Formato: `enc:v1:<base64(iv_12B || tag_16B || ciphertext)>`
 * Retrocompatible: `descifrarPii()` soporta lectura dual (texto plano histórico y cifrado `enc:v1:`).
 */

declare(strict_types=1);

require_once __DIR__ . '/entorno.php';
require_once __DIR__ . '/seguridad.php';

if (!defined('STOCKMASTER_PII_PREFIJO')) {
    define('STOCKMASTER_PII_PREFIJO', 'enc:v1:');
}

function obtenerClaveMaestraPii(): string {
    static $claveCache = null;
    if ($claveCache !== null) {
        return $claveCache;
    }

    $raw = trim(leerPrimeraVariableEntorno(['PII_MASTER_KEY', 'APP_PII_KEY'], ''));
    if ($raw === '') {
        static $warnEmitido = false;
        if (!$warnEmitido && function_exists('esEntornoProduccion') && esEntornoProduccion()) {
            $warnEmitido = true;
            error_log('[SEC-WARN] PII_MASTER_KEY no configurada en producción; configure una clave base64 de 32 bytes.');
        }
        $material = trim(leerPrimeraVariableEntorno(['CANARY_SECRET', 'APP_KEY'], 'StockMasterPiiDevMasterKey2026'));
    } else {
        if (str_starts_with($raw, 'base64:')) {
            $dec = base64_decode(substr($raw, 7), true);
            $material = ($dec !== false && strlen($dec) >= 16) ? $dec : $raw;
        } elseif (ctype_xdigit($raw) && strlen($raw) === 64) {
            $dec = hex2bin($raw);
            $material = ($dec !== false) ? $dec : $raw;
        } else {
            $dec = base64_decode($raw, true);
            $material = ($dec !== false && strlen($dec) === 32) ? $dec : $raw;
        }
    }

    $claveCache = function_exists('hash_hkdf')
        ? hash_hkdf('sha256', $material, 32, 'stockmaster-pii-aes-256-gcm-v1', 'stockmaster-salt-v1')
        : hash_hmac('sha256', 'stockmaster-pii-aes-256-gcm-v1', $material, true);

    return $claveCache;
}

function obtenerClaveBlindIndexPii(): string {
    static $claveBlind = null;
    if ($claveBlind !== null) {
        return $claveBlind;
    }
    $maestra = obtenerClaveMaestraPii();
    $claveBlind = function_exists('hash_hkdf')
        ? hash_hkdf('sha256', $maestra, 32, 'stockmaster-pii-blind-index-v1', 'stockmaster-blind-salt-v1')
        : hash_hmac('sha256', 'stockmaster-pii-blind-index-v1', $maestra, true);
    return $claveBlind;
}

function esValorCifradoPii(?string $valor): bool {
    return is_string($valor) && str_starts_with($valor, STOCKMASTER_PII_PREFIJO);
}

function cifradoPiiDisponible(): bool {
    return function_exists('openssl_encrypt') && in_array('aes-256-gcm', openssl_get_cipher_methods(), true);
}

function cifradoPiiEscrituraActiva(): bool {
    if (!cifradoPiiDisponible()) {
        return false;
    }
    if (trim(leerPrimeraVariableEntorno(['PII_MASTER_KEY', 'APP_PII_KEY'], '')) !== '') {
        return true;
    }
    return in_array(strtolower(trim(leerVariableEntorno('PII_CIFRADO_ACTIVO', '0'))), ['1', 'true', 'yes'], true);
}

function cifrarPiiSiActivo(?string $texto, string $aad = ''): string {
    $texto = (string)($texto ?? '');
    if ($texto === '' || !cifradoPiiEscrituraActiva()) {
        return $texto;
    }
    $cif = cifrarPii($texto, $aad);
    return $cif !== '' ? $cif : $texto;
}

function descifrarFilaPii(array $fila, array $campos, string $aad = ''): array {
    foreach ($campos as $campo) {
        if (isset($fila[$campo]) && is_string($fila[$campo]) && esValorCifradoPii($fila[$campo])) {
            $dec = descifrarPii($fila[$campo], $aad);
            if ($dec === '' && $aad !== '') {
                $dec = descifrarPii($fila[$campo], '');
            }
            $fila[$campo] = $dec;
        }
    }
    return $fila;
}

function cifrarPii(?string $texto, string $aad = ''): string {
    $texto = (string)($texto ?? '');
    if ($texto === '' || esValorCifradoPii($texto)) {
        return $texto;
    }
    if (!cifradoPiiDisponible()) {
        error_log('[SEC-WARN] Extensión OpenSSL aes-256-gcm no disponible para cifrar PII.');
        return $texto;
    }
    $iv  = random_bytes(12);
    $tag = '';
    $cifrado = openssl_encrypt($texto, 'aes-256-gcm', obtenerClaveMaestraPii(), OPENSSL_RAW_DATA, $iv, $tag, $aad, 16);
    if ($cifrado === false || strlen($tag) !== 16) {
        error_log('[SEC-ERR] Fallo en openssl_encrypt(aes-256-gcm) al cifrar PII.');
        return '';
    }
    return STOCKMASTER_PII_PREFIJO . base64_encode($iv . $tag . $cifrado);
}

function descifrarPii(?string $valor, string $aad = ''): string {
    $valor = (string)($valor ?? '');
    if ($valor === '') {
        return '';
    }
    if (!esValorCifradoPii($valor)) {
        return $valor;
    }
    if (!cifradoPiiDisponible()) {
        error_log('[SEC-ERR] OpenSSL aes-256-gcm no disponible para descifrar PII.');
        return '';
    }
    $bin = base64_decode(substr($valor, strlen(STOCKMASTER_PII_PREFIJO)), true);
    if ($bin === false || strlen($bin) < 28) {
        return '';
    }
    $iv  = substr($bin, 0, 12);
    $tag = substr($bin, 12, 16);
    $ct  = substr($bin, 28);
    $plano = openssl_decrypt($ct, 'aes-256-gcm', obtenerClaveMaestraPii(), OPENSSL_RAW_DATA, $iv, $tag, $aad);
    return ($plano === false) ? '' : $plano;
}

function indiceCiegoPii(?string $valor, string $tipo = 'generico'): string {
    $v = trim((string)($valor ?? ''));
    if ($v === '') {
        return '';
    }
    if (esValorCifradoPii($v)) {
        $v = descifrarPii($v);
    }
    if ($tipo === 'telefono') {
        $v = preg_replace('/\D+/', '', $v) ?? '';
    } elseif ($tipo === 'correo' || $tipo === 'email') {
        $v = mb_strtolower(trim($v), 'UTF-8');
    } else {
        $v = mb_strtolower(preg_replace('/\s+/', ' ', $v) ?? '', 'UTF-8');
    }
    if ($v === '') {
        return '';
    }
    return hash_hmac('sha256', $tipo . '|' . $v, obtenerClaveBlindIndexPii());
}

function cifrarBytesArchivoBackup(string $datosPlanos): ?string {
    if (!cifradoPiiDisponible()) {
        return null;
    }
    $iv  = random_bytes(12);
    $tag = '';
    $ct  = openssl_encrypt($datosPlanos, 'aes-256-gcm', obtenerClaveMaestraPii(), OPENSSL_RAW_DATA, $iv, $tag, 'stockmaster-backup-v1', 16);
    if ($ct === false || strlen($tag) !== 16) {
        return null;
    }
    return "SMBK1" . $iv . $tag . $ct;
}

function descifrarBytesArchivoBackup(string $bytesArchivo): ?string {
    if (!str_starts_with($bytesArchivo, 'SMBK1')) {
        return $bytesArchivo;
    }
    if (!cifradoPiiDisponible() || strlen($bytesArchivo) < 33) {
        return null;
    }
    $iv  = substr($bytesArchivo, 5, 12);
    $tag = substr($bytesArchivo, 17, 16);
    $ct  = substr($bytesArchivo, 33);
    $plano = openssl_decrypt($ct, 'aes-256-gcm', obtenerClaveMaestraPii(), OPENSSL_RAW_DATA, $iv, $tag, 'stockmaster-backup-v1');
    return ($plano === false) ? null : $plano;
}

/**
 * Cifra un archivo binario/SQL en disco usando AES-256-GCM (encabezado SMBK1) para respaldo en reposo / WORM.
 */
function cifrarArchivoBinarioPii(string $rutaOrigen, string $rutaDestino): bool {
    if (!is_file($rutaOrigen)) {
        return false;
    }
    $datos = @file_get_contents($rutaOrigen);
    if ($datos === false) {
        return false;
    }
    $cifrado = cifrarBytesArchivoBackup($datos);
    if ($cifrado === null) {
        return false;
    }
    return @file_put_contents($rutaDestino, $cifrado) !== false;
}

/**
 * Descifra un archivo `.sql.enc` (encabezado SMBK1) y devuelve su contenido SQL plano o null si falla autenticación GCM.
 */
function descifrarArchivoBinarioPii(string $rutaCifrada): ?string {
    if (!is_file($rutaCifrada)) {
        return null;
    }
    $bytes = @file_get_contents($rutaCifrada);
    if ($bytes === false) {
        return null;
    }
    return descifrarBytesArchivoBackup($bytes);
}
