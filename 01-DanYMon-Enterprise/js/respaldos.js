/**
 * js/respaldos.js - Controlador JavaScript del Centro de Sincronización y Respaldos para StockMaster POS
 * Maneja llamadas AJAX a ajax_sync.php, renderizado dinámico de historial, snapshots y restauraciones.
 */

// Variable global que almacena el nombre del archivo seleccionado para restaurar
let archivoSeleccionadoParaRestaurar = '';

// Helper para obtener el token CSRF activo
function obtenerTokenCSRF() {
    return window.STOCKMASTER_CSRF || document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
}

// Evento ejecutado al cargar completamente el árbol DOM
document.addEventListener('DOMContentLoaded', () => {
    // Inicializar íconos vectoriales Lucide si la librería está disponible
    if (typeof lucide !== 'undefined') {
        lucide.createIcons();
    }
    // Cargar estado inicial de las bases de datos (Local y Nube)
    cargarEstado();
});

// Función: Escribe mensajes informativos en la consola visual del sistema
function logConsole(msg) {
    const c = document.getElementById('sync-console');
    if (c) {
        c.style.display = 'block';
        c.innerHTML += `[${new Date().toLocaleTimeString()}] ${msg}<br>`;
        c.scrollTop = c.scrollHeight;
    }
}

// Función: Consulta el estado en tiempo real de MySQL Local y Nube vía AJAX
async function cargarEstado() {
    const icon = document.getElementById('btn-refresh-icon');
    if (icon) icon.classList.add('lucide-spin');

    try {
        const res = await fetch('ajax_sync.php?action=get_status');
        const data = await res.json();

        if (data.success) {
            // Actualizar tarjeta de Base de Datos Local
            const cardLocal = document.getElementById('card-local');
            const badgeLocal = document.getElementById('badge-local');
            if (data.local.online) {
                cardLocal.className = 'card-db online';
                badgeLocal.className = 'badge-status badge-online';
                badgeLocal.innerHTML = '<i data-lucide="check-circle" style="width:12px;height:12px;"></i> Online';
                document.getElementById('local-tablas').innerText = data.local.tablas;
                document.getElementById('local-filas').innerText = data.local.filas;
                document.getElementById('local-fecha').innerText = data.local.ultima_modificacion || 'Sin registros';
            } else {
                cardLocal.className = 'card-db offline';
                badgeLocal.className = 'badge-status badge-offline';
                badgeLocal.innerHTML = '<i data-lucide="x-circle" style="width:12px;height:12px;"></i> Desconectada';
                document.getElementById('local-tablas').innerText = '0';
                document.getElementById('local-filas').innerText = '0';
            }

            // Actualizar tarjeta de Base de Datos en la Nube
            const cardCloud = document.getElementById('card-cloud');
            const badgeCloud = document.getElementById('badge-cloud');
            if (data.cloud.online) {
                cardCloud.className = 'card-db online';
                badgeCloud.className = 'badge-status badge-online';
                badgeCloud.innerHTML = '<i data-lucide="check-circle" style="width:12px;height:12px;"></i> Online';
                document.getElementById('cloud-tablas').innerText = data.cloud.tablas;
                document.getElementById('cloud-filas').innerText = data.cloud.filas;
                document.getElementById('cloud-fecha').innerText = data.cloud.ultima_modificacion || 'Sin registros';
            } else {
                cardCloud.className = 'card-db offline';
                badgeCloud.className = 'badge-status badge-offline';
                badgeCloud.innerHTML = '<i data-lucide="x-circle" style="width:12px;height:12px;"></i> Desconectada';
                document.getElementById('cloud-tablas').innerText = '0';
                document.getElementById('cloud-filas').innerText = '0';
            }

            // Mostrar el texto de recomendación inteligente
            document.getElementById('recom-text').innerText = data.recomendacion;

            // Renderizar la tabla de historial de archivos de respaldo
            renderHistorial(data.historial);
        }
    } catch (err) {
        console.error("Error al cargar estado de sincronización:", err);
    } finally {
        if (icon) icon.classList.remove('lucide-spin');
        if (typeof lucide !== 'undefined') {
            lucide.createIcons();
        }
    }
}

