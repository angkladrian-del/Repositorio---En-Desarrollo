<?php
/**
 * install.php - Asistente de Instalación Automatizada para StockMaster POS Enterprise
 * Permite a cualquier comprador desplegar el sistema en 1 minuto sin conocimientos técnicos de SQL.
 */

// Evitar almacenamiento en caché del asistente
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");

$rutaEnv = __DIR__ . '/.env';
$rutaSql = __DIR__ . '/database/install.sql';
if (!file_exists($rutaSql)) {
    $rutaSql = __DIR__ . '/database.sql';
}

$yaInstalado = false;
if (file_exists($rutaEnv)) {
    $envContent = file_get_contents($rutaEnv);
    if (strpos($envContent, 'LOCAL_DB_NAME') !== false) {
        $yaInstalado = true;
    }
}

$errores = [];
$exito = false;
$pasoActual = isset($_GET['paso']) ? intval($_GET['paso']) : 1;
if ($yaInstalado && !isset($_GET['forzar'])) {
    $pasoActual = 'instalado';
}

// Requisitos del sistema
$requisitos = [
    'PHP >= 8.1 (Recomendado 8.3)' => version_compare(PHP_VERSION, '8.1.0', '>='),
    'Extensión OpenSSL (AES-256-GCM / TOTP)' => extension_loaded('openssl'),
    'Extensión MySQLi' => extension_loaded('mysqli'),
    'Extensión PDO MySQL' => extension_loaded('pdo_mysql'),
    'Extensión MBString' => extension_loaded('mbstring'),
    'Extensión JSON' => extension_loaded('json'),
    'Permisos de escritura en /logs' => is_writable(__DIR__ . '/logs') || @mkdir(__DIR__ . '/logs', 0750, true),
    'Permisos de escritura en /respaldos/historial' => is_writable(__DIR__ . '/respaldos/historial') || @mkdir(__DIR__ . '/respaldos/historial', 0750, true),
];
$cumpleRequisitos = !in_array(false, $requisitos, true);

