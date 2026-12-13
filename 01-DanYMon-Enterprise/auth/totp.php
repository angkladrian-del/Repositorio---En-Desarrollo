<?php
/**
 * auth/totp.php — Motor Nativo 2FA / TOTP (RFC 6238) + Códigos de Respaldo + Esquema MFA/WebAuthn
 * StockMaster POS — Fase 20.1 (NIST SP 800-63B-4 AAL2 / OWASP ASVS 5.0)
 */

declare(strict_types=1);

require_once __DIR__ . '/seguridad.php';
require_once __DIR__ . '/cifrado_pii.php';

const STOCKMASTER_BASE32_ALFABETO = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

function codificarBase32(string $binario): string {
    if ($binario === '') {
        return '';
    }
    $bits = '';
    $len = strlen($binario);
    for ($i = 0; $i < $len; $i++) {
        $bits .= str_pad(decbin(ord($binario[$i])), 8, '0', STR_PAD_LEFT);
    }
    $salida = '';
    $totalBits = strlen($bits);
    for ($i = 0; $i < $totalBits; $i += 5) {
        $bloque = str_pad(substr($bits, $i, 5), 5, '0', STR_PAD_RIGHT);
        $salida .= STOCKMASTER_BASE32_ALFABETO[bindec($bloque)];
    }
    return $salida;
}

function decodificarBase32(string $base32): string {
    $limpio = strtoupper(preg_replace('/[^A-Z2-7]/i', '', $base32) ?? '');
    if ($limpio === '') {
        return '';
    }
    $bits = '';
    $len = strlen($limpio);
    for ($i = 0; $i < $len; $i++) {
        $pos = strpos(STOCKMASTER_BASE32_ALFABETO, $limpio[$i]);
        if ($pos === false) {
            return '';
        }
        $bits .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
    }
    $salida = '';
    $totalBytes = intdiv(strlen($bits), 8);
    for ($i = 0; $i < $totalBytes; $i++) {
        $salida .= chr(bindec(substr($bits, $i * 8, 8)));
    }
    return $salida;
}

function generarSecretoTotp(int $bytes = 20): string {
    return codificarBase32(random_bytes(max(16, $bytes)));
}

function calcularCodigoTotp(string $secretoBase32, ?int $timeStep = null, int $digitos = 6): string {
    $claveBin = decodificarBase32($secretoBase32);
    if ($claveBin === '') {
        return '';
    }
    $paso = ($timeStep !== null) ? $timeStep : intdiv(time(), 30);
    $contadorBin = pack('N2', ($paso >> 32) & 0xFFFFFFFF, $paso & 0xFFFFFFFF);
    $hmac = hash_hmac('sha1', $contadorBin, $claveBin, true);
    $offset = ord($hmac[19]) & 0x0F;
    $codigoBin = ((ord($hmac[$offset]) & 0x7F) << 24)
        | ((ord($hmac[$offset + 1]) & 0xFF) << 16)
        | ((ord($hmac[$offset + 2]) & 0xFF) << 8)
        | (ord($hmac[$offset + 3]) & 0xFF);
    $modulo = 10 ** max(6, min(8, $digitos));
    return str_pad((string)($codigoBin % $modulo), $digitos, '0', STR_PAD_LEFT);
}

function verificarCodigoTotp(
    string $secretoBase32,
    string $codigoIngresado,
    int $ventana = 1,
    int $ultimoPasoUsado = 0,
    ?int $timestamp = null
): array {
    $codigoLimpio = preg_replace('/\D+/', '', trim($codigoIngresado)) ?? '';
    if (strlen($codigoLimpio) !== 6) {
        return ['valido' => false, 'paso' => 0];
    }
    $ahoraTs = $timestamp ?? time();
    $pasoBase = intdiv($ahoraTs, 30);
    $ventana = max(0, min(2, $ventana));

    for ($delta = -$ventana; $delta <= $ventana; $delta++) {
        $pasoCand = $pasoBase + $delta;
        if ($ultimoPasoUsado > 0 && $pasoCand <= $ultimoPasoUsado) {
            continue;
        }
        $esperado = calcularCodigoTotp($secretoBase32, $pasoCand, 6);
        if ($esperado !== '' && hash_equals($esperado, $codigoLimpio)) {
            return ['valido' => true, 'paso' => $pasoCand];
        }
    }
    return ['valido' => false, 'paso' => 0];
}

function construirUriOtpAuth(string $correo, string $secretoBase32, string $emisor = 'StockMaster'): string {
    $etiqueta = rawurlencode($emisor . ':' . trim($correo));
    return 'otpauth://totp/' . $etiqueta
        . '?secret=' . rawurlencode($secretoBase32)
        . '&issuer=' . rawurlencode($emisor)
        . '&algorithm=SHA1&digits=6&period=30';
}

function generarCodigosRespaldoMfa(int $cantidad = 8): array {
    $alf = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $max = strlen($alf) - 1;
    $planos = [];
    $hashes = [];
    for ($i = 0; $i < $cantidad; $i++) {
        $raw = '';
        for ($j = 0; $j < 8; $j++) {
            $raw .= $alf[random_int(0, $max)];
        }
        $planos[] = substr($raw, 0, 4) . '-' . substr($raw, 4, 4);
        $hashes[] = hashearContrasenaSegura($raw);
    }
    return ['planos' => $planos, 'hashes' => $hashes];
}

