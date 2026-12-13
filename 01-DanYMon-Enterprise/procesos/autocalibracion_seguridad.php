<?php
/**
 * procesos/autocalibracion_seguridad.php — Motor de Auto-Calibración Continua de Ciberseguridad
 * StockMaster POS Enterprise — Auditoría integral automatizada (CLI, GitHub Actions y Panel Root).
 *
 * Modos de uso:
 *   - CLI completo   : php procesos/autocalibracion_seguridad.php
 *   - CLI estricto CI: php procesos/autocalibracion_seguridad.php --ci
 *   - Web (solo Root): GET procesos/autocalibracion_seguridad.php
 */

declare(strict_types=1);

require_once __DIR__ . '/../auth/seguridad.php';
require_once __DIR__ . '/../auth/entorno.php';
require_once __DIR__ . '/auditoria_integridad_seguridad.php';

/**
 * Escanea etiquetas <script> sin nonce y handlers HTML inline en todo el árbol del proyecto.
 */
function auditarCumplimientoCspProyecto(): array {
    $raiz = obtenerRutaRaizStockMaster();
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($raiz, FilesystemIterator::SKIP_DOTS));
    $sinNonce = [];
    $handlers = [];
    $totalInlineScripts = 0;

    foreach ($it as $fInfo) {
        $path = str_replace('\\', '/', $fInfo->getPathname());
        if (str_contains($path, '/vendor/') || str_contains($path, '/js/vendor/') || str_contains($path, '/.git/')) {
            continue;
        }
        $rel = ltrim(substr($path, strlen(str_replace('\\', '/', $raiz))), '/');
        if ($rel === 'auth/seguridad.php' || $rel === 'procesos/autocalibracion_seguridad.php') {
            continue;
        }
        $esPhp = str_ends_with($path, '.php');
        $esJs  = str_ends_with($path, '.js');
        if (!$esPhp && !$esJs) {
            continue;
        }
        $src = (string)@file_get_contents($fInfo->getPathname());
        if ($esPhp && preg_match_all('/<script\b((?:<\?php[\s\S]*?\?>|[^>])*)>/i', $src, $ms)) {
            foreach ($ms[1] as $attrs) {
                if (preg_match('/\bsrc\s*=/i', $attrs) || preg_match('/type\s*=\s*["\']application\/(ld\+)?json["\']/i', $attrs)) {
                    continue;
                }
                $totalInlineScripts++;
                if (!preg_match('/atributoNonceCSP|nonce\s*=|\$nonceAttr/i', $attrs)) {
                    $sinNonce[] = $rel;
                }
            }
        }
        if (preg_match_all('/\bon(click|change|input|submit|keyup|keydown|keypress|error|load|focus|blur|mouseover|mouseout)\s*=\s*["\'\\\\]/i', $src, $mh)) {
            $handlers[$rel] = count($mh[0]);
        }
    }

    $htaccess = (string)@file_get_contents($raiz . '/.htaccess');
    $htaccessSinUnsafeInline = !preg_match("/script-src[^;]*'unsafe-inline'/i", $htaccess);

    return [
        'ok'                         => empty($sinNonce) && empty($handlers) && $htaccessSinUnsafeInline,
        'scripts_inline_totales'     => $totalInlineScripts,
        'scripts_sin_nonce'          => $sinNonce,
        'handlers_inline_archivos'   => $handlers,
        'htaccess_sin_unsafe_inline' => $htaccessSinUnsafeInline,
    ];
}

function resumirTelemetriaCspReciente(int $dias = 7): array {
    $logDir = obtenerRutaRaizStockMaster() . '/logs/logAdmin';
    $total = 0;
    $porDirectiva = [];
    for ($d = 0; $d < $dias; $d++) {
        $archivo = $logDir . '/csp_reports_' . date('Y-m-d', time() - ($d * 86400)) . '.log';
        if (!is_file($archivo)) {
            continue;
        }
        $lineas = @file($archivo, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($lineas)) {
            continue;
        }
        foreach ($lineas as $ln) {
            $row = json_decode($ln, true);
            if (!is_array($row)) {
                continue;
            }
            $total++;
            $dir = trim((string)($row['violated_directive'] ?? 'desconocida'));
            $porDirectiva[$dir] = ($porDirectiva[$dir] ?? 0) + 1;
        }
    }
    arsort($porDirectiva);
    return [
        'ventana_dias'      => $dias,
        'total_violaciones' => $total,
        'top_directivas'    => array_slice($porDirectiva, 0, 10, true),
    ];
}