// Función: Dibuja dinámicamente las filas de la tabla de historial de respaldos
function renderHistorial(historial) {
    const tbody = document.getElementById('history-tbody');
    const chkAll = document.getElementById('chk-all-backups');
    if (chkAll) chkAll.checked = false;
    actualizarSeleccionados();

    if (!historial || historial.length === 0) {
        tbody.innerHTML = `<tr><td colspan="6" style="text-align: center; color: var(--color-texto-suave); font-weight: 700; padding: 28px;">No hay copias de seguridad en el historial aún.</td></tr>`;
        const btnAll = document.getElementById('btn-delete-all');
        if (btnAll) btnAll.style.display = 'none';
        return;
    }

    const btnAll = document.getElementById('btn-delete-all');
    if (btnAll) btnAll.style.display = 'inline-flex';

    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, ch => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]));
    let html = '';
    historial.forEach(item => {
        let badge = '';
        if (item.tipo === 'seguridad_preventiva') {
            badge = `<span class="badge-type badge-snap">🛡️ Snapshot Preventivo</span>`;
        } else if (item.tipo === 'sincronizacion') {
            badge = `<span class="badge-type badge-sync">🔄 Sincronización</span>`;
        } else {
            badge = `<span class="badge-type badge-manual">📦 Manual</span>`;
        }
        const safeFile = esc(item.filename);
        const safeFecha = esc(item.fecha_fmt);
        const safeTam = esc(item.tamano);

        html += `
            <tr>
                <td style="text-align: center;">
                    <input type="checkbox" class="chk-custom chk-backup-item" value="${safeFile}">
                </td>
                <td>
                    <div class="file-name-cell">
                        <i data-lucide="file-text" class="file-icon-lucide"></i>
                        <span title="${safeFile}">${safeFile}</span>
                    </div>
                </td>
                <td>${badge}</td>
                <td class="date-cell">${safeFecha}</td>
                <td><span class="size-badge">${safeTam}</span></td>
                <td style="text-align: right; padding-right: 20px;">
                    <div style="display: inline-flex; gap: 6px;">
                        <button type="button" class="btn-sync-action btn-action-restore" data-restore-file="${safeFile}" title="Restaurar este respaldo">
                            <i data-lucide="rotate-ccw" style="width: 13px; height: 13px;"></i> Restaurar
                        </button>
                        <a href="ajax_sync.php?action=download&file=${encodeURIComponent(item.filename)}" class="btn-sync-action btn-action-download" title="Descargar archivo">
                            <i data-lucide="download" style="width: 13px; height: 13px;"></i>
                        </a>
                        <button type="button" class="btn-sync-action btn-action-delete" data-delete-file="${safeFile}" title="Eliminar respaldo">
                            <i data-lucide="trash-2" style="width: 13px; height: 13px;"></i>
                        </button>
                    </div>
                </td>
            </tr>
        `;
    });
    tbody.innerHTML = html;
    if (typeof lucide !== 'undefined') {
        lucide.createIcons();
    }
}

// Función: Selecciona o deselecciona todas las casillas de verificación
function toggleSelectAllBackups(master) {
    const checkboxes = document.querySelectorAll('.chk-backup-item');
    checkboxes.forEach(chk => chk.checked = master.checked);
    actualizarSeleccionados();
}

// Función: Actualiza el contador de archivos seleccionados y la visibilidad de botones
function actualizarSeleccionados() {
    const checkedItems = document.querySelectorAll('.chk-backup-item:checked');
    const totalItems   = document.querySelectorAll('.chk-backup-item');
    const btnDeleteSel = document.getElementById('btn-delete-selected');
    const countSpan    = document.getElementById('count-selected');
    const chkAll       = document.getElementById('chk-all-backups');

    const count = checkedItems.length;
    if (countSpan) countSpan.innerText = count;

    if (btnDeleteSel) {
        btnDeleteSel.style.display = count > 0 ? 'inline-flex' : 'none';
    }

    if (chkAll && totalItems.length > 0) {
        chkAll.checked = (count === totalItems.length);
        chkAll.indeterminate = (count > 0 && count < totalItems.length);
    }
}

