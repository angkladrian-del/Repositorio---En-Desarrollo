<?php
/**
 * procesos/auditoria_integridad_seguridad.php — Monitor de Integridad de Archivos y Cabeceras (PCI DSS 4.0.1 Req. 11.6.1)
 * StockMaster POS Enterprise — Supply Chain & Tamper Detection
 *
 * Modos de uso:
 *   - CLI generar línea base : php procesos/auditoria_integridad_seguridad.php --generar
 *   - CLI verificar integridad: php procesos/auditoria_integridad_seguridad.php --verificar
 *   - Web (solo Super Admin / Root autenticado): GET procesos/auditoria_integridad_seguridad.php
 */

declare(strict_types=1);

const STOCKMASTER_ARCHIVOS_CRITICOS_INTEGRIDAD = [
    '.htaccess',
    'Dockerfile',
    'auth/entorno.php',
    'auth/seguridad.php',
    'auth/cifrado_pii.php',
    'auth/totp.php',
    'auth/verificar_mfa.php',
    'auth/conexion.php',
    'auth/mailer.php',
    'auth/sesion.php',
    'auth/registro.php',
    'auth/google_auth.php',
    'tienda/checkout.php',
    'tienda/nota.php',
    'procesos/api_carrito.php',
    'procesos/webhook_mercadopago.php',
    'procesos/api_dashboard.php',
    'procesos/drop_order.php',
    'procesos/exportar_excel.php',
    'procesos/exportar_usuarios_excel.php',
    'procesos/xlsx_engine.php',
    'procesos/reporte_csp.php',
    'procesos/migrar_pii_cifrado.php',
    'procesos/autocalibracion_seguridad.php',
    'respaldos/ajax_sync.php',
    'respaldos/sync_engine.php',
    'respaldos/worm_uploader.php',
    'js/carrito.js',
    'js/checkout.js',
    'js/app-header.js',
    'js/respaldos.js',
    'js/alta-manual.js',
    'js/importar-excel.js',
    'js/promos.js',
    'js/detector-pantalla.js',
    'js/vendor/lucide.min.js',
    'js/vendor/sortable.min.js',
    'js/vendor/chart.umd.min.js',
    'seguridad/inventario_scripts_pci.json',
];

function obtenerRutaRaizStockMaster(): string {
    return dirname(__DIR__);
}

function obtenerRutaManifiestoIntegridad(): string {
    return obtenerRutaRaizStockMaster() . '/seguridad/manifiesto_integridad_sha256.json';
}

/**
 * Calcula hashes SHA-256 y SHA-384 (SRI) actuales de los archivos críticos de seguridad.
 */
function calcularEstadoArchivosCriticos(): array {
    $raiz = obtenerRutaRaizStockMaster();
    $mapa = [];
    foreach (STOCKMASTER_ARCHIVOS_CRITICOS_INTEGRIDAD as $rel) {
        $rutaAbs = $raiz . '/' . $rel;
        if (!is_file($rutaAbs)) {
            $mapa[$rel] = ['existe' => false];
            continue;
        }
        $contenido = @file_get_contents($rutaAbs);
        if ($contenido === false) {
            $mapa[$rel] = ['existe' => false];
            continue;
        }
        $esVendorBinario = str_starts_with($rel, 'js/vendor/');
        $bytesHash = $esVendorBinario ? $contenido : str_replace("\r\n", "\n", $contenido);
        $mapa[$rel] = [
            'existe' => true,
            'bytes'  => strlen($bytesHash),
            'sha256' => hash('sha256', $bytesHash),
            'sri'    => 'sha384-' . base64_encode(hash('sha384', $contenido, true)),
        ];
    }
    return $mapa;
}

/**
 * Verifica que las cabeceras HTTP defensivas y la política Zero-CDN sigan intactas en `.htaccess`.
 */
function verificarPoliticaCabecerasHtaccess(): array {
    $ruta = obtenerRutaRaizStockMaster() . '/.htaccess';
    $hallazgos = [];
    if (!is_file($ruta)) {
        return ['ok' => false, 'hallazgos' => ['Archivo .htaccess ausente']];
    }
    $raw = (string)@file_get_contents($ruta);

    $requeridas = [
        'X-Content-Type-Options'    => 'nosniff',
        'X-Frame-Options'           => 'SAMEORIGIN',
        'Strict-Transport-Security' => 'max-age=31536000',
        'Content-Security-Policy'   => "script-src 'self'",
        'Referrer-Policy'           => 'strict-origin-when-cross-origin',
        'seguridad/'                => 'RewriteRule ^seguridad/',
    ];
    foreach ($requeridas as $clave => $fragmento) {
        if (!str_contains($raw, $fragmento)) {
            $hallazgos[] = "Falta directiva crítica en .htaccess: {$clave}";
        }
    }

    if (preg_match('/script-src[^;]*(unpkg\.com|cdn\.jsdelivr\.net|cdnjs\.cloudflare\.com)/i', $raw)) {
        $hallazgos[] = 'Violación PCI 6.4.3: script-src permite CDNs externos no autorizados';
    }

    return [
        'ok'        => empty($hallazgos),
        'hallazgos' => $hallazgos,
    ];
}

