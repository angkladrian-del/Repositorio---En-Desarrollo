<?php
// mantenimiento/mantenimiento.php - Herramientas de Respaldos SQL y Mantenimiento de BD.
require_once __DIR__ . '/../auth/seguridad.php';
iniciarSesionSegura();

$esAdmin = (isset($_SESSION['usuario']) && in_array(strtolower($_SESSION['usuario']['rol'] ?? ''), ['admin', 'root']));
if (!$esAdmin) {
    header('Location: ../index.php');
    exit;
}

$dbConectado = false;
$mensajeDb = "";
if (file_exists('../auth/conexion.php')) {
    include '../auth/conexion.php';
    if (isset($conexion) && !$conexion->connect_error) {
        $dbConectado = true;
        $mensajeDb = "Conectado a MySQL (" . $nombre_bd . ")";
    } else {
        $mensajeDb = "Error de conexión a BD";
    }
}
?>
<!DOCTYPE html>
<html lang="es-mx">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Respaldos y Mantenimiento - StockMaster POS</title>
    <?php $archivosCss = ['styles', 'app-enterprise']; include __DIR__ . '/../componentes/cargador_css.php'; ?>
    <script src="../js/vendor/lucide.min.js?v=0.469.0" integrity="sha384-hJnF5AwidE18GSWTAGHv3ByzzvfNZ1Tcx5y1UUV3WkauuMCEzBJBMSwSt/PUPXnM"></script>
    <script src="../js/app-header.js?v=<?php echo defined('STOCKMASTER_APP_VERSION') ? STOCKMASTER_APP_VERSION : '3.0.0'; ?>"></script>
</head>
<body>
    <?php include __DIR__ . '/../componentes/cabecera.php'; ?>
    <div class="layout-inferior">
        <!-- Barra lateral fija de navegación modular -->
        <?php include __DIR__ . '/../componentes/sidebar.php'; ?>

        <main class="area-trabajo">
            <div class="cintillo"><p>Herramientas de Mantenimiento, Optimización de Tablas y Backup SQL de la Base de Datos.</p></div>
            <div class="contenido">
                <div class="dashboard-header" style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 20px;">
                    <div>
                        <h2>Respaldos y Mantenimiento 💾</h2>
                        <p>Exportación de copias de seguridad de la base de datos MySQL y sincronización en la nube.</p>
                    </div>
                    <div>
                        <a href="../respaldos/index.php" class="btn-primario" style="display: inline-flex; align-items: center; gap: 8px; text-decoration: none; padding: 9px 16px; font-size: 13px; font-weight: 700;">
                            <i data-lucide="cloud" style="width: 16px; height: 16px;"></i> Panel Cloud y Respaldos
                        </a>
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px;">
                    <div class="panel-box">
                        <div class="panel-title" style="margin-bottom: 12px;">
                            <div class="panel-title-text"><i data-lucide="database" style="width: 18px; height: 18px; color: var(--accent);"></i> Copia de Seguridad SQL</div>
                            <span class="badge-status">Exportación</span>
                        </div>
                        <p style="font-size: 13px; color: var(--color-texto-suave); margin-bottom: 16px;">Genera una copia descargable en vivo con los registros de la base de datos.</p>
                        <a href="../procesos/exportar_excel.php" class="btn-primario" style="display: block; width: 100%; text-align: center; text-decoration: none; padding: 10px; font-weight: 700; border-radius: 10px;">Exportar Todo el Catálogo</a>
                    </div>

                    <div class="panel-box">
                        <div class="panel-title" style="margin-bottom: 12px;">
                            <div class="panel-title-text"><i data-lucide="wrench" style="width: 18px; height: 18px; color: var(--accent);"></i> Diagnóstico de Tablas MySQL</div>
                            <span class="badge-status">BD Activa</span>
                        </div>
                        <div style="font-size: 12px; color: var(--color-texto); display: flex; flex-direction: column; gap: 6px; margin-bottom: 16px;">
                            <?php
                            $tablasListado = ['productos', 'usuarios', 'proveedores', 'categorias', 'kardex_movimientos', 'notificaciones_plantillas', 'promociones'];
                            foreach ($tablasListado as $tblName):
                                $cantF = 0;
                                if ($dbConectado) {
                                    $resT = @$conexion->query("SELECT COUNT(*) as t FROM `{$tblName}`");
                                    if ($resT && $rT = $resT->fetch_assoc()) {
                                        $cantF = intval($rT['t']);
                                    }
                                }
                            ?>
                                <div style="display: flex; justify-content: space-between; border-bottom: 1px dashed rgba(255,255,255,0.1); padding-bottom: 4px;">
                                    <span>Tabla <code><?php echo htmlspecialchars($nombre_bd ?? 'stockmaster_db'); ?>.<?php echo $tblName; ?></code></span>
                                    <strong style="color: var(--accent);"><?php echo $cantF; ?> reg.</strong>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>
    <footer class="pie-pagina" style="display: flex; justify-content: space-between; padding: 16px 30px;">
        <p>&copy; 2026 StockMaster POS.</p>
    </footer>
</body>
</html>