// Función: Elimina los archivos seleccionados mediante petición AJAX
async function eliminarSeleccionados() {
    const checkedItems = document.querySelectorAll('.chk-backup-item:checked');
    const filenames = Array.from(checkedItems).map(chk => chk.value);

    if (filenames.length === 0) {
        alert("Por favor selecciona al menos un archivo para eliminar.");
        return;
    }

    const confirmMsg = `¿Estás seguro de que deseas eliminar permanentemente los ${filenames.length} archivos de respaldo seleccionados?\n\nEsta acción no se puede deshacer.`;
    if (!confirm(confirmMsg)) {
        return;
    }

    const formData = new FormData();
    formData.append('filenames', JSON.stringify(filenames));
    formData.append('csrf_token', obtenerTokenCSRF());

    try {
        const res = await fetch('ajax_sync.php?action=delete_multiple_backups', {
            method: 'POST',
            body: formData
        });
        const data = await res.json();
        if (data.success) {
            alert(data.mensaje);
            cargarEstado();
        } else {
            alert("Error: " + data.error);
        }
    } catch (err) {
        alert("Error de comunicación al eliminar los archivos seleccionados.");
    }
}

// Función: Vacía completamente todos los archivos del historial
async function vaciarTodoHistorial() {
    const totalItems = document.querySelectorAll('.chk-backup-item');
    if (totalItems.length === 0) {
        alert("El historial ya está vacío.");
        return;
    }

    const confirmMsg = `⚠️ PELIGRO: Vas a eliminar TODOS los (${totalItems.length}) archivos de respaldo del historial.\n\n¿Estás completamente seguro? Esta acción es irreversible.`;
    if (!confirm(confirmMsg)) {
        return;
    }

    try {
        const formData = new FormData();
        formData.append('csrf_token', obtenerTokenCSRF());

        const res = await fetch('ajax_sync.php?action=delete_all_backups', {
            method: 'POST',
            body: formData
        });
        const data = await res.json();
        if (data.success) {
            alert(data.mensaje);
            cargarEstado();
        } else {
            alert("Error: " + data.error);
        }
    } catch (err) {
        alert("Error al vaciar el historial.");
    }
}

// Función: Ejecuta la sincronización inteligente entre Local y Nube
async function ejecutarSincronizacion(direction) {
    let label = "Sincronización Automática Inteligente";
    if (direction === 'local_to_cloud') label = "Subir Local ➔ Nube (Cloud)";
    if (direction === 'cloud_to_local') label = "Descargar Nube (Cloud) ➔ Local (PC)";

    if (!confirm(`¿Estás seguro de ejecutar [${label}]?\n\nSe creará automáticamente un respaldo de seguridad (Snapshot Preventivo) antes de realizar cualquier cambio.`)) {
        return;
    }

    logConsole(`Iniciando sincronización: [${label}]...`);
    logConsole("1. Generando Snapshot preventivo de seguridad...");

    const btnAuto = document.getElementById('btn-auto-sync');
    if (btnAuto) {
        btnAuto.disabled = true;
        btnAuto.innerHTML = '<i data-lucide="loader-2" class="lucide-spin"></i> Sincronizando...';
        if (typeof lucide !== 'undefined') lucide.createIcons();
    }

    const formData = new FormData();
    formData.append('direction', direction);
    formData.append('csrf_token', obtenerTokenCSRF());

    try {
        const res = await fetch('ajax_sync.php?action=sync', {
            method: 'POST',
            body: formData
        });
        const data = await res.json();

        if (data.success) {
            if (data.snapshot_previo) {
                logConsole(`✓ Snapshot preventivo guardado: ${data.snapshot_previo}`);
            }
            logConsole(`✓ Archivo de migración: ${data.archivo_sync}`);
            logConsole(`✅ ¡Éxito! ${data.mensaje}`);
            alert(data.mensaje);
            // Autorefrescar la página al finalizar
            window.location.reload();
        } else {
            logConsole(`❌ Error: ${data.error}`);
            alert("Error: " + data.error);
            if (btnAuto) {
                btnAuto.disabled = false;
                btnAuto.innerHTML = '<i data-lucide="zap"></i> Sincronizar Automático';
                if (typeof lucide !== 'undefined') lucide.createIcons();
            }
        }
    } catch (err) {
        logConsole(`❌ Error de comunicación: ${err.message}`);
        alert("Error al ejecutar sincronización.");
        if (btnAuto) {
            btnAuto.disabled = false;
            btnAuto.innerHTML = '<i data-lucide="zap"></i> Sincronizar Automático';
            if (typeof lucide !== 'undefined') lucide.createIcons();
        }
    }
}