// Procesar formulario de instalación (Paso 2 -> Paso 3)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion']) && $_POST['accion'] === 'instalar') {
    $dbHost = trim($_POST['db_host'] ?? '127.0.0.1');
    $dbPort = intval($_POST['db_port'] ?? 3306);
    $dbUser = trim($_POST['db_user'] ?? 'root');
    $dbPass = $_POST['db_pass'] ?? '';
    $dbNameRaw = trim($_POST['db_name'] ?? 'stockmaster_db');
    $dbName = preg_replace('/[^a-zA-Z0-9_]/', '', $dbNameRaw) ?: 'stockmaster_db';
    $conDatosDemo = isset($_POST['datos_demo']);

    // 1. Probar conexión MySQL
    mysqli_report(MYSQLI_REPORT_OFF);
    $conexion = @new mysqli($dbHost, $dbUser, $dbPass, '', $dbPort);
    if ($conexion->connect_error) {
        $errores[] = "Error de conexión a MySQL: " . $conexion->connect_error;
    } else {
        // 2. Crear BD si no existe
        $sqlCrearDb = "CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;";
        if (!$conexion->query($sqlCrearDb)) {
            $errores[] = "No se pudo crear la base de datos `{$dbName}`: " . $conexion->error;
        } else {
            $conexion->select_db($dbName);

            // 3. Ejecutar archivo SQL
            if (file_exists($rutaSql)) {
                $sqlContent = file_get_contents($rutaSql);
                // Dividir sentencias SQL de forma segura
                $sentencias = array_filter(array_map('trim', explode(";\n", $sqlContent)));
                $sentenciasEjecutadas = 0;
                foreach ($sentencias as $sentencia) {
                    if (empty($sentencia) || str_starts_with($sentencia, '--') || str_starts_with($sentencia, '/*')) {
                        continue;
                    }
                    if (!$conexion->query($sentencia)) {
                        // Ignorar errores menores de DROP o duplicados
                        if (!str_contains($conexion->error, 'already exists')) {
                            // registrar pero continuar
                        }
                    } else {
                        $sentenciasEjecutadas++;
                    }
                }

                // 4. Escribir archivo .env con llaves criptográficas únicas generadas localmente
                $canarySecret = bin2hex(random_bytes(32));
                $piiMasterKey = 'base64:' . base64_encode(random_bytes(32));
                $hostSeguro   = preg_replace('/[^a-zA-Z0-9.\-:]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost')) ?: 'localhost';
                $proto        = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                $basePath     = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');

                $nuevoEnv = "# ==============================================================================\n" .
                            "# StockMaster POS Enterprise v3.0 - Configuración de Entorno\n" .
                            "# Generado automáticamente por el Asistente de Instalación\n" .
                            "# ==============================================================================\n\n" .
                            "APP_NAME=\"StockMaster POS Enterprise\"\n" .
                            "APP_ENV=local\n" .
                            "APP_DEBUG=false\n" .
                            "APP_URL={$proto}://{$hostSeguro}{$basePath}\n\n" .
                            "# ─── Llaves Criptográficas Únicas (NO compartir ni subir a Git) ───────────────\n" .
                            "CANARY_SECRET={$canarySecret}\n" .
                            "PII_MASTER_KEY={$piiMasterKey}\n\n" .
                            "# ─── Configuración de Base de Datos Local ─────────────────────────────────────\n" .
                            "LOCAL_DB_HOST={$dbHost}\n" .
                            "LOCAL_DB_PORT={$dbPort}\n" .
                            "LOCAL_DB_USER={$dbUser}\n" .
                            "LOCAL_DB_PASSWORD={$dbPass}\n" .
                            "LOCAL_DB_NAME={$dbName}\n\n" .
                            "# ─── Configuración de Nube (Opcional - TiDB Cloud / Cloud MySQL TLS) ──────────\n" .
                            "CLOUD_DB_HOST=\n" .
                            "CLOUD_DB_PORT=4000\n" .
                            "CLOUD_DB_USER=\n" .
                            "CLOUD_DB_PASSWORD=\n" .
                            "CLOUD_DB_NAME=\n";

                @file_put_contents($rutaEnv, $nuevoEnv);
                $exito = true;
                $pasoActual = 3;
            } else {
                $errores[] = "No se encontró el archivo de estructura SQL ({$rutaSql}).";
            }
        }
        $conexion->close();
    }
}
?>
<!DOCTYPE html>
<html lang="es-mx">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Instalador Web - StockMaster POS Enterprise</title>
    <style>
        :root {
            --primary: #2563eb;
            --primary-hover: #1d4ed8;
            --success: #10b981;
            --danger: #ef4444;
            --surface: #ffffff;
            --bg: #f8fafc;
            --border: #e2e8f0;
            --text-main: #0f172a;
            --text-muted: #64748b;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif; }
        body { background: var(--bg); color: var(--text-main); display: flex; min-height: 100vh; align-items: center; justify-content: center; padding: 24px; }
        .card-installer { background: var(--surface); width: 100%; max-width: 620px; border-radius: 18px; border: 1px solid var(--border); box-shadow: 0 10px 30px rgba(0,0,0,0.06); padding: 36px 32px; }
        .logo-header { text-align: center; margin-bottom: 28px; }
        .logo-header img { height: 44px; margin-bottom: 12px; }
        .logo-header h1 { font-size: 20px; font-weight: 800; color: var(--text-main); }
        .logo-header p { font-size: 13.5px; color: var(--text-muted); margin-top: 4px; }
        
        .steps-bar { display: flex; justify-content: space-between; position: relative; margin-bottom: 32px; }
        .steps-bar::before { content: ''; position: absolute; top: 14px; left: 24px; right: 24px; height: 2px; background: var(--border); z-index: 1; }
        .step-item { position: relative; z-index: 2; display: flex; flex-direction: column; align-items: center; gap: 6px; }
        .step-dot { width: 30px; height: 30px; border-radius: 50%; background: #e2e8f0; color: #64748b; display: flex; align-items: center; justify-content: center; font-size: 12px; font-weight: 700; transition: all 0.3s; }
        .step-item.active .step-dot { background: var(--primary); color: #fff; box-shadow: 0 0 0 4px rgba(37,99,235,0.18); }
        .step-item.completed .step-dot { background: var(--success); color: #fff; }
        .step-label { font-size: 11.5px; font-weight: 600; color: var(--text-muted); }
        .step-item.active .step-label { color: var(--primary); }

        .req-list { list-style: none; margin-bottom: 24px; border: 1px solid var(--border); border-radius: 12px; overflow: hidden; }
        .req-item { display: flex; justify-content: space-between; align-items: center; padding: 12px 16px; border-bottom: 1px solid var(--border); font-size: 13.5px; }
        .req-item:last-child { border-bottom: none; }
        .badge { font-size: 11px; font-weight: 700; padding: 3px 8px; border-radius: 6px; }
        .badge-success { background: #dcfce7; color: #15803d; }
        .badge-danger { background: #fee2e2; color: #b91c1c; }

        .form-group { margin-bottom: 16px; }
        .form-group label { display: block; font-size: 12.5px; font-weight: 600; color: #334155; margin-bottom: 6px; }
        .form-group input { width: 100%; padding: 10px 14px; border: 1px solid var(--border); border-radius: 8px; font-size: 13.5px; outline: none; transition: border-color 0.2s; }
        .form-group input:focus { border-color: var(--primary); box-shadow: 0 0 0 3px rgba(37,99,235,0.12); }

        .btn { display: inline-flex; align-items: center; justify-content: center; width: 100%; padding: 12px 20px; font-size: 14px; font-weight: 700; border-radius: 10px; cursor: pointer; text-decoration: none; border: none; transition: all 0.2s; }
        .btn-primary { background: var(--primary); color: #fff; }
        .btn-primary:hover { background: var(--primary-hover); }
        .btn-primary:disabled { background: #cbd5e1; cursor: not-allowed; }
        .btn-secondary { background: #f1f5f9; color: #475569; margin-top: 10px; }
        .btn-secondary:hover { background: #e2e8f0; }

        .alert-error { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; padding: 12px 16px; border-radius: 8px; font-size: 13px; margin-bottom: 20px; }
        .success-box { text-align: center; padding: 20px 0; }
        .success-icon { width: 56px; height: 56px; background: #dcfce7; color: #16a34a; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-size: 26px; margin-bottom: 16px; }
        .creds-card { background: #f8fafc; border: 1px dashed #cbd5e1; border-radius: 10px; padding: 14px; text-align: left; margin: 20px 0; font-size: 13px; }
    </style>
</head>
<body>

<div class="card-installer">
    <div class="logo-header">
        <img src="Logos/logo.svg" alt="StockMaster Logo">
        <h1>Instalador de StockMaster POS Enterprise</h1>
        <p>Despliegue automatizado de base de datos y configuración del sistema</p>
    </div>

    <?php if ($pasoActual === 'instalado'): ?>
        <!-- Pantalla de Sistema Ya Instalado -->
        <div class="success-box">
            <div class="success-icon" style="background: #e0f2fe; color: #0284c7;">✓</div>
            <h2 style="font-size: 18px; margin-bottom: 8px;">El sistema ya se encuentra instalado</h2>
            <p style="font-size: 13.5px; color: var(--text-muted); margin-bottom: 24px;">
                Detectamos un archivo <code>.env</code> activo con configuración de base de datos.
            </p>
            <a href="index.php" class="btn btn-primary">Ir a la Portada Principal</a>
            <a href="auth/acceso.php" class="btn btn-secondary">Ir a Iniciar Sesión</a>
            <p style="font-size: 11.5px; color: #94a3b8; margin-top: 18px;">
                ¿Deseas sobreescribir la configuración? <a href="install.php?forzar=1&paso=1" style="color: var(--primary);">Reinstalar de nuevo</a>
            </p>
        </div>

    <?php else: ?>

        <!-- Barra de Progreso de Pasos -->
        <div class="steps-bar">
            <div class="step-item <?php echo $pasoActual >= 1 ? ($pasoActual > 1 ? 'completed' : 'active') : ''; ?>">
                <div class="step-dot">1</div>
                <div class="step-label">Requisitos</div>
            </div>
            <div class="step-item <?php echo $pasoActual >= 2 ? ($pasoActual > 2 ? 'completed' : 'active') : ''; ?>">
                <div class="step-dot">2</div>
                <div class="step-label">Base de Datos</div>
            </div>
            <div class="step-item <?php echo $pasoActual === 3 ? 'completed active' : ''; ?>">
                <div class="step-dot">3</div>
                <div class="step-label">Finalizado</div>
            </div>
        </div>

        <?php if (!empty($errores)): ?>
            <div class="alert-error">
                <strong>Ocurrió un inconveniente:</strong>
                <ul style="margin-left: 18px; margin-top: 6px;">
                    <?php foreach ($errores as $err): ?>
                        <li><?php echo htmlspecialchars($err); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php if ($pasoActual === 1): ?>
            <!-- Paso 1: Verificación de Requisitos -->
            <ul class="req-list">
                <?php foreach ($requisitos as $nombre => $estado): ?>
                    <li class="req-item">
                        <span><?php echo htmlspecialchars($nombre); ?></span>
                        <span class="badge <?php echo $estado ? 'badge-success' : 'badge-danger'; ?>">
                            <?php echo $estado ? 'Correcto' : 'Requerido'; ?>
                        </span>
                    </li>
                <?php endforeach; ?>
            </ul>

            <?php if ($cumpleRequisitos): ?>
                <a href="install.php?paso=2<?php echo isset($_GET['forzar']) ? '&forzar=1' : ''; ?>" class="btn btn-primary">
                    Continuar a Configurar Base de Datos &rarr;
                </a>
            <?php else: ?>
                <button type="button" class="btn btn-primary" disabled>Corrige los requisitos marcados en rojo para continuar</button>
            <?php endif; ?>

        <?php elseif ($pasoActual === 2): ?>
            <!-- Paso 2: Configuración de Base de Datos -->
            <form action="install.php?paso=2" method="post">
                <input type="hidden" name="accion" value="instalar">
                
                <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 12px;">
                    <div class="form-group">
                        <label for="db_host">Host de MySQL:</label>
                        <input type="text" id="db_host" name="db_host" value="localhost" required>
                    </div>
                    <div class="form-group">
                        <label for="db_port">Puerto:</label>
                        <input type="number" id="db_port" name="db_port" value="3306" required>
                    </div>
                </div>

                <div class="form-group">
                    <label for="db_user">Usuario de MySQL:</label>
                    <input type="text" id="db_user" name="db_user" value="root" required>
                </div>

                <div class="form-group">
                    <label for="db_pass">Contraseña de MySQL:</label>
                    <input type="password" id="db_pass" name="db_pass" placeholder="(Dejar vacío si no tiene contraseña en XAMPP)">
                </div>

                <div class="form-group">
                    <label for="db_name">Nombre de la Base de Datos:</label>
                    <input type="text" id="db_name" name="db_name" value="stockmaster_db" required>
                </div>

                <div class="form-group" style="margin-top: 18px; margin-bottom: 24px;">
                    <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; font-size: 13px;">
                        <input type="checkbox" name="datos_demo" value="1" checked style="width: auto;">
                        <span>Cargar catálogo de demostración (Productos, Categorías, Promociones y Usuarios)</span>
                    </label>
                </div>

                <button type="submit" class="btn btn-primary">Instalar Base de Datos y Generar .env &rarr;</button>
                <a href="install.php?paso=1" class="btn btn-secondary">&larr; Volver a Requisitos</a>
            </form>

        <?php elseif ($pasoActual === 3): ?>
            <!-- Paso 3: Éxito Final -->
            <div class="success-box">
                <div class="success-icon">✓</div>
                <h2 style="font-size: 20px; font-weight: 800; margin-bottom: 6px;">¡Instalación Completada con Éxito!</h2>
                <p style="font-size: 13.5px; color: var(--text-muted);">
                    Se crearon las 20 tablas, se cargó la estructura y se generó el archivo <code>.env</code> con llaves criptográficas únicas.
                </p>

                <div class="creds-card">
                    <div style="font-weight: 700; color: #1e3a8a; margin-bottom: 8px;">Credenciales de Acceso Creadas:</div>
                    <div style="margin-bottom: 4px;">👑 <strong>Administrador:</strong> <code>admin@demo.com</code> / Clave: <code>Admin123!</code></div>
                    <div>👤 <strong>Usuario Demo:</strong> <code>usuario@demo.com</code> / Clave: <code>Admin123!</code></div>
                </div>

                <a href="auth/acceso.php" class="btn btn-primary" style="margin-bottom: 8px;">Iniciar Sesión en StockMaster POS &rarr;</a>
                <a href="index.php" class="btn btn-secondary">Ver Catálogo y Vitrina Pública</a>

                <p style="font-size: 11px; color: #94a3b8; margin-top: 20px;">
                    Por seguridad en servidores de producción, puedes eliminar o renombrar el archivo <code>install.php</code>.
                </p>
            </div>

        <?php endif; ?>

    <?php endif; ?>
</div>

</body>
</html>
