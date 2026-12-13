<?php
// Inventario/kardex.php - Historial de Movimientos Kardex de Entradas, Salidas y Mermas.
// ACCESO EXCLUSIVO: Solo Administradores del Sistema.

// Paso 1: Iniciar sesión PHP de forma segura
require_once __DIR__ . '/../auth/seguridad.php';
iniciarSesionSegura();
aplicarCabecerasAntiCacheDinamico();

// Paso 2: Validación estricta de seguridad
$esAdmin = (isset($_SESSION['usuario']) && in_array(strtolower($_SESSION['usuario']['rol'] ?? ''), ['admin', 'root']));
if (!$esAdmin) {
    header('Location: ../index.php');
    exit;
}

// Paso 3: Conectar a la base de datos MySQL
$dbConectado = false;
$mensajeDb = "";
if (file_exists('../auth/conexion.php')) {
    include '../auth/conexion.php';
    if (isset($conexion) && !$conexion->connect_error) {
        $dbConectado = true;
        exigirAccesoAdmin($conexion, false, '../index.php', true);
        $mensajeDb = "Conectado a MySQL (" . $nombre_bd . ")";
    } else {
        $mensajeDb = "Error de conexión a BD";
    }
}

// Paso 4: Procesar Registro de Movimiento Kardex (POST)
$mensajeAccion = '';
$tipoMensajeAccion = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $dbConectado) {
    if (!validarTokenCSRF($_POST['csrf_token'] ?? null)) {
        $mensajeAccion = 'Acción bloqueada: Token de seguridad CSRF no válido o expirado.';
        $tipoMensajeAccion = 'error';
    } else {
        require_once __DIR__ . '/../logs/logger.php';
        $action = $_POST['action'];
        $adminId = intval($_SESSION['usuario']['id'] ?? 0);


    if ($action === 'registrar_movimiento') {
        $idProd = intval($_POST['id_producto'] ?? 0);
        $tipoMov = trim($_POST['tipo_movimiento'] ?? '');
        $cantidad = intval($_POST['cantidad'] ?? 0);
        $motivoRef = trim($_POST['motivo_ref'] ?? '');

        $tiposValidos = ['entrada', 'salida', 'merma'];

        if ($idProd <= 0 || !in_array($tipoMov, $tiposValidos) || $cantidad <= 0) {
            $mensajeAccion = 'Parámetros del movimiento no válidos. La cantidad debe ser un número entero mayor a 0.';
            $tipoMensajeAccion = 'error';
        } else {
            // Iniciar transacción de base de datos con bloqueo pesimista (Fase 5 Anti-Race Conditions)
            $conexion->begin_transaction();
            try {
                // 1. Consultar producto y bloquear la fila pesimista con FOR UPDATE
                $stmtProd = $conexion->prepare("SELECT id_producto, nombre, stock FROM productos WHERE id_producto = ? FOR UPDATE");
                $stmtProd->bind_param("i", $idProd);
                $stmtProd->execute();
                $resP = $stmtProd->get_result();

                if (!$resP || $resP->num_rows !== 1) {
                    $stmtProd->close();
                    throw new Exception('El producto seleccionado no existe en el catálogo.');
                }

                $prodData = $resP->fetch_assoc();
                $stmtProd->close();

                $stockActual = intval($prodData['stock']);
                $nombreProducto = $prodData['nombre'];

                // Si es salida o merma, validar suficiencia de existencias bloqueadas
                if (($tipoMov === 'salida' || $tipoMov === 'merma') && $stockActual < $cantidad) {
                    throw new Exception("Stock insuficiente para realizar {$tipoMov}. Stock disponible actual: {$stockActual} pzs, intentaste retirar: {$cantidad} pzs.");
                }

                // 2. Actualizar el stock en la tabla productos de forma estrictamente atómica
                if ($tipoMov === 'entrada') {
                    $stmtUpd = $conexion->prepare("UPDATE productos SET stock = stock + ? WHERE id_producto = ?");
                    $stmtUpd->bind_param("ii", $cantidad, $idProd);
                    $stmtUpd->execute();
                    $stmtUpd->close();
                } elseif ($tipoMov === 'salida') {
                    $stmtUpd = $conexion->prepare("UPDATE productos SET stock = stock - ?, unidades_vendidas = unidades_vendidas + ? WHERE id_producto = ? AND stock >= ?");
                    $stmtUpd->bind_param("iiii", $cantidad, $cantidad, $idProd, $cantidad);
                    $stmtUpd->execute();
                    if ($stmtUpd->affected_rows === 0) {
                        $stmtUpd->close();
                        throw new Exception("Stock insuficiente para salida. El inventario cambió concurrentemente.");
                    }
                    $stmtUpd->close();
                } else { // merma
                    $stmtUpd = $conexion->prepare("UPDATE productos SET stock = stock - ? WHERE id_producto = ? AND stock >= ?");
                    $stmtUpd->bind_param("iii", $cantidad, $idProd, $cantidad);
                    $stmtUpd->execute();
                    if ($stmtUpd->affected_rows === 0) {
                        $stmtUpd->close();
                        throw new Exception("Stock insuficiente para merma. El inventario cambió concurrentemente.");
                    }
                    $stmtUpd->close();
                }

                // Consultar el stock real resultante tras la transacción atómica
                $stmtReal = $conexion->prepare("SELECT stock FROM productos WHERE id_producto = ?");
                $stmtReal->bind_param("i", $idProd);
                $stmtReal->execute();
                $resReal = $stmtReal->get_result();
                $nuevoStock = ($resReal && $rowReal = $resReal->fetch_assoc()) ? intval($rowReal['stock']) : 0;
                $stmtReal->close();

                // 3. Insertar movimiento en kardex_movimientos
                $stmtKardex = $conexion->prepare("INSERT INTO kardex_movimientos (id_producto, tipo_movimiento, cantidad, motivo_ref, id_usuario, fecha) VALUES (?, ?, ?, ?, ?, NOW())");
                $stmtKardex->bind_param("isisi", $idProd, $tipoMov, $cantidad, $motivoRef, $adminId);
                $stmtKardex->execute();
                $idMovInsert = $conexion->insert_id;
                $stmtKardex->close();

                // Confirmar cambios atómicos
                $conexion->commit();

                // 4. Invalidar caché del dashboard para reflejo inmediato en segundo plano
                if (file_exists('../procesos/cache_dashboard.json')) {
                    @unlink('../procesos/cache_dashboard.json');
                }

                StockMasterLogger::user('Kardex', 'Movimiento registrado', [
                    'id_movimiento' => $idMovInsert,
                    'id_producto' => $idProd,
                    'producto' => $nombreProducto,
                    'tipo' => $tipoMov,
                    'cantidad' => $cantidad,
                    'stock_previo' => $stockActual,
                    'stock_nuevo' => $nuevoStock,
                    'motivo' => $motivoRef,
                    'admin_id' => $adminId
                ]);

                $etiquetaTipo = ($tipoMov === 'entrada') ? 'Entrada (+'.$cantidad.' pzs)' : ucfirst($tipoMov).' (-'.$cantidad.' pzs)';
                $mensajeAccion = "Movimiento <strong>{$etiquetaTipo}</strong> registrado correctamente para <strong>" . htmlspecialchars($nombreProducto) . "</strong>. Nuevo stock disponible: <strong>{$nuevoStock} pzs</strong>.";
                $tipoMensajeAccion = 'exito';

            } catch (Throwable $e) {
                $conexion->rollback();
                error_log('[Plantilla kardex] Error transaccional en movimiento: ' . $e->getMessage());
                $mensajeAccion = 'Error al registrar el movimiento: ' . htmlspecialchars($e->getMessage());
                $tipoMensajeAccion = 'error';
            }
        }
    }
}
}
?>