function generarManifiestoIntegridad(): array {
    $actual = calcularEstadoArchivosCriticos();
    $archivos = [];
    $faltantes = [];
    foreach ($actual as $rel => $info) {
        if (empty($info['existe'])) {
            $faltantes[] = $rel;
            continue;
        }
        $archivos[$rel] = [
            'bytes'  => $info['bytes'],
            'sha256' => $info['sha256'],
            'sri'    => $info['sri'],
        ];
    }

    $manifiesto = [
        'version_esquema' => '1.0',
        'estandar'        => 'PCI DSS v4.0.1 Req. 11.6.1 & OWASP A03:2025',
        'generado_el'     => date('Y-m-d H:i:s'),
        'total_archivos'  => count($archivos),
        'archivos'        => $archivos,
    ];

    $rutaMan = obtenerRutaManifiestoIntegridad();
    $dirSeg = dirname($rutaMan);
    if (!is_dir($dirSeg)) {
        @mkdir($dirSeg, 0755, true);
    }
    $ok = @file_put_contents($rutaMan, json_encode($manifiesto, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");

    return [
        'exito'     => ($ok !== false && empty($faltantes)),
        'ruta'      => 'seguridad/manifiesto_integridad_sha256.json',
        'total'     => count($archivos),
        'faltantes' => $faltantes,
    ];
}

function verificarIntegridadSeguridad(): array {
    $rutaMan = obtenerRutaManifiestoIntegridad();
    if (!is_file($rutaMan)) {
        return [
            'ok'        => false,
            'estado'    => 'SIN_MANIFIESTO',
            'mensaje'   => 'No existe seguridad/manifiesto_integridad_sha256.json. Ejecuta --generar.',
            'alterados' => [],
            'faltantes' => [],
        ];
    }

    $manifiesto = json_decode((string)@file_get_contents($rutaMan), true);
    if (!is_array($manifiesto) || empty($manifiesto['archivos']) || !is_array($manifiesto['archivos'])) {
        return [
            'ok'        => false,
            'estado'    => 'MANIFIESTO_INVALIDO',
            'mensaje'   => 'El manifiesto de integridad SHA-256 está dañado o vacío.',
            'alterados' => [],
            'faltantes' => [],
        ];
    }

    $actual      = calcularEstadoArchivosCriticos();
    $alterados   = [];
    $faltantes   = [];
    $verificados = 0;

    foreach ($manifiesto['archivos'] as $rel => $esperado) {
        $infoAct = $actual[$rel] ?? null;
        if (!$infoAct || empty($infoAct['existe'])) {
            $faltantes[] = $rel;
            continue;
        }
        $hashEsp = (string)($esperado['sha256'] ?? '');
        $hashAct = (string)($infoAct['sha256'] ?? '');
        if ($hashEsp === '' || !hash_equals($hashEsp, $hashAct)) {
            $alterados[] = [
                'archivo'  => $rel,
                'esperado' => substr($hashEsp, 0, 16) . '...',
                'actual'   => substr($hashAct, 0, 16) . '...',
            ];
            continue;
        }
        $verificados++;
    }

    $politica = verificarPoliticaCabecerasHtaccess();
    $todoOk = empty($alterados) && empty($faltantes) && !empty($politica['ok']);

    $resultado = [
        'ok'                 => $todoOk,
        'estado'             => $todoOk ? 'OK' : 'ALERTA_INTEGRIDAD',
        'verificado_el'      => date('Y-m-d H:i:s'),
        'manifiesto_fecha'   => $manifiesto['generado_el'] ?? '',
        'archivos_ok'        => $verificados,
        'archivos_esperados' => count($manifiesto['archivos']),
        'alterados'          => $alterados,
        'faltantes'          => $faltantes,
        'politica_htaccess'  => $politica,
    ];

    if (!$todoOk) {
        if (is_file(obtenerRutaRaizStockMaster() . '/logs/logger.php')) {
            require_once obtenerRutaRaizStockMaster() . '/logs/logger.php';
            if (class_exists('StockMasterLogger') && method_exists('StockMasterLogger', 'app')) {
                StockMasterLogger::app('CRITICAL', 'Integridad PCI 11.6.1', 'Desviación detectada en archivos o cabeceras críticas', [
                    'alterados' => $alterados,
                    'faltantes' => $faltantes,
                    'htaccess'  => $politica['hallazgos'] ?? [],
                ]);
            }
        }
    }

    return $resultado;
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    if (php_sapi_name() === 'cli') {
        global $argv;
        $args = $argv ?? [];
        if (in_array('--generar', $args, true)) {
            $res = generarManifiestoIntegridad();
            echo json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;
            exit(!empty($res['exito']) ? 0 : 1);
        }
        $res = verificarIntegridadSeguridad();
        echo json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;
        exit(!empty($res['ok']) ? 0 : 2);
    }

    require_once __DIR__ . '/../auth/seguridad.php';
    iniciarSesionSegura();
    aplicarCabecerasAntiCacheDinamico();
    header('Content-Type: application/json; charset=UTF-8');

    if (is_file(__DIR__ . '/../auth/conexion.php')) {
        @include_once __DIR__ . '/../auth/conexion.php';
    }
    exigirAccesoAdmin($conexion ?? null, true, '../index.php', true);

    $rol = strtolower(trim((string)($_SESSION['usuario']['rol'] ?? '')));
    if (!in_array($rol, ['root', 'superadmin', 'super_admin'], true)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Acceso restringido a Super Administrador (Root).']);
        exit;
    }

    $res = verificarIntegridadSeguridad();
    http_response_code(!empty($res['ok']) ? 200 : 409);
    echo json_encode($res, JSON_UNESCAPED_UNICODE);
    exit;
}