function asegurarTablasMfa($conexion): void {
    if (!$conexion || (isset($conexion->connect_error) && $conexion->connect_error)) {
        return;
    }
    static $aseguradas = false;
    if ($aseguradas) {
        return;
    }
    $aseguradas = true;

    @$conexion->query("CREATE TABLE IF NOT EXISTS usuarios_mfa (
        id_usuario INT PRIMARY KEY,
        totp_secret_enc TEXT NOT NULL,
        mfa_activo TINYINT(1) NOT NULL DEFAULT 0,
        codigos_respaldo_json LONGTEXT NULL,
        ultimo_paso_usado BIGINT NOT NULL DEFAULT 0,
        activado_el DATETIME NULL,
        actualizado_el DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    @$conexion->query("CREATE TABLE IF NOT EXISTS usuarios_webauthn (
        id INT AUTO_INCREMENT PRIMARY KEY,
        id_usuario INT NOT NULL,
        credential_id VARCHAR(255) NOT NULL,
        public_key TEXT NOT NULL,
        sign_count BIGINT NOT NULL DEFAULT 0,
        nombre_dispositivo VARCHAR(100) NULL,
        creado_el DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uk_webauthn_cred (credential_id),
        INDEX idx_webauthn_user (id_usuario)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

function obtenerEstadoMfaUsuario($conexion, int $idUsuario): array {
    $base = [
        'mfa_activo'          => false,
        'activado_el'         => null,
        'respaldos_restantes' => 0,
        'ultimo_paso_usado'   => 0,
    ];
    if ($idUsuario <= 0 || !$conexion || (isset($conexion->connect_error) && $conexion->connect_error)) {
        return $base;
    }
    asegurarTablasMfa($conexion);
    $stmt = @$conexion->prepare("SELECT mfa_activo, activado_el, codigos_respaldo_json, ultimo_paso_usado FROM usuarios_mfa WHERE id_usuario = ? LIMIT 1");
    if (!$stmt) {
        return $base;
    }
    $stmt->bind_param('i', $idUsuario);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row) {
        return $base;
    }
    $hashes = json_decode((string)($row['codigos_respaldo_json'] ?? '[]'), true);
    return [
        'mfa_activo'          => intval($row['mfa_activo'] ?? 0) === 1,
        'activado_el'         => $row['activado_el'] ?? null,
        'respaldos_restantes' => is_array($hashes) ? count($hashes) : 0,
        'ultimo_paso_usado'   => intval($row['ultimo_paso_usado'] ?? 0),
    ];
}

function usuarioTieneMfaActivo($conexion, int $idUsuario): bool {
    return obtenerEstadoMfaUsuario($conexion, $idUsuario)['mfa_activo'];
}

function activarMfaUsuario($conexion, int $idUsuario, string $secretoBase32, string $codigoVerificacion): array {
    if ($idUsuario <= 0 || !$conexion || (isset($conexion->connect_error) && $conexion->connect_error)) {
        return ['ok' => false, 'error' => 'Base de datos no disponible.'];
    }
    $ver = verificarCodigoTotp($secretoBase32, $codigoVerificacion, 1, 0);
    if (!$ver['valido']) {
        return ['ok' => false, 'error' => 'El código de 6 dígitos no coincide con la app autenticadora. Verifica la hora de tu dispositivo.'];
    }

    asegurarTablasMfa($conexion);
    $secretoEnc = cifrarPii($secretoBase32, 'mfa_u' . $idUsuario);
    $respaldos  = generarCodigosRespaldoMfa(8);
    $jsonHashes = json_encode($respaldos['hashes'], JSON_UNESCAPED_SLASHES);
    $pasoUsado  = intval($ver['paso']);
    $ahora      = date('Y-m-d H:i:s');

    $stmt = @$conexion->prepare(
        "INSERT INTO usuarios_mfa (id_usuario, totp_secret_enc, mfa_activo, codigos_respaldo_json, ultimo_paso_usado, activado_el)
         VALUES (?, ?, 1, ?, ?, ?)
         ON DUPLICATE KEY UPDATE
           totp_secret_enc = VALUES(totp_secret_enc),
           mfa_activo = 1,
           codigos_respaldo_json = VALUES(codigos_respaldo_json),
           ultimo_paso_usado = VALUES(ultimo_paso_usado),
           activado_el = VALUES(activado_el)"
    );
    if (!$stmt) {
        return ['ok' => false, 'error' => 'No se pudo guardar la configuración 2FA.'];
    }
    $stmt->bind_param('issis', $idUsuario, $secretoEnc, $jsonHashes, $pasoUsado, $ahora);
    $ok = $stmt->execute();
    $stmt->close();

    if (!$ok) {
        return ['ok' => false, 'error' => 'Error al activar 2FA en la base de datos.'];
    }
    return ['ok' => true, 'codigos_respaldo' => $respaldos['planos']];
}

function regenerarCodigosRespaldoUsuario($conexion, int $idUsuario): array {
    if ($idUsuario <= 0 || !$conexion || (isset($conexion->connect_error) && $conexion->connect_error)) {
        return ['ok' => false, 'error' => 'Base de datos no disponible.'];
    }
    asegurarTablasMfa($conexion);
    $respaldos  = generarCodigosRespaldoMfa(8);
    $jsonHashes = json_encode($respaldos['hashes'], JSON_UNESCAPED_SLASHES);

    $stmt = @$conexion->prepare("UPDATE usuarios_mfa SET codigos_respaldo_json = ? WHERE id_usuario = ? AND mfa_activo = 1");
    if (!$stmt) {
        return ['ok' => false, 'error' => 'No se pudieron regenerar los códigos de respaldo.'];
    }
    $stmt->bind_param('si', $jsonHashes, $idUsuario);
    $stmt->execute();
    $afectadas = $stmt->affected_rows;
    $stmt->close();

    if ($afectadas <= 0) {
        return ['ok' => false, 'error' => 'Debes tener 2FA activo para regenerar códigos de respaldo.'];
    }
    return ['ok' => true, 'codigos_respaldo' => $respaldos['planos']];
}

function desactivarMfaUsuario($conexion, int $idUsuario): bool {
    if ($idUsuario <= 0 || !$conexion || (isset($conexion->connect_error) && $conexion->connect_error)) {
        return false;
    }
    asegurarTablasMfa($conexion);
    $stmt = @$conexion->prepare("UPDATE usuarios_mfa SET mfa_activo = 0, codigos_respaldo_json = NULL WHERE id_usuario = ?");
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('i', $idUsuario);
    $ok = $stmt->execute();
    $stmt->close();
    return (bool)$ok;
}

function validarYConsumirCodigoMfa($conexion, int $idUsuario, string $codigoIngresado): array {
    if ($idUsuario <= 0 || !$conexion || (isset($conexion->connect_error) && $conexion->connect_error)) {
        return ['valido' => false, 'metodo' => 'error'];
    }
    asegurarTablasMfa($conexion);
    $stmt = @$conexion->prepare("SELECT totp_secret_enc, codigos_respaldo_json, ultimo_paso_usado FROM usuarios_mfa WHERE id_usuario = ? AND mfa_activo = 1 LIMIT 1");
    if (!$stmt) {
        return ['valido' => false, 'metodo' => 'error'];
    }
    $stmt->bind_param('i', $idUsuario);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row) {
        return ['valido' => false, 'metodo' => 'inactivo'];
    }

    $secreto = descifrarPii((string)$row['totp_secret_enc'], 'mfa_u' . $idUsuario);
    if ($secreto === '') {
        $secreto = descifrarPii((string)$row['totp_secret_enc'], '');
    }
    $ultimoPaso = intval($row['ultimo_paso_usado'] ?? 0);

    $soloDigitos = preg_replace('/\D+/', '', trim($codigoIngresado)) ?? '';
    if (strlen($soloDigitos) === 6 && $secreto !== '') {
        $ver = verificarCodigoTotp($secreto, $soloDigitos, 1, $ultimoPaso);
        if ($ver['valido']) {
            $pasoNuevo = intval($ver['paso']);
            $stmtUp = @$conexion->prepare("UPDATE usuarios_mfa SET ultimo_paso_usado = ? WHERE id_usuario = ? AND ultimo_paso_usado < ?");
            if ($stmtUp) {
                $stmtUp->bind_param('iii', $pasoNuevo, $idUsuario, $pasoNuevo);
                $stmtUp->execute();
                $okAtomico = ($stmtUp->affected_rows > 0);
                $stmtUp->close();
                if ($okAtomico) {
                    return ['valido' => true, 'metodo' => 'totp'];
                }
                return ['valido' => false, 'metodo' => 'replay'];
            }
        }
    }

    $limpioRespaldo = strtoupper(preg_replace('/[^A-Z0-9]/i', '', trim($codigoIngresado)) ?? '');
    if (strlen($limpioRespaldo) === 8) {
        $hashes = json_decode((string)($row['codigos_respaldo_json'] ?? '[]'), true);
        if (is_array($hashes)) {
            foreach ($hashes as $idx => $hashAlmacenado) {
                if (is_string($hashAlmacenado) && password_verify($limpioRespaldo, $hashAlmacenado)) {
                    array_splice($hashes, (int)$idx, 1);
                    $nuevoJson = json_encode(array_values($hashes), JSON_UNESCAPED_SLASHES);
                    $stmtUp = @$conexion->prepare("UPDATE usuarios_mfa SET codigos_respaldo_json = ? WHERE id_usuario = ?");
                    if ($stmtUp) {
                        $stmtUp->bind_param('si', $nuevoJson, $idUsuario);
                        $stmtUp->execute();
                        $stmtUp->close();
                    }
                    return ['valido' => true, 'metodo' => 'backup_code'];
                }
            }
        }
    }

    return ['valido' => false, 'metodo' => 'invalido'];
}
