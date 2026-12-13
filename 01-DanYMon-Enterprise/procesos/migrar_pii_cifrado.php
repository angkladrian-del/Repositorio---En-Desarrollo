<?php
/**
 * procesos/migrar_pii_cifrado.php — Migrador CLI Idempotente de Cifrado PII en Reposo (LFPDPPP / AES-256-GCM)
 * StockMaster POS Enterprise — Cifra en lotes AES-256-GCM + genera Blind Index HMAC-SHA256 con lectura dual.
 *
 * Modos de uso (exclusivamente CLI):
 *   - Diagnóstico sin escritura: php procesos/migrar_pii_cifrado.php --dry-run
 *   - Migración idempotente    : php procesos/migrar_pii_cifrado.php --aplicar
 */

declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('Acceso exclusivo por línea de comandos (CLI).');
}

require_once __DIR__ . '/../auth/seguridad.php';
require_once __DIR__ . '/../auth/cifrado_pii.php';
require_once __DIR__ . '/../auth/conexion.php';

const STOCKMASTER_MAPA_PII_TABLAS = [
    'directorio_encargos' => [
        'pk'     => 'id_encargo',
        'campos' => [
            'telefono' => ['tipo_sql' => 'VARCHAR(512) NULL', 'hash_col' => 'telefono_hash', 'ctx' => 'telefono'],
            'correo'   => ['tipo_sql' => 'VARCHAR(512) NULL', 'hash_col' => 'correo_hash',   'ctx' => 'correo'],
        ],
    ],
];

function asegurarEsquemaPiiTabla(mysqli $conexion, string $tabla, array $spec): void {
    $resCols = @$conexion->query("SHOW COLUMNS FROM `{$tabla}`");
    if (!$resCols) {
        return;
    }
    $cols = [];
    while ($r = $resCols->fetch_assoc()) {
        $cols[strtolower((string)$r['Field'])] = strtolower((string)($r['Type'] ?? ''));
    }

    foreach ($spec['campos'] as $col => $meta) {
        if (!isset($cols[$col])) {
            continue;
        }
        if (preg_match('/varchar\((\d+)\)/', $cols[$col], $m) && intval($m[1]) < 300) {
            @$conexion->query("ALTER TABLE `{$tabla}` MODIFY COLUMN `{$col}` {$meta['tipo_sql']}");
        }
        $hashCol = $meta['hash_col'];
        if ($hashCol !== null && !isset($cols[$hashCol])) {
            @$conexion->query("ALTER TABLE `{$tabla}` ADD COLUMN `{$hashCol}` VARCHAR(64) NULL");
            @$conexion->query("ALTER TABLE `{$tabla}` ADD INDEX `idx_{$tabla}_{$hashCol}` (`{$hashCol}`)");
        }
    }
}

function ejecutarMigracionPii(mysqli $conexion, bool $aplicar = false): array {
    $masterKey = trim((string)leerPrimeraVariableEntorno(['PII_MASTER_KEY', 'APP_PII_KEY'], ''));
    if ($aplicar && $masterKey === '') {
        return [
            'ok'    => false,
            'error' => 'PII_MASTER_KEY no está configurada en entorno. Configúrala antes de ejecutar --aplicar.',
        ];
    }
    if (!cifradoPiiDisponible()) {
        return [
            'ok'    => false,
            'error' => 'OpenSSL aes-256-gcm no está disponible en este binario PHP.',
        ];
    }

    $resumen = [
        'ok'     => true,
        'modo'   => $aplicar ? 'aplicar' : 'dry-run',
        'fecha'  => date('Y-m-d H:i:s'),
        'tablas' => [],
    ];

    foreach (STOCKMASTER_MAPA_PII_TABLAS as $tabla => $spec) {
        $chk = @$conexion->query("SHOW TABLES LIKE '{$tabla}'");
        if (!$chk || $chk->num_rows === 0) {
            $resumen['tablas'][$tabla] = ['existe' => false, 'total' => 0, 'ya_cifrados' => 0, 'pendientes' => 0, 'migrados' => 0];
            continue;
        }

        if ($aplicar) {
            asegurarEsquemaPiiTabla($conexion, $tabla, $spec);
        }

        $pk = $spec['pk'];
        $campos = array_keys($spec['campos']);
        $selCols = array_merge([$pk], $campos);
        $sqlCols = implode(', ', array_map(static fn($c) => "`{$c}`", $selCols));

        $res = @$conexion->query("SELECT {$sqlCols} FROM `{$tabla}` ORDER BY `{$pk}` ASC");
        $total = 0;
        $yaCifrados = 0;
        $pendientes = 0;
        $migrados = 0;

        if ($res) {
            while ($fila = $res->fetch_assoc()) {
                $total++;
                $idFila = intval($fila[$pk]);
                $sets = [];
                $tipos = '';
                $vals = [];
                $tienePendiente = false;
                $tieneDato = false;

                foreach ($spec['campos'] as $col => $meta) {
                    $valRaw = (string)($fila[$col] ?? '');
                    if ($valRaw === '') {
                        continue;
                    }
                    $tieneDato = true;
                    if (!esValorCifradoPii($valRaw)) {
                        $tienePendiente = true;
                        if ($aplicar) {
                            $cif = cifrarPii($valRaw, "{$tabla}:{$col}:{$idFila}");
                            if ($cif !== '') {
                                $sets[] = "`{$col}` = ?";
                                $tipos .= 's';
                                $vals[] = $cif;
                            }
                            if ($meta['hash_col'] !== null) {
                                $hash = indiceCiegoPii($valRaw, $meta['ctx']);
                                $sets[] = "`{$meta['hash_col']}` = ?";
                                $tipos .= 's';
                                $vals[] = $hash;
                            }
                        }
                    }
                }

                if ($tienePendiente) {
                    $pendientes++;
                    if ($aplicar && !empty($sets)) {
                        $tipos .= 'i';
                        $vals[] = $idFila;
                        $stmtUpd = $conexion->prepare("UPDATE `{$tabla}` SET " . implode(', ', $sets) . " WHERE `{$pk}` = ?");
                        if ($stmtUpd) {
                            $stmtUpd->bind_param($tipos, ...$vals);
                            if ($stmtUpd->execute()) {
                                $migrados++;
                            }
                            $stmtUpd->close();
                        }
                    }
                } elseif ($tieneDato) {
                    $yaCifrados++;
                }
            }
        }

        $resumen['tablas'][$tabla] = [
            'existe'      => true,
            'total'       => $total,
            'ya_cifrados' => $yaCifrados,
            'pendientes'  => $pendientes,
            'migrados'    => $migrados,
        ];
    }

    return $resumen;
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $args = $argv ?? [];
    $aplicar = in_array('--aplicar', $args, true);
    if (!isset($conexion) || !($conexion instanceof mysqli) || $conexion->connect_error) {
        fwrite(STDERR, json_encode(['ok' => false, 'error' => 'Sin conexión activa a la base de datos.']) . PHP_EOL);
        exit(1);
    }
    $out = ejecutarMigracionPii($conexion, $aplicar);
    echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;
    exit(!empty($out['ok']) ? 0 : 1);
}
