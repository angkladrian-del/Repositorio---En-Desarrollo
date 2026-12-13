<?php
// respaldos/sync_engine.php - Motor de sincronización bidireccional, exportación e importación SQL
// StockMaster POS Enterprise — Cifrado AES-256-GCM en reposo (.sql.enc) + Replicación WORM S3/R2

if (session_status() === PHP_SESSION_NONE) {
    if (function_exists('iniciarSesionSegura')) {
        iniciarSesionSegura();
    } else {
        require_once __DIR__ . '/../auth/seguridad.php';
        iniciarSesionSegura();
    }
}

class SyncEngine {
    private $localConfig = [
        'host' => '127.0.0.1',
        'user' => 'root',
        'pass' => '',
        'db'   => 'stockmaster_db',
        'port' => 3306
    ];

    private $cloudConfig = [
        'host' => '',
        'user' => '',
        'pass' => '',
        'db'   => 'stockmaster_db',
        'port' => 4000
    ];

    public $historialDir;
    public $lastError = '';
    private static $cachedCloudCa = null;

    public function __construct() {
        $this->historialDir = __DIR__ . '/historial';
        if (!file_exists($this->historialDir)) {
            @mkdir($this->historialDir, 0750, true);
        }
        $htaccessHist = $this->historialDir . '/.htaccess';
        if (!file_exists($htaccessHist) && is_writable($this->historialDir)) {
            @file_put_contents($htaccessHist, "Require all denied\n");
        }

        require_once dirname(__DIR__) . '/auth/entorno.php';

        if (($localHost = leerVariableEntorno('LOCAL_DB_HOST')) !== '') {
            $this->localConfig['host'] = $localHost;
        }
        if (($localUser = leerVariableEntorno('LOCAL_DB_USER')) !== '') {
            $this->localConfig['user'] = $localUser;
        }
        if (getenv('LOCAL_DB_PASSWORD') !== false || array_key_exists('LOCAL_DB_PASSWORD', $_ENV)) {
            $this->localConfig['pass'] = leerVariableEntorno('LOCAL_DB_PASSWORD', '');
        }
        if (($localDb = leerVariableEntorno('LOCAL_DB_NAME')) !== '') {
            $this->localConfig['db'] = $localDb;
        }
        if (($localPort = leerVariableEntorno('LOCAL_DB_PORT')) !== '') {
            $this->localConfig['port'] = intval($localPort);
        }

        $cloudHost = leerPrimeraVariableEntorno(['CLOUD_DB_HOST', 'TIDB_HOST', 'TiBD_HOST']);
        $cloudUser = leerPrimeraVariableEntorno(['CLOUD_DB_USER', 'TIDB_USER', 'TiBD_USER']);
        $cloudPass = leerPrimeraVariableEntorno(['CLOUD_DB_PASSWORD', 'TIDB_PASSWORD', 'TiBD_PASSWORD']);
        $cloudDb   = leerPrimeraVariableEntorno(['CLOUD_DB_NAME', 'TIDB_DB', 'TIDB_DATABASE', 'TiBD_DB', 'TiBD_DATABASE']);
        $cloudPort = leerPrimeraVariableEntorno(['CLOUD_DB_PORT', 'TIDB_PORT', 'TiBD_PORT'], '4000');

        if ($cloudHost !== '') $this->cloudConfig['host'] = trim($cloudHost);
        if ($cloudUser !== '') $this->cloudConfig['user'] = trim($cloudUser);
        if ($cloudPass !== '') $this->cloudConfig['pass'] = $cloudPass;
        if ($cloudDb   !== '') $this->cloudConfig['db']   = trim($cloudDb);
        if ($cloudPort !== '') $this->cloudConfig['port'] = intval($cloudPort);
    }

    private function aplicarCharsetYModoSql($conn) {
        $conn->set_charset("utf8mb4");
        @$conn->query("SET SESSION sql_mode = 'NO_AUTO_VALUE_ON_ZERO,NO_ENGINE_SUBSTITUTION'");
    }