<!DOCTYPE html>
<html lang="es-mx">
<head>
    <!-- Metadatos de codificación y responsividad -->
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Movimientos Kardex - StockMaster POS</title>
    <!-- Hojas de estilos del sistema -->
    <?php $archivosCss = ['styles', 'app-enterprise']; include __DIR__ . '/../componentes/cargador_css.php'; ?>
    <!-- Librería externa de íconos Lucide -->
    <script src="../js/vendor/lucide.min.js?v=0.469.0" integrity="sha384-hJnF5AwidE18GSWTAGHv3ByzzvfNZ1Tcx5y1UUV3WkauuMCEzBJBMSwSt/PUPXnM"></script>
    <!-- Script de cabecera -->
    <script src="../js/app-header.js?v=<?php echo defined('STOCKMASTER_APP_VERSION') ? STOCKMASTER_APP_VERSION : '3.0.0'; ?>"></script>
</head>
<body>
    <!-- Inclusión de la cabecera modular -->
    <?php include __DIR__ . '/../componentes/cabecera.php'; ?>
    
    <!-- Contenedor estructural del layout -->
    <div class="layout-inferior">
        <!-- Barra lateral fija de navegación modular -->
        <?php include __DIR__ . '/../componentes/sidebar.php'; ?>

        <!-- Área de trabajo del Kardex -->
        <main class="area-trabajo">
            <div class="cintillo"><p>Historial Kardex de Auditoría: Entradas, Salidas y Mermas de Papelería en Almacén.</p></div>
            <div class="contenido">
                
                <!-- Encabezado con título y botón de registro -->
                <div class="dashboard-header" style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 20px;">
                    <div>
                        <h2>Movimientos Kardex 📊</h2>
                        <p>Registro cronológico de abastecimientos, ventas online/mostrador y mermas con auditoría.</p>
                    </div>
                    <div style="display: flex; gap: 10px; align-items: center;">
                        <button type="button" class="btn-primario" data-kardex-action="abrir" style="display: inline-flex; align-items: center; gap: 8px; padding: 9px 18px; font-size: 13px; font-weight: 700; cursor: pointer;">
                            <i data-lucide="plus-circle" style="width: 16px; height: 16px;"></i> Registrar Movimiento
                        </button>
                    </div>
                </div>

                <!-- Mensaje de resultado de acción -->
                <?php if (!empty($mensajeAccion)): ?>
                <div style="display: flex; align-items: center; gap: 10px; padding: 12px 16px; border-radius: 8px; margin-bottom: 18px; font-size: 13.5px;
                     background-color: <?php echo $tipoMensajeAccion === 'exito' ? 'rgba(16,185,129,0.12)' : 'rgba(239,68,68,0.12)'; ?>;
                     border: 1px solid <?php echo $tipoMensajeAccion === 'exito' ? 'rgba(16,185,129,0.35)' : 'rgba(239,68,68,0.35)'; ?>;
                     color: <?php echo $tipoMensajeAccion === 'exito' ? '#065f46' : '#991b1b'; ?>;">
                    <i data-lucide="<?php echo $tipoMensajeAccion === 'exito' ? 'check-circle-2' : 'alert-circle'; ?>" style="width: 18px; height: 18px; flex-shrink: 0;"></i>
                    <span><?php echo $mensajeAccion; ?></span>
                </div>
                <?php endif; ?>

                <!-- Tabla de historial de movimientos -->
                <div class="tabla-contenedor">
                    <table class="tabla-enterprise">
                        <thead>
                            <tr>
                                <th>Fecha / Hora</th>
                                <th>Producto</th>
                                <th>Tipo Movimiento</th>
                                <th>Cantidad</th>
                                <th>Motivo / Ref</th>
                                <th>Usuario Auditor</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $kardexFilas = [];
                            if ($dbConectado) {
                                $sqlK = "SELECT k.*, p.nombre as producto_nombre, u.nombre as usuario_nombre, u.apellido as usuario_apellido 
                                         FROM kardex_movimientos k 
                                         LEFT JOIN productos p ON k.id_producto = p.id_producto 
                                         LEFT JOIN usuarios u ON k.id_usuario = u.id_usuario 
                                         ORDER BY k.id_movimiento DESC";
                                $resK = @$conexion->query($sqlK);
                                if ($resK && $resK->num_rows > 0) {
                                    while ($km = $resK->fetch_assoc()) {
                                        $kardexFilas[] = $km;
                                    }
                                }
                            }

                            if (!empty($kardexFilas)):
                                foreach ($kardexFilas as $kItem):
                                    $tp = strtolower($kItem['tipo_movimiento']);
                                    $badgeMov = '<span class="badge-mov entrada"><span class="flecha-mov flecha-entrada">⬅</span> <span class="texto-mov">Entrada (Surtido)</span></span>';
                                    $signo = '+';
                                    if ($tp === 'salida') {
                                        $badgeMov = '<span class="badge-mov salida"><span class="flecha-mov flecha-salida">➜</span> <span class="texto-mov">Salida (Venta/Ajuste)</span></span>';
                                        $signo = '-';
                                    } else if ($tp === 'merma') {
                                        $badgeMov = '<span class="badge-mov merma"><span class="flecha-mov flecha-merma">⚠️</span> <span class="texto-mov">Merma (Daño)</span></span>';
                                        $signo = '-';
                                    }
                                    $auditor = trim(($kItem['usuario_nombre'] ?? '') . ' ' . ($kItem['usuario_apellido'] ?? ''));
                                    if (empty($auditor)) $auditor = 'Sistema / Admin';
                            ?>
                                <tr>
                                    <td style="font-size: 12px; color: var(--color-texto-suave); white-space: nowrap;">
                                        <?php echo date('d/m/Y H:i', strtotime($kItem['fecha'])); ?>
                                    </td>
                                    <td style="font-weight: 600; color: var(--color-texto);">
                                        <?php echo htmlspecialchars($kItem['producto_nombre'] ?? 'Producto #'.$kItem['id_producto']); ?>
                                    </td>
                                    <td><?php echo $badgeMov; ?></td>
                                    <td style="font-weight: 700; white-space: nowrap;"><?php echo $signo . intval($kItem['cantidad']); ?> pzs</td>
                                    <td><?php echo htmlspecialchars($kItem['motivo_ref'] ?? 'N/D'); ?></td>
                                    <td style="font-size: 12px; color: var(--color-texto-suave);">
                                        👤 <?php echo htmlspecialchars($auditor); ?>
                                    </td>
                                </tr>
                            <?php endforeach; else: ?>
                                <tr>
                                    <td colspan="6" style="text-align: center; color: var(--color-texto-suave); padding: 32px;">
                                        <i data-lucide="bar-chart-2" style="width: 36px; height: 36px; margin-bottom: 8px; opacity: 0.4;"></i>
                                        <div><em>No hay movimientos registrados en la tabla `kardex_movimientos`.</em></div>
                                        <div style="margin-top: 8px;">
                                            <button type="button" class="btn-primario" data-kardex-action="abrir" style="padding: 6px 14px; font-size: 12px;">Registrar Primer Movimiento</button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>

    <!-- Modal Formulario: Registrar Movimiento Kardex -->
    <div id="modal-movimiento" style="display:none; position:fixed; inset:0; z-index:9999; background:rgba(0,0,0,0.6); align-items:center; justify-content:center;">
        <div style="background: var(--fondo-tarjeta); border: 1px solid var(--color-borde); border-radius: 14px; padding: 28px 30px; max-width: 520px; width: 92%; box-shadow: 0 24px 60px rgba(0,0,0,0.45); max-height: 90vh; overflow-y: auto;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px; border-bottom: 1px solid var(--color-borde); padding-bottom: 12px;">
                <h3 style="color: var(--color-texto); font-size: 18px; margin: 0; display: flex; align-items: center; gap: 8px;">
                    <i data-lucide="arrow-left-right" style="width: 20px; height: 20px; color: var(--accent);"></i>
                    <span>Registrar Movimiento de Kardex</span>
                </h3>
                <button type="button" data-kardex-action="cerrar" style="background: none; border: none; font-size: 22px; cursor: pointer; color: var(--color-texto-suave); line-height: 1;">&times;</button>
            </div>

            <form method="post" action="kardex.php" id="form-movimiento">
                <input type="hidden" name="action" value="registrar_movimiento">
                <?php echo campoTokenCSRF(); ?>


                <div style="display: flex; flex-direction: column; gap: 14px;">
                    <div>
                        <label style="display: block; font-size: 12.5px; font-weight: 700; color: var(--color-texto); margin-bottom: 5px;">Producto de Inventario *</label>
                        <select name="id_producto" id="mov-producto" required
                            style="width: 100%; box-sizing: border-box; padding: 10px 12px; border-radius: 8px; border: 1px solid var(--color-borde); background: var(--fondo-principal); color: var(--color-texto); font-size: 13.5px;">
                            <option value="">-- Seleccione un artículo del catálogo --</option>
                            <?php
                            if ($dbConectado) {
                                $resCatProd = $conexion->query("SELECT id_producto, nombre, stock, departamento FROM productos ORDER BY nombre ASC");
                                if ($resCatProd && $resCatProd->num_rows > 0) {
                                    while ($pRow = $resCatProd->fetch_assoc()) {
                                        echo '<option value="' . intval($pRow['id_producto']) . '" data-stock="' . intval($pRow['stock']) . '">' 
                                            . htmlspecialchars($pRow['nombre']) . ' (Stock: ' . intval($pRow['stock']) . ' pzs | ' . ucfirst($pRow['departamento']) . ')' 
                                            . '</option>';
                                    }
                                }
                            }
                            ?>
                        </select>
                        <div id="stock-preview-badge" style="display: none; margin-top: 6px; font-size: 12px; font-weight: 700; color: var(--accent);">
                            📦 Existencias en almacén: <span id="stock-preview-val">0</span> pzs
                        </div>
                    </div>

                    <div>
                        <label style="display: block; font-size: 12.5px; font-weight: 700; color: var(--color-texto); margin-bottom: 5px;">Tipo de Operación *</label>
                        <select name="tipo_movimiento" id="mov-tipo" required
                            style="width: 100%; box-sizing: border-box; padding: 10px 12px; border-radius: 8px; border: 1px solid var(--color-borde); background: var(--fondo-principal); color: var(--color-texto); font-size: 13.5px;">
                            <option value="entrada">🟢 Entrada / Surtido (Incrementa existencias)</option>
                            <option value="salida">🔵 Salida / Ajuste de Venta (Decrementa existencias)</option>
                            <option value="merma">🔴 Merma / Producto Dañado o Caducado (Decrementa existencias)</option>
                        </select>
                    </div>

                    <div>
                        <label style="display: block; font-size: 12.5px; font-weight: 700; color: var(--color-texto); margin-bottom: 5px;">Cantidad de Piezas *</label>
                        <input type="number" name="cantidad" id="mov-cantidad" min="1" required placeholder="Ej. 10"
                            style="width: 100%; box-sizing: border-box; padding: 10px 12px; border-radius: 8px; border: 1px solid var(--color-borde); background: var(--fondo-principal); color: var(--color-texto); font-size: 13.5px;">
                    </div>

                    <div>
                        <label style="display: block; font-size: 12.5px; font-weight: 700; color: var(--color-texto); margin-bottom: 5px;">Motivo o Referencia Comercial</label>
                        <input type="text" name="motivo_ref" id="mov-motivo" placeholder="Ej. Factura F-9032, Devolución cliente, Merma en bodega"
                            style="width: 100%; box-sizing: border-box; padding: 10px 12px; border-radius: 8px; border: 1px solid var(--color-borde); background: var(--fondo-principal); color: var(--color-texto); font-size: 13.5px;">
                    </div>

                    <div style="display: flex; gap: 10px; justify-content: flex-end; margin-top: 10px;">
                        <button type="button" data-kardex-action="cerrar"
                            style="padding: 9px 20px; border-radius: 7px; border: 1px solid var(--color-borde); background: var(--fondo-principal); color: var(--color-texto); font-size: 13px; font-weight: 600; cursor: pointer;">
                            Cancelar
                        </button>
                        <button type="submit" class="btn-primario"
                            style="padding: 9px 22px; border-radius: 7px; font-size: 13px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 6px;">
                            <i data-lucide="check" style="width: 15px; height: 15px;"></i> Procesar Movimiento
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Pie de página -->
    <footer class="pie-pagina" style="display: flex; justify-content: space-between; padding: 16px 30px;">
        <p>&copy; 2026 StockMaster POS.</p>
    </footer>

    <script <?php echo function_exists('atributoNonceCSP') ? atributoNonceCSP() : ''; ?>>
        // Inicializar íconos Lucide
        if (typeof lucide !== 'undefined') lucide.createIcons();

        function abrirModalMovimiento() {
            document.getElementById('mov-producto').value = '';
            document.getElementById('mov-tipo').value = 'entrada';
            document.getElementById('mov-cantidad').value = '';
            document.getElementById('mov-motivo').value = '';
            document.getElementById('stock-preview-badge').style.display = 'none';
            document.getElementById('modal-movimiento').style.display = 'flex';
            if (typeof lucide !== 'undefined') lucide.createIcons();
        }

        function cerrarModalMovimiento() {
            document.getElementById('modal-movimiento').style.display = 'none';
        }

        document.addEventListener('click', (e) => {
            const btn = e.target.closest('[data-kardex-action]');
            if (!btn) return;
            if (btn.dataset.kardexAction === 'abrir') abrirModalMovimiento();
            else if (btn.dataset.kardexAction === 'cerrar') cerrarModalMovimiento();
        });
        document.getElementById('mov-producto')?.addEventListener('change', actualizarInfoStock);

        function actualizarInfoStock() {
            const select = document.getElementById('mov-producto');
            const selectedOpt = select.options[select.selectedIndex];
            const stockVal = selectedOpt ? selectedOpt.getAttribute('data-stock') : null;
            const badge = document.getElementById('stock-preview-badge');
            const valSpan = document.getElementById('stock-preview-val');

            if (stockVal !== null && stockVal !== '') {
                valSpan.textContent = stockVal;
                badge.style.display = 'block';
            } else {
                badge.style.display = 'none';
            }
        }

        // Cierre al pulsar tecla Escape
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') cerrarModalMovimiento();
        });

        // Cierre al pulsar fuera de la caja modal
        document.getElementById('modal-movimiento').addEventListener('click', function(e) {
            if (e.target === this) cerrarModalMovimiento();
        });
    </script>
</body>
</html>