// Función: Crea un respaldo manual de la base de datos solicitada
async function crearRespaldoManual(target) {
    logConsole(`Generando respaldo manual de [${target}]...`);
    const formData = new FormData();
    formData.append('target', target);
    formData.append('csrf_token', obtenerTokenCSRF());

    try {
        const res = await fetch('ajax_sync.php?action=create_backup', {
            method: 'POST',
            body: formData
        });
        const data = await res.json();

        if (data.success) {
            logConsole(`✅ Respaldo generado: ${data.filename} (${data.tamano})`);
            alert(data.mensaje);
            cargarEstado();
        } else {
            alert("Error: " + data.error);
        }
    } catch (err) {
        alert("Error al generar respaldo.");
    }
}

// Función: Abre la ventana modal para seleccionar el destino de restauración
function abrirModalRestaurar(filename) {
    archivoSeleccionadoParaRestaurar = filename;
    document.getElementById('modal-filename').innerText = filename;
    document.getElementById('restore-modal').style.display = 'flex';
}

// Función: Cierra la ventana modal de restauración
function cerrarModalRestaurar() {
    archivoSeleccionadoParaRestaurar = '';
    document.getElementById('restore-modal').style.display = 'none';
}

// Función: Confirma y ejecuta la restauración del archivo en la base seleccionada (Bug B9 corregido)
async function confirmarRestauracion(target) {
    const archivo = archivoSeleccionadoParaRestaurar;
    if (!archivo) return;
    cerrarModalRestaurar();

    if (!confirm(`⚠️ ATENCIÓN: Vas a restaurar el respaldo [${archivo}] en la base de datos [${target}]. Se creará un snapshot preventivo. ¿Continuar?`)) {
        return;
    }

    logConsole(`Iniciando restauración de [${archivo}] en [${target}]...`);
    const formData = new FormData();
    formData.append('filename', archivo);
    formData.append('target', target);
    formData.append('csrf_token', obtenerTokenCSRF());

    try {
        const res = await fetch('ajax_sync.php?action=restore', {
            method: 'POST',
            body: formData
        });
        const data = await res.json();

        if (data.success) {
            logConsole(`✅ ${data.mensaje}`);
            alert(data.mensaje);
            window.location.reload();
        } else {
            logConsole(`❌ Error: ${data.error}`);
            alert("Error: " + data.error);
        }
    } catch (err) {
        alert("Error en el proceso de restauración.");
    }
}

// Delegación de eventos CSP-safe para respaldos/index.php
document.addEventListener('click', (e) => {
    const syncBtn = e.target.closest('[data-sync-dir]');
    if (syncBtn) {
        ejecutarSincronizacion(syncBtn.dataset.syncDir);
        return;
    }
    const restoreFileBtn = e.target.closest('[data-restore-file]');
    if (restoreFileBtn) {
        abrirModalRestaurar(restoreFileBtn.dataset.restoreFile);
        return;
    }
    const delFileBtn = e.target.closest('[data-delete-file]');
    if (delFileBtn) {
        eliminarRespaldo(delFileBtn.dataset.deleteFile);
        return;
    }
    const restoreTargetBtn = e.target.closest('[data-restore-target]');
    if (restoreTargetBtn) {
        confirmarRestauracion(restoreTargetBtn.dataset.restoreTarget);
        return;
    }
    const actBtn = e.target.closest('[data-backup-action]');
    if (actBtn) {
        const act = actBtn.dataset.backupAction;
        if (act === 'delete-selected') eliminarSeleccionados();
        else if (act === 'delete-all') vaciarTodoHistorial();
        else if (act === 'close-modal') cerrarModalRestaurar();
    }
});

document.addEventListener('change', (e) => {
    if (e.target && e.target.id === 'chk-all-backups') {
        toggleSelectAllBackups(e.target);
    } else if (e.target && e.target.classList && e.target.classList.contains('chk-backup-item')) {
        actualizarSeleccionados();
    }
});

// Función: Elimina un archivo individual de respaldo
async function eliminarRespaldo(filename) {
    if (!confirm(`¿Eliminar definitivamente el respaldo ${filename}?`)) return;

    const formData = new FormData();
    formData.append('filename', filename);
    formData.append('csrf_token', obtenerTokenCSRF());

    try {
        const res = await fetch('ajax_sync.php?action=delete_backup', {
            method: 'POST',
            body: formData
        });
        const data = await res.json();
        if (data.success) {
            cargarEstado();
        } else {
            alert("Error: " + data.error);
        }
    } catch (err) {
        alert("Error al eliminar el respaldo.");
    }
}