function ejecutarAutocalibracionSeguridad(): array {
    $phpVer        = PHP_VERSION;
    $phpOk         = version_compare($phpVer, '8.3.0', '>=');
    $integridad    = verificarIntegridadSeguridad();
    $csp           = auditarCumplimientoCspProyecto();
    $telemetriaCsp = resumirTelemetriaCspReciente(7);

    $varDefinida = static function (array $claves): bool {
        foreach ($claves as $c) {
            if (trim((string)leerVariableEntorno($c, '')) !== '') {
                return true;
            }
        }
        return false;
    };

    $secretos = [
        'CANARY_SECRET'            => $varDefinida(['CANARY_SECRET', 'APP_KEY']),
        'PII_MASTER_KEY'           => $varDefinida(['PII_MASTER_KEY', 'APP_PII_KEY']),
        'WORM_S3_CONFIGURADO'      => $varDefinida(['WORM_S3_ENDPOINT']) && $varDefinida(['WORM_S3_BUCKET']),
        'GOOGLE_OAUTH_CONFIGURADO' => $varDefinida(['GOOGLE_CLIENT_ID']) && $varDefinida(['GOOGLE_CLIENT_SECRET']),
    ];

    $extensiones = [
        'openssl'  => extension_loaded('openssl'),
        'mysqli'   => extension_loaded('mysqli'),
        'mbstring' => extension_loaded('mbstring'),
        'curl'     => extension_loaded('curl'),
        'zip'      => extension_loaded('zip'),
    ];

    $recomendaciones = [];
    if (!$phpOk) {
        $recomendaciones[] = "Actualizar runtime PHP a >= 8.3 (actual: {$phpVer}).";
    }
    if (!$secretos['CANARY_SECRET']) {
        $recomendaciones[] = 'Configurar CANARY_SECRET (32+ bytes aleatorios) en variables de entorno.';
    }
    if (!$secretos['PII_MASTER_KEY']) {
        $recomendaciones[] = 'Configurar PII_MASTER_KEY (base64 de 32 bytes) para activar cifrado AES-256-GCM en escritura.';
    }
    if (!$secretos['WORM_S3_CONFIGURADO']) {
        $recomendaciones[] = 'Configurar bucket WORM (Cloudflare R2 / AWS S3 Object Lock) para respaldos inmutables.';
    }

    $okGlobal = !empty($integridad['ok']) && !empty($csp['ok']);

    return [
        'ok'               => $okGlobal,
        'fase'             => 'Auto-Calibración Continua — StockMaster POS Enterprise v3.0',
        'ejecutado_el'     => date('Y-m-d H:i:s'),
        'entorno'          => esEntornoProduccion() ? 'production' : 'local',
        'runtime_php'      => [
            'version'     => $phpVer,
            'vigente_8_3' => $phpOk,
            'extensiones' => $extensiones,
        ],
        'integridad_pci'   => $integridad,
        'csp_estricto'     => $csp,
        'telemetria_csp'   => $telemetriaCsp,
        'secretos_entorno' => $secretos,
        'recomendaciones'  => $recomendaciones,
    ];
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    if (php_sapi_name() === 'cli') {
        $reporte = ejecutarAutocalibracionSeguridad();
        echo json_encode($reporte, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;
        $modoCi = in_array('--ci', $argv ?? [], true);
        if ($modoCi && empty($reporte['ok'])) {
            exit(1);
        }
        exit(0);
    }

    iniciarSesionSegura();
    aplicarCabecerasAntiCacheDinamico();
    $rol = obtenerRolSesion();
    if (!in_array($rol, ['root', 'superadmin', 'super_admin'], true)) {
        http_response_code(403);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['ok' => false, 'error' => 'Acceso restringido a Super Administrador (Root).']);
        exit;
    }

    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode(ejecutarAutocalibracionSeguridad(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}