    private function conectarNube() {
        if (empty($this->cloudConfig['host'])) {
            $this->lastError = 'Credenciales de base de datos en la nube no configuradas aún en .env';
            return null;
        }

        $port = intval(!empty($this->cloudConfig['port']) ? $this->cloudConfig['port'] : 4000);
        $envCa = function_exists('leerPrimeraVariableEntorno')
            ? leerPrimeraVariableEntorno(['MYSQL_ATTR_SSL_CA', 'CLOUD_DB_CA_PATH', 'TIDB_CA_PATH'])
            : (getenv('MYSQL_ATTR_SSL_CA') ?: getenv('CLOUD_DB_CA_PATH') ?: '');

        $caCandidates = array_values(array_unique(array_filter([
            self::$cachedCloudCa,
            $envCa,
            __DIR__ . '/../auth/ca.pem',
            '/etc/ssl/certs/ca-certificates.crt',
            '/etc/pki/tls/certs/ca-bundle.crt',
            '/etc/ssl/cert.pem',
        ], function ($path) {
            return !empty($path) && @file_exists($path);
        })));

        $attempts = [];
        foreach ($caCandidates as $caPath) {
            $attempts[] = ['ca' => $caPath, 'verify' => true];
        }
        // Nunca degradar verificación TLS en producción (CWE-295)
        $esProd = function_exists('esEntornoProduccion') && esEntornoProduccion();
        if (!$esProd) {
            $attempts[] = ['ca' => null, 'verify' => false];
        } elseif (empty($attempts)) {
            $this->lastError = 'Certificado CA TLS requerido en producción para MySQL/TiDB Cloud.';
            return null;
        }

        $lastErr = '';
        $lastErrno = 0;

        foreach ($attempts as $attempt) {
            $conn = @mysqli_init();
            if (!$conn) {
                $this->lastError = 'Error al inicializar MySQLi para base de datos en la nube.';
                return null;
            }
            $conn->options(MYSQLI_OPT_CONNECT_TIMEOUT, 4);
            $conn->options(MYSQLI_OPT_SSL_VERIFY_SERVER_CERT, $attempt['verify']);
            $conn->ssl_set(NULL, NULL, $attempt['ca'], NULL, NULL);

            $ok = @$conn->real_connect(
                $this->cloudConfig['host'],
                $this->cloudConfig['user'],
                $this->cloudConfig['pass'],
                $this->cloudConfig['db'],
                $port,
                NULL,
                MYSQLI_CLIENT_SSL
            );

            if ($ok && !$conn->connect_errno) {
                $this->aplicarCharsetYModoSql($conn);
                if (!empty($attempt['ca'])) {
                    self::$cachedCloudCa = $attempt['ca'];
                }
                return $conn;
            }

            $lastErrno = (int)$conn->connect_errno;
            $lastErr = $conn->connect_error ?: 'Error de conexión a Cloud MySQL / TiDB';

            if (in_array($lastErrno, [1044, 1045, 1049], true)) {
                break;
            }
        }

        $this->lastError = $lastErr !== ''
            ? ($lastErrno ? "[{$lastErrno}] {$lastErr}" : $lastErr)
            : 'Error de conexión a Cloud MySQL / TiDB';
        return null;
    }

