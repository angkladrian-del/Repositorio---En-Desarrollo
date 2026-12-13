<?php
// respaldos/index.php - Panel de Sincronización Bidireccional y Gestión de Respaldos
require_once __DIR__ . '/../auth/seguridad.php';
require_once __DIR__ . '/../auth/conexion.php';
aplicarCabecerasAntiCacheDinamico();
exigirAccesoAdmin($conexion ?? null, false, '../index.php');
?>
<!DOCTYPE html>
<html lang="es-mx">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sincronización y Respaldos - StockMaster POS</title>
    <?php $archivosCss = ['styles', 'app-enterprise', 'respaldos']; include __DIR__ . '/../componentes/cargador_css.php'; ?>
    <!-- Hoja de estilos modular para el Centro de Sincronización y Respaldos -->
    <script src="../js/vendor/lucide.min.js?v=0.469.0" integrity="sha384-hJnF5AwidE18GSWTAGHv3ByzzvfNZ1Tcx5y1UUV3WkauuMCEzBJBMSwSt/PUPXnM"></script>
    <script src="../js/app-header.js?v=<?php echo defined('STOCKMASTER_APP_VERSION') ? STOCKMASTER_APP_VERSION : '3.0.0'; ?>"></script>
</head>
<body>
    <?php include __DIR__ . '/../componentes/cabecera.php'; ?>

    <div class="layout-inferior">
        <?php include __DIR__ . '/../componentes/sidebar.php'; ?>

        <main class="area-trabajo">
            <div class="cintillo">
                <p>Centro de Sincronización de Datos</p>
            </div>

            <div class="contenido sync-container">
                
                <!-- Encabezado de la Sección -->
                <div class="dashboard-header">
                    <div>
                        <h2>Sincronización y Respaldos ☁️💻</h2>
                        <p style="color: var(--color-texto-suave); font-weight: 500; margin-top: 4px;">Gestiona el flujo de información entre tu servidor local y tu base de datos en la nube (TLS/SSL) con respaldos cifrados y soporte WORM.</p>
                    </div>
                </div>

                <!-- Barra de Recomendación Inteligente -->
                <div class="sync-recommendation-bar" id="recommendation-bar">
                    <div style="display: flex; align-items: center; gap: 16px;">
                        <div class="sync-sparkle-box">
                            <i data-lucide="sparkles" class="sync-sparkle-icon"></i>
                        </div>
                        <div>
                            <div class="sync-recom-tag">Diagnóstico Inteligente</div>
                            <div id="recom-text" class="sync-recom-msg">Analizando estado de ambas bases de datos...</div>
                        </div>
                    </div>
                    <div style="display: flex; gap: 10px;" id="recom-buttons">
                        <button type="button" class="btn-sync-action btn-primary-sync" id="btn-auto-sync" data-sync-dir="auto">
                            <i data-lucide="zap"></i> Sincronizar Automático
                        </button>
                    </div>
                </div>

                <!-- Tarjetas de Estado (Local vs Nube) -->
                <div class="grid-status">
                    <!-- Base Local -->
                    <div class="card-db" id="card-local">
                        <div class="card-db-header">
                            <div style="display: flex; align-items: center; gap: 10px;">
                                <div class="db-card-icon-box db-icon-local">
                                    <i data-lucide="hard-drive"></i>
                                </div>
                                <div>
                                    <h3>Base de Datos Local</h3>
                                    <span>MySQL (Servidor Local)</span>
                                </div>
                            </div>
                            <span class="badge-status badge-offline" id="badge-local">Conectando...</span>
                        </div>

                        <div class="sync-metric-grid">
                            <div class="metric-box">
                                <label>Total Tablas</label>
                                <div class="val" id="local-tablas">--</div>
                            </div>
                            <div class="metric-box">
                                <label>Total Registros</label>
                                <div class="val" id="local-filas">--</div>
                            </div>
                        </div>

                        <div class="db-timestamp">
                            <i data-lucide="clock" style="width: 14px; height: 14px;"></i>
                            <span>Última modificación: <strong id="local-fecha">--</strong></span>
                        </div>

                        <div style="margin-top: 16px; border-top: 1px solid var(--color-borde); padding-top: 14px;">
                            <button type="button" class="btn-sync-action btn-outline-sync" style="width: 100%; justify-content: center;" data-sync-dir="local_to_cloud">
                                <i data-lucide="upload-cloud"></i> Subir Local ➔ Nube (Cloud)
                            </button>
                        </div>
                    </div>

                    <!-- Divisor Central con Flechas -->
                    <div class="sync-middle-divider">
                        <div class="sync-ssl-circle">
                            <i data-lucide="arrow-left-right"></i>
                        </div>
                        <span class="sync-ssl-text">SSL 256-bit</span>
                    </div>

                    <!-- Base de Datos Nube TLS -->
                    <div class="card-db" id="card-cloud">
                        <div class="card-db-header">
                            <div style="display: flex; align-items: center; gap: 10px;">
                                <div class="db-card-icon-box db-icon-cloud">
                                    <i data-lucide="cloud"></i>
                                </div>
                                <div>
                                    <h3>Base de Datos Nube</h3>
                                    <span>Cloud MySQL / TiDB (TLS)</span>
                                </div>
                            </div>
                            <span class="badge-status badge-offline" id="badge-cloud">Conectando...</span>
                        </div>

                        <div class="sync-metric-grid">
                            <div class="metric-box">
                                <label>Total Tablas</label>
                                <div class="val" id="cloud-tablas">--</div>
                            </div>
                            <div class="metric-box">
                                <label>Total Registros</label>
                                <div class="val" id="cloud-filas">--</div>
                            </div>
                        </div>

                        <div class="db-timestamp">
                            <i data-lucide="clock" style="width: 14px; height: 14px;"></i>
                            <span>Última modificación: <strong id="cloud-fecha">--</strong></span>
                        </div>

                        <div style="margin-top: 16px; border-top: 1px solid var(--color-borde); padding-top: 14px;">
                            <button type="button" class="btn-sync-action btn-outline-sync" style="width: 100%; justify-content: center;" data-sync-dir="cloud_to_local">
                                <i data-lucide="download-cloud"></i> Descargar Nube ➔ Local (PC)
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Consola de Proceso en Vivo -->
                <div class="console-log" id="sync-console"></div>

                <!-- Historial de Respaldos y Restauración -->
                <div class="card-db card-db-history">
                    <div class="history-card-header">
                        <div>
                            <h3 class="history-card-title">
                                <i data-lucide="history" class="history-icon-badge"></i> Historial de Respaldos y Snapshots
                            </h3>
                            <span class="history-card-subtitle">Puntos de recuperación creados automáticamente antes de cada sincronización.</span>
                        </div>

                        <!-- Barra de Acciones Masivas -->
                        <div style="display: flex; gap: 8px; align-items: center;">
                            <button type="button" id="btn-delete-selected" class="btn-sync-action" style="display: none; background: #dc2626; color: #ffffff; border: none; padding: 8px 14px; font-size: 12px; font-weight: 700; border-radius: 8px; box-shadow: 0 2px 6px rgba(220,38,38,0.3);" data-backup-action="delete-selected">
                                <i data-lucide="trash-2" style="width: 14px; height: 14px;"></i> Eliminar Seleccionados (<span id="count-selected">0</span>)
                            </button>
                            <button type="button" id="btn-delete-all" class="btn-sync-action btn-action-delete" style="padding: 8px 14px; font-size: 12px; font-weight: 700; border-radius: 8px;" data-backup-action="delete-all" title="Eliminar todo el historial">
                                <i data-lucide="trash" style="width: 14px; height: 14px;"></i> Vaciar Todo
                            </button>
                        </div>
                    </div>

                    <div style="overflow-x: auto;">
                        <table class="history-table">
                            <thead>
                                <tr>
                                    <th style="width: 44px; text-align: center;">
                                        <input type="checkbox" id="chk-all-backups" class="chk-custom" title="Seleccionar todos los respaldos">
                                    </th>
                                    <th>Archivo .sql</th>
                                    <th>Tipo de Respaldo</th>
                                    <th>Fecha y Hora</th>
                                    <th>Tamaño</th>
                                    <th style="text-align: right; padding-right: 20px;">Acciones</th>
                                </tr>
                            </thead>
                            <tbody id="history-tbody">
                                <tr>
                                    <td colspan="6" class="history-empty-text">Cargando historial de respaldos...</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

            </div>
        </main>
    </div>

    <!-- Modal de Restauración -->
    <div class="sync-modal-overlay" id="restore-modal">
        <div class="sync-modal-box">
            <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 16px;">
                <div style="background: #fef3c7; padding: 10px; border-radius: 10px;">
                    <i data-lucide="alert-triangle" style="color: #d97706;"></i>
                </div>
                <div>
                    <h3 style="margin: 0; font-size: 16px;">Restaurar Copia de Seguridad</h3>
                    <span style="font-size: 12px;" id="modal-filename">archivo.sql</span>
                </div>
            </div>

            <p style="font-size: 13px; line-height: 1.5; margin-bottom: 20px;">
                ¿En qué base de datos deseas restaurar este respaldo? 
                <br><strong>Nota de Seguridad:</strong> Se creará automáticamente un snapshot del estado actual antes de sobreescribir.
            </p>

            <div style="display: flex; flex-direction: column; gap: 10px;">
                <button type="button" class="btn-sync-action btn-outline-sync" style="justify-content: center;" data-restore-target="local">
                    <i data-lucide="hard-drive"></i> Restaurar en Servidor Local
                </button>
                <button type="button" class="btn-sync-action btn-outline-sync" style="justify-content: center;" data-restore-target="cloud">
                    <i data-lucide="cloud"></i> Restaurar en Nube (Cloud)
                </button>
                <button type="button" class="btn-sync-action btn-modal-cancel" style="justify-content: center; margin-top: 6px;" data-backup-action="close-modal">
                    Cancelar
                </button>
            </div>
        </div>
    </div>

    <!-- Controlador JavaScript modular para Sincronización y Respaldos -->
    <script src="../js/respaldos.js?v=<?php echo defined('STOCKMASTER_APP_VERSION') ? STOCKMASTER_APP_VERSION : '3.0.0'; ?>"></script>
</body>
</html>
