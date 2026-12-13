<?php
// Inventario/up_inveto.php - Consulta y Edición de Existencias de Papelería en BD.
// ACCESO EXCLUSIVO: Solo Administradores del Sistema.

// Paso 1: Iniciar sesión segura
require_once __DIR__ . '/../auth/seguridad.php';
iniciarSesionSegura();
aplicarCabecerasAntiCacheDinamico();

// Paso 2: Validación de privilegios de administrador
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

// Paso 4: Procesar acción POST (Editar producto con auditoría automática en Kardex)
$alertaMensaje = '';
$alertaTipo    = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $dbConectado) {
    if (!validarTokenCSRF($_POST['csrf_token'] ?? null)) {
        $alertaMensaje = '❌ Acción bloqueada: Token de seguridad CSRF no válido o expirado.';
        $alertaTipo    = 'error';
    } else {
        $accion    = $_POST['accion']      ?? '';
        $idProd    = intval($_POST['id_producto'] ?? 0);


    if ($accion === 'editar_producto' && $idProd > 0) {
        $nuevoPrecio = floatval($_POST['precio']  ?? 0);
        $nuevoStock  = intval($_POST['stock']     ?? 0);
        $nuevoEstado = in_array($_POST['estado'] ?? '', ['activo','inactivo']) ? $_POST['estado'] : 'activo';

        // Validación estricta de rangos numéricos (Anti-Negative Injection / Fase 5)
        if ($nuevoPrecio < 0 || $nuevoStock < 0) {
            $alertaMensaje = '❌ Error de validación: El precio y las existencias no pueden ser valores negativos.';
            $alertaTipo    = 'error';
        } else {
            // Transacción atómica con bloqueo pesimista (SELECT ... FOR UPDATE / Anti-Race Condition)
            $conexion->begin_transaction();
            try {
                // 1. Obtener y bloquear la fila del producto de forma pesimista
                $stmtPrev = $conexion->prepare("SELECT stock, nombre FROM productos WHERE id_producto = ? FOR UPDATE");
                $stmtPrev->bind_param("i", $idProd);
                $stmtPrev->execute();
                $resPrev = $stmtPrev->get_result();
                if (!$resPrev || $resPrev->num_rows !== 1) {
                    $stmtPrev->close();
                    throw new Exception("El producto seleccionado no existe en el catálogo.");
                }
                $rowP = $resPrev->fetch_assoc();
                $oldStock = intval($rowP['stock']);
                $nombreProd = $rowP['nombre'];
                $stmtPrev->close();

                // 2. Actualizar el registro del producto
                $stmt = $conexion->prepare("UPDATE productos SET precio = ?, stock = ?, estado = ? WHERE id_producto = ?");
                $stmt->bind_param("disi", $nuevoPrecio, $nuevoStock, $nuevoEstado, $idProd);
                if (!$stmt->execute()) {
                    $stmt->close();
                    throw new Exception("Error al actualizar los datos del producto.");
                }
                $stmt->close();

                // 3. Registrar auditoría automática en kardex_movimientos si el stock cambió
                if ($nuevoStock !== $oldStock) {
                    $diff = $nuevoStock - $oldStock;
                    $tipoMov = ($diff > 0) ? 'entrada' : 'salida';
                    $cantMov = abs($diff);
                    $motivo = ($diff > 0) ? 'Ajuste manual de stock (+'.$cantMov.' pzs)' : 'Ajuste de existencias / salida (-'.$cantMov.' pzs)';
                    $adminId = intval($_SESSION['usuario']['id'] ?? 1);

                    $stmtK = $conexion->prepare("INSERT INTO kardex_movimientos (id_producto, tipo_movimiento, cantidad, motivo_ref, id_usuario, fecha) VALUES (?, ?, ?, ?, ?, NOW())");
                    if ($stmtK) {
                        $stmtK->bind_param("isisi", $idProd, $tipoMov, $cantMov, $motivo, $adminId);
                        $stmtK->execute();
                        $stmtK->close();
                    }

                    if ($diff < 0) {
                        // Incrementar unidades vendidas para mantener congruencia en salidas
                        $stmtV = $conexion->prepare("UPDATE productos SET unidades_vendidas = unidades_vendidas + ? WHERE id_producto = ?");
                        if ($stmtV) {
                            $stmtV->bind_param("ii", $cantMov, $idProd);
                            $stmtV->execute();
                            $stmtV->close();
                        }
                    }
                }

                $conexion->commit();
                $alertaMensaje = '✅ Producto actualizado correctamente.';
                $alertaTipo    = 'success';

                // 4. Invalidar caché del dashboard para actualización inmediata en segundo plano
                if (file_exists('../procesos/cache_dashboard.json')) {
                    @unlink('../procesos/cache_dashboard.json');
                }
            } catch (Throwable $eStock) {
                $conexion->rollback();
                error_log('[Plantilla up_inveto] Error en actualización transaccional: ' . $eStock->getMessage());
                $alertaMensaje = '❌ Error al procesar la actualización: ' . htmlspecialchars($eStock->getMessage());
                $alertaTipo    = 'error';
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
    <title>Consulta y Edición de Inventario - StockMaster POS</title>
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

        <!-- Área de trabajo de consulta y edición -->
        <main class="area-trabajo">
            <div class="cintillo"><p>Consulta e Inspección en Tiempo Real de Existencias en el inventario.</p></div>
            <div class="contenido">
                
                <?php if ($alertaMensaje): ?>
                <div style="padding: 12px 18px; border-radius: 8px; margin-bottom: 18px; font-size: 14px; font-weight: 600;
                    background: <?php echo $alertaTipo === 'success' ? 'rgba(16,185,129,0.15)' : 'rgba(239,68,68,0.15)'; ?>;
                    color: <?php echo $alertaTipo === 'success' ? '#10b981' : '#ef4444'; ?>;
                    border: 1px solid currentColor;">
                    <?php echo htmlspecialchars($alertaMensaje); ?>
                </div>
                <?php endif; ?>

                <!-- Encabezado con botón de exportación a Excel -->
                <div class="dashboard-header" style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 16px;">
                    <div>
                        <h2>Consulta y Edición de Inventario ✏️</h2>
                        <p>Filtre por nombre, actualice precios unitarios y modifique existencias de papelería en almacén.</p>
                    </div>
                    <div style="display: flex; gap: 10px; align-items: center;">
                        <!-- Enlace para exportar a Excel -->
                        <a href="../procesos/exportar_excel.php" class="btn-primario" style="display: inline-flex; align-items: center; gap: 8px; text-decoration: none; padding: 8px 16px; font-size: 13px; font-weight: 700; background-color: #10b981; border-color: #10b981; color: #ffffff !important;">
                            <i data-lucide="file-spreadsheet" style="width: 16px; height: 16px;"></i> Exportar a Excel (.xls)
                        </a>
                    </div>
                </div>

                <!-- Buscador en tiempo real -->
                <div style="margin-bottom: 14px;">
                    <input type="search" id="buscador-inventario" placeholder="🔍 Buscar producto por nombre o categoría..." autocomplete="off"
                        style="width: 100%; padding: 9px 16px; border-radius: 8px; border: 1px solid var(--color-borde); background: var(--fondo-tarjeta); color: var(--color-texto); font-size: 14px; outline: none; box-sizing: border-box;">
                </div>

                <!-- Tabla de productos y existencias -->
                <div class="tabla-contenedor">
                    <table class="tabla-enterprise" id="tabla-inventario">
                        <thead>
                            <tr>
                                <th>SKU</th>
                                <th>Producto</th>
                                <th>Categoría</th>
                                <th>Stock</th>
                                <th>Precio</th>
                                <th>Salud</th>
                                <th style="text-align: center;">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $productosFila = [];
                            if ($dbConectado) {
                                // Consultar productos ordenados por ID
                                $sqlUp = "SELECT * FROM productos ORDER BY id_producto ASC";
                                $resUp = @$conexion->query($sqlUp);
                                if ($resUp && $resUp->num_rows > 0) {
                                    while ($f = $resUp->fetch_assoc()) {
                                        $productosFila[] = $f;
                                    }
                                }
                            }

                            if (!empty($productosFila)):
                                foreach ($productosFila as $prod):
                                    $st = intval($prod['stock']);
                                    $saludSpan = '<span style="color: #10b981; font-weight: 700;">● Saludable</span>';
                                    if ($st <= 20) {
                                        $saludSpan = '<span style="color: #ef4444; font-weight: 700;">● Alerta Crítica</span>';
                                    } else if ($st <= 49) {
                                        $saludSpan = '<span style="color: #f59e0b; font-weight: 700;">● Atención</span>';
                                    }
                            ?>
                                <tr>
                                    <td style="font-weight: 700;">#P-<?php echo $prod['id_producto']; ?></td>
                                    <td style="font-weight: 600;"><?php echo htmlspecialchars($prod['nombre']); ?></td>
                                    <td><?php echo htmlspecialchars($prod['categoria']); ?></td>
                                    <td style="font-weight: 700;"><?php echo $st; ?> pzs</td>
                                    <td style="color: var(--accent); font-weight: 700;">$<?php echo number_format(floatval($prod['precio']), 2); ?> MXN</td>
                                    <td><?php echo $saludSpan; ?></td>
                                    <td style="text-align: center;">
                                        <button type="button" class="btn-tabla-accion btn-editar-producto"
                                            data-id="<?php echo $prod['id_producto']; ?>"
                                            data-nombre="<?php echo htmlspecialchars($prod['nombre']); ?>"
                                            data-precio="<?php echo floatval($prod['precio']); ?>"
                                            data-stock="<?php echo $st; ?>"
                                            data-estado="<?php echo htmlspecialchars($prod['estado'] ?? 'activo'); ?>">
                                            ✏️ Editar
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; else: ?>
                                <tr>
                                    <td colspan="7" style="text-align: center; color: var(--color-texto-suave); padding: 24px;">
                                        <em>No hay productos registrados en la base de datos.</em>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>

    <!-- ===== MODAL: Editar Producto ===== -->
    <div id="modal-editar-prod" style="display:none; position:fixed; inset:0; z-index:9999; background:rgba(0,0,0,0.6); align-items:center; justify-content:center;">
        <div style="background:var(--fondo-tarjeta); border-radius:12px; padding:32px; width:min(520px,92vw); border:1px solid var(--color-borde); box-shadow:0 20px 60px rgba(0,0,0,0.5);">
            <h3 style="margin:0 0 4px 0; color:var(--color-texto); font-size:18px;">✏️ Editar Producto</h3>
            <p id="modal-prod-nombre" style="margin:0 0 22px 0; color:var(--color-texto-suave); font-size:14px;"></p>

            <form method="POST" action="">
                <?php echo campoTokenCSRF(); ?>
                <input type="hidden" name="accion" value="editar_producto">
                <input type="hidden" name="id_producto" id="modal-prod-id" value="">

                <div style="display:grid; grid-template-columns:1fr 1fr; gap:16px; margin-bottom:16px;">
                    <div>
                        <label style="display:block; font-size:13px; font-weight:600; color:var(--color-texto); margin-bottom:6px;">Precio (MXN):</label>
                        <input type="number" name="precio" id="modal-prod-precio" step="0.01" min="0" required
                            style="width:100%; padding:10px 12px; border-radius:8px; border:1px solid var(--color-borde); background:var(--fondo); color:var(--color-texto); font-size:14px; box-sizing:border-box;">
                    </div>
                    <div>
                        <label style="display:block; font-size:13px; font-weight:600; color:var(--color-texto); margin-bottom:6px;">Stock (pzs):</label>
                        <input type="number" name="stock" id="modal-prod-stock" min="0" required
                            style="width:100%; padding:10px 12px; border-radius:8px; border:1px solid var(--color-borde); background:var(--fondo); color:var(--color-texto); font-size:14px; box-sizing:border-box;">
                    </div>
                </div>

                <div style="margin-bottom:22px;">
                    <label style="display:block; font-size:13px; font-weight:600; color:var(--color-texto); margin-bottom:6px;">Estado:</label>
                    <select name="estado" id="modal-prod-estado"
                        style="width:100%; padding:10px 14px; border-radius:8px; border:1px solid var(--color-borde); background:var(--fondo); color:var(--color-texto); font-size:14px;">
                        <option value="activo">Activo — Visible en catálogo</option>
                        <option value="inactivo">Inactivo — Oculto en catálogo</option>
                    </select>
                </div>

                <div style="display:flex; gap:12px; justify-content:flex-end;">
                    <button type="button" id="btn-cerrar-prod"
                        style="padding:9px 20px; border-radius:8px; border:1px solid var(--color-borde); background:transparent; color:var(--color-texto); font-size:14px; cursor:pointer;">
                        Cancelar
                    </button>
                    <button type="submit"
                        style="padding:9px 20px; border-radius:8px; border:none; background:var(--accent); color:#0f172a; font-size:14px; font-weight:700; cursor:pointer;">
                        Guardar Cambios
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Pie de página -->
    <footer class="pie-pagina" style="display: flex; justify-content: space-between; padding: 16px 30px;">
        <p>&copy; 2026 StockMaster POS.</p>
    </footer>

    <script <?php echo function_exists('atributoNonceCSP') ? atributoNonceCSP() : ''; ?>>
    // Abrir modal editar producto
    document.querySelectorAll('.btn-editar-producto').forEach(btn => {
        btn.addEventListener('click', function() {
            document.getElementById('modal-prod-id').value      = this.dataset.id;
            document.getElementById('modal-prod-nombre').textContent = 'Producto: ' + this.dataset.nombre + ' (#P-' + this.dataset.id + ')';
            document.getElementById('modal-prod-precio').value  = this.dataset.precio;
            document.getElementById('modal-prod-stock').value   = this.dataset.stock;
            document.getElementById('modal-prod-estado').value  = this.dataset.estado;
            document.getElementById('modal-editar-prod').style.display = 'flex';
        });
    });

    // Cerrar modal
    document.getElementById('btn-cerrar-prod').addEventListener('click', () => {
        document.getElementById('modal-editar-prod').style.display = 'none';
    });
    document.getElementById('modal-editar-prod').addEventListener('click', function(e) {
        if (e.target === this) this.style.display = 'none';
    });

    // Buscador en tiempo real para la tabla
    const buscadorInv = document.getElementById('buscador-inventario');
    if (buscadorInv) {
        buscadorInv.addEventListener('input', function() {
            const termino = this.value.toLowerCase().trim();
            const filas = document.querySelectorAll('#tabla-inventario tbody tr');
            filas.forEach(fila => {
                const texto = fila.textContent.toLowerCase();
                fila.style.display = termino === '' || texto.includes(termino) ? '' : 'none';
            });
        });
    }

    // Inicializar iconos Lucide
    if (typeof lucide !== 'undefined') lucide.createIcons();
    </script>
</body>
</html>