    private function conectarLocal() {
        $hostCfg = !empty($this->localConfig['host']) ? $this->localConfig['host'] : '127.0.0.1';
        $user = !empty($this->localConfig['user']) ? $this->localConfig['user'] : 'root';
        $passCfg = (string)($this->localConfig['pass'] ?? '');
        $db = !empty($this->localConfig['db']) ? $this->localConfig['db'] : 'stockmaster_db';
        $port = intval(!empty($this->localConfig['port']) ? $this->localConfig['port'] : 3306);

        $hosts = in_array(strtolower($hostCfg), ['localhost', '127.0.0.1'], true)
            ? ['127.0.0.1', 'localhost']
            : array_values(array_unique([$hostCfg, '127.0.0.1', 'localhost']));

        $passwords = $passCfg !== '' ? [$passCfg, ''] : [''];

        $lastErr = '';
        $lastErrno = 0;

        foreach ($passwords as $pwd) {
            foreach ($hosts as $host) {
                $conn = @mysqli_init();
                if (!$conn) continue;
                $conn->options(MYSQLI_OPT_CONNECT_TIMEOUT, 2);

                $ok = @$conn->real_connect($host, $user, $pwd, $db, $port);
                if ($ok && !$conn->connect_errno) {
                    $this->aplicarCharsetYModoSql($conn);
                    return $conn;
                }

                $lastErrno = (int)$conn->connect_errno;
                $lastErr = $conn->connect_error ?: '';

                if ($lastErrno === 1049) {
                    $tmpConn = @mysqli_init();
                    if ($tmpConn) {
                        $tmpConn->options(MYSQLI_OPT_CONNECT_TIMEOUT, 2);
                        if (@$tmpConn->real_connect($host, $user, $pwd, '', $port)) {
                            $dbSafe = str_replace('`', '``', $db);
                            if (@$tmpConn->query("CREATE DATABASE IF NOT EXISTS `{$dbSafe}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci")
                                && @$tmpConn->select_db($db)) {
                                $this->aplicarCharsetYModoSql($tmpConn);
                                return $tmpConn;
                            }
                            @$tmpConn->close();
                        }
                    }
                }

                if (in_array($lastErrno, [2002, 2003], true)) {
                    break 2;
                }
            }
        }

        $this->lastError = $lastErr !== ''
            ? ($lastErrno ? "[{$lastErrno}] {$lastErr}" : $lastErr)
            : "No se pudo conectar a MySQL Local en el puerto {$port}.";
        return null;
    }

    public function getConnection($type = 'local') {
        mysqli_report(MYSQLI_REPORT_OFF);
        $this->lastError = '';

        if ($type === 'cloud') {
            return $this->conectarNube();
        }
        return $this->conectarLocal();
    }

    public function ensureSyncTable($conn) {
        if (!$conn) return false;
        $sql = "CREATE TABLE IF NOT EXISTS `_sync_control` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `ambiente` VARCHAR(50) NOT NULL,
            `fecha_registro` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `total_tablas` INT DEFAULT 0,
            `total_filas` INT DEFAULT 0,
            `descripcion` VARCHAR(255) DEFAULT '',
            `checksum` VARCHAR(64) DEFAULT ''
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
        return $conn->query($sql);
    }

    public function getStatus($type = 'local') {
        $conn = $this->getConnection($type);
        if (!$conn) {
            return [
                'online' => false,
                'error'  => $this->lastError ?: 'No se pudo conectar al servidor.',
                'tablas' => 0,
                'filas'  => 0,
                'checksum' => '',
                'ultima_modificacion' => null,
                'lista_tablas' => []
            ];
        }

        $this->ensureSyncTable($conn);

        $dbName = ($type === 'cloud') ? $this->cloudConfig['db'] : $this->localConfig['db'];
        $dbSafe = $conn->real_escape_string($dbName);

        // Consulta única consolidada para evitar viajes de red N+1 hacia Cloud MySQL/TiDB
        $resInfo = @$conn->query("SELECT TABLE_NAME, TABLE_ROWS, UPDATE_TIME
                                  FROM information_schema.tables
                                  WHERE table_schema = '{$dbSafe}'
                                    AND TABLE_TYPE = 'BASE TABLE'");
        $tablas = [];
        $totalFilas = 0;
        $checksumArr = [];
        $ultimaMod = null;

        if ($resInfo && $resInfo->num_rows > 0) {
            while ($row = $resInfo->fetch_assoc()) {
                $tbl = $row['TABLE_NAME'];
                if ($tbl === '_sync_control') continue;
                $tablas[] = $tbl;
                $rowCount = intval($row['TABLE_ROWS'] ?? 0);
                $totalFilas += $rowCount;
                $checksumArr[] = "{$tbl}:{$rowCount}";
                if (!empty($row['UPDATE_TIME'])) {
                    if (!$ultimaMod || strtotime($row['UPDATE_TIME']) > strtotime($ultimaMod)) {
                        $ultimaMod = $row['UPDATE_TIME'];
                    }
                }
            }
        } else {
            $res = $conn->query("SHOW TABLES");
            if ($res) {
                while ($row = $res->fetch_array()) {
                    $tbl = $row[0];
                    if ($tbl === '_sync_control') continue;
                    $tablas[] = $tbl;
                    $countRes = @$conn->query("SELECT COUNT(*) FROM `{$tbl}`");
                    $rowCount = $countRes ? intval($countRes->fetch_row()[0]) : 0;
                    $totalFilas += $rowCount;
                    $checksumArr[] = "{$tbl}:{$rowCount}";
                }
            }
        }

        $globalChecksum = hash('sha256', implode('|', $checksumArr));

        $syncRes = @$conn->query("SELECT fecha_registro FROM `_sync_control` ORDER BY id DESC LIMIT 1");
        if ($syncRes && $syncRes->num_rows > 0) {
            $ultimaMod = $syncRes->fetch_assoc()['fecha_registro'] ?? null;
        }

        $stmtInfo = $conn->prepare("SELECT MAX(UPDATE_TIME) as u_time FROM information_schema.tables WHERE table_schema = ?");
        if ($stmtInfo) {
            $stmtInfo->bind_param("s", $dbName);
            $stmtInfo->execute();
            $infoRes = $stmtInfo->get_result();
            if ($infoRes && ($r = $infoRes->fetch_assoc())) {
                $schemaTime = $r['u_time'] ?? null;
                if ($schemaTime && (!$ultimaMod || strtotime($schemaTime) > strtotime($ultimaMod))) {
                    $ultimaMod = $schemaTime;
                }
            }
            $stmtInfo->close();
        }

        $conn->close();

        return [
            'online' => true,
            'tablas' => count($tablas),
            'filas'  => $totalFilas,
            'checksum' => substr($globalChecksum, 0, 16),
            'ultima_modificacion' => $ultimaMod ?: null,
            'lista_tablas' => $tablas
        ];
    }

    public function dumpDatabase($type = 'local', $customFilename = null) {
        $conn = $this->getConnection($type);
        if (!$conn) {
            throw new Exception("No se pudo conectar a la base de datos ({$type}) para exportar.");
        }

        $this->ensureSyncTable($conn);
        $conn->query("SET SESSION sql_mode = 'NO_AUTO_VALUE_ON_ZERO,NO_ENGINE_SUBSTITUTION'");

        $filename = $customFilename ?: "backup_{$type}_" . date('Y-m-d_H-i-s') . ".sql";
        $filepath = $this->historialDir . '/' . $filename;

        $sqlDump = "-- ========================================================\n";
        $sqlDump .= "-- StockMaster POS Sistema de Respaldo y Sincronización\n";
        $sqlDump .= "-- Origen: " . strtoupper($type) . "\n";
        $sqlDump .= "-- Fecha de Generación: " . date('Y-m-d H:i:s') . "\n";
        $sqlDump .= "-- ========================================================\n\n";
        $sqlDump .= "SET FOREIGN_KEY_CHECKS = 0;\n";
        $sqlDump .= "SET NAMES utf8mb4;\n";
        $sqlDump .= "SET SESSION sql_mode = 'NO_AUTO_VALUE_ON_ZERO,NO_ENGINE_SUBSTITUTION';\n\n";

        $res = $conn->query("SHOW TABLES");
        $tablas = [];
        while ($row = $res->fetch_array()) {
            $tablas[] = $row[0];
        }

        foreach ($tablas as $table) {
            $sqlDump .= "-- --------------------------------------------------------\n";
            $sqlDump .= "-- Estructura de tabla: `{$table}`\n";
            $sqlDump .= "-- --------------------------------------------------------\n";
            $sqlDump .= "DROP TABLE IF EXISTS `{$table}`;\n";

            $createRes = $conn->query("SHOW CREATE TABLE `{$table}`");
            if ($createRes && $createRow = $createRes->fetch_row()) {
                $sqlDump .= $createRow[1] . ";\n\n";
            }

            $dataRes = $conn->query("SELECT * FROM `{$table}`");
            if ($dataRes && $dataRes->num_rows > 0) {
                $sqlDump .= "-- Datos de tabla: `{$table}`\n";
                $cols = [];
                foreach ($dataRes->fetch_fields() as $f) {
                    $cols[] = "`" . $f->name . "`";
                }
                $colsList = implode(", ", $cols);

                $rowsBuffer = [];
                while ($dataRow = $dataRes->fetch_assoc()) {
                    $vals = [];
                    foreach ($dataRow as $val) {
                        $vals[] = is_null($val) ? "NULL" : "'" . $conn->real_escape_string($val) . "'";
                    }
                    $rowsBuffer[] = "(" . implode(", ", $vals) . ")";

                    if (count($rowsBuffer) >= 100) {
                        $sqlDump .= "INSERT INTO `{$table}` ({$colsList}) VALUES \n" . implode(",\n", $rowsBuffer) . ";\n";
                        $rowsBuffer = [];
                    }
                }

                if (count($rowsBuffer) > 0) {
                    $sqlDump .= "INSERT INTO `{$table}` ({$colsList}) VALUES \n" . implode(",\n", $rowsBuffer) . ";\n";
                }
                $sqlDump .= "\n";
            }
        }

        $sqlDump .= "SET FOREIGN_KEY_CHECKS = 1;\n";

        file_put_contents($filepath, $sqlDump);
        $conn->close();

        // Cifrado opcional AES-256-GCM (.sql.enc) + replicación WORM (S3 / Cloudflare R2 Object Lock)
        $archivoCifrado = null;
        $resultadoWorm  = null;
        $encryptFlag = strtolower(trim((string)leerVariableEntorno('BACKUP_ENCRYPT_AT_REST', '0')));
        $wormEndpoint = trim((string)leerVariableEntorno('WORM_S3_ENDPOINT', ''));
        if (in_array($encryptFlag, ['1', 'true', 'yes'], true) || $wormEndpoint !== '') {
            if (is_file(dirname(__DIR__) . '/auth/cifrado_pii.php')) {
                require_once dirname(__DIR__) . '/auth/cifrado_pii.php';
                $rutaEnc = $filepath . '.enc';
                if (function_exists('cifrarArchivoBinarioPii') && cifrarArchivoBinarioPii($filepath, $rutaEnc)) {
                    $archivoCifrado = basename($rutaEnc);
                    if ($wormEndpoint !== '' && is_file(__DIR__ . '/worm_uploader.php')) {
                        require_once __DIR__ . '/worm_uploader.php';
                        if (function_exists('subirRespaldoWormS3')) {
                            $resultadoWorm = subirRespaldoWormS3($rutaEnc);
                        }
                    }
                }
            }
        }

        return [
            'success'          => true,
            'filename'         => $filename,
            'filepath'         => $filepath,
            'size'             => filesize($filepath),
            'encrypted_file'   => $archivoCifrado,
            'worm_replication' => $resultadoWorm,
        ];
    }

    public function importSQL($type, $filepath) {
        if (!file_exists($filepath)) {
            throw new Exception("El archivo SQL especificado no existe: {$filepath}");
        }

        $conn = $this->getConnection($type);
        if (!$conn) {
            throw new Exception("No se pudo conectar a la base de datos destino ({$type}) para importar.");
        }

        if (str_ends_with(strtolower($filepath), '.sql.enc')) {
            if (!is_file(dirname(__DIR__) . '/auth/cifrado_pii.php')) {
                throw new Exception("Módulo de descifrado PII no disponible para importar respaldo cifrado.");
            }
            require_once dirname(__DIR__) . '/auth/cifrado_pii.php';
            $sqlContent = descifrarArchivoBinarioPii($filepath);
            if ($sqlContent === null) {
                throw new Exception("No se pudo descifrar el archivo de respaldo (.sql.enc): clave incorrecta o archivo alterado.");
            }
        } else {
            $sqlContent = file_get_contents($filepath);
        }

        if (empty($sqlContent)) {
            throw new Exception("El archivo de respaldo está vacío.");
        }

        $conn->query("SET FOREIGN_KEY_CHECKS = 0;");
        $conn->query("SET SESSION sql_mode = 'ANSI_QUOTES,NO_AUTO_VALUE_ON_ZERO,NO_ENGINE_SUBSTITUTION';");
        $conn->set_charset("utf8mb4");

        if ($conn->multi_query($sqlContent)) {
            do {
                if ($res = $conn->store_result()) {
                    $res->free();
                }
            } while ($conn->more_results() && $conn->next_result());
        }

        if ($conn->errno) {
            $error = $conn->error;
            $conn->close();
            throw new Exception("Error durante la importación SQL: " . $error);
        }

        $conn->query("SET FOREIGN_KEY_CHECKS = 1;");

        $this->ensureSyncTable($conn);
        $ahora = date('Y-m-d H:i:s');
        $desc = "Sincronizado/Restaurado desde: " . basename($filepath);
        $stmtSync = $conn->prepare("INSERT INTO `_sync_control` (ambiente, fecha_registro, descripcion) VALUES (?, ?, ?)");
        if ($stmtSync) {
            $stmtSync->bind_param("sss", $type, $ahora, $desc);
            $stmtSync->execute();
            $stmtSync->close();
        }

        $conn->close();
        if (file_exists(dirname(__DIR__) . '/procesos/cache_dashboard.json')) {
            @unlink(dirname(__DIR__) . '/procesos/cache_dashboard.json');
        }

        return true;
    }

    public function synchronize($from = 'local', $to = 'cloud') {
        @set_time_limit(300);

        $destStatus = $this->getStatus($to);
        $snapshotName = null;
        if ($destStatus['online'] && $destStatus['tablas'] > 0) {
            $snap = $this->dumpDatabase($to, "snapshot_previo_{$to}_" . date('Y-m-d_H-i-s') . ".sql");
            $snapshotName = $snap['filename'];
        }

        $syncDump = $this->dumpDatabase($from, "sync_{$from}_to_{$to}_" . date('Y-m-d_H-i-s') . ".sql");
        $this->importSQL($to, $syncDump['filepath']);

        $connFrom = $this->getConnection($from);
        if ($connFrom) {
            $this->ensureSyncTable($connFrom);
            $ahora = date('Y-m-d H:i:s');
            $descFrom = "Sincronizado hacia {$to}";
            $stmtSyncFrom = $connFrom->prepare("INSERT INTO `_sync_control` (ambiente, fecha_registro, descripcion) VALUES (?, ?, ?)");
            if ($stmtSyncFrom) {
                $stmtSyncFrom->bind_param("sss", $from, $ahora, $descFrom);
                $stmtSyncFrom->execute();
                $stmtSyncFrom->close();
            }
            $connFrom->close();
        }

        return [
            'success'         => true,
            'snapshot_previo' => $snapshotName,
            'archivo_sync'    => $syncDump['filename'],
            'mensaje'         => "Sincronización de [{$from}] a [{$to}] completada exitosamente."
        ];
    }

    public function getBackupsList() {
        $sqlFiles = glob($this->historialDir . '/*.sql') ?: [];
        $encFiles = glob($this->historialDir . '/*.sql.enc') ?: [];
        $files = array_merge($sqlFiles, $encFiles);
        $list = [];

        if ($files) {
            usort($files, function ($a, $b) {
                return filemtime($b) - filemtime($a);
            });

            foreach ($files as $file) {
                $bn = basename($file);
                $tipo = 'manual';
                if (strpos($bn, 'snapshot_previo') !== false) {
                    $tipo = 'seguridad_preventiva';
                } elseif (strpos($bn, 'sync_') !== false) {
                    $tipo = 'sincronizacion';
                }

                $list[] = [
                    'filename'  => $bn,
                    'tipo'      => $tipo,
                    'cifrado'   => str_ends_with(strtolower($bn), '.sql.enc'),
                    'tamano'    => $this->formatBytes(filesize($file)),
                    'bytes'     => filesize($file),
                    'fecha'     => date('Y-m-d H:i:s', filemtime($file)),
                    'fecha_fmt' => date('d/m/Y h:i A', filemtime($file))
                ];
            }
        }

        return $list;
    }

    public function formatBytes($bytes, $precision = 2) {
        $units = ['B', 'KB', 'MB', 'GB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        $bytes /= pow(1024, $pow);
        return round($bytes, $precision) . ' ' . $units[$pow];
    }
}
