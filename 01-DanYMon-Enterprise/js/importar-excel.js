/**
 * js/importar-excel.js - Controlador JavaScript para la Importación Masiva desde Excel en StockMaster POS
 * Controla la visualización del archivo seleccionado y las animaciones de progreso departamentales.
 */

// Evento ejecutado al cargar completamente el árbol DOM
document.addEventListener('DOMContentLoaded', function() {
    // Inicializar íconos vectoriales Lucide
    if (typeof lucide !== 'undefined') {
        lucide.createIcons();
    }

    // Inicializar controlador del formulario de importación
    initFormularioImportacion();

    const zone = document.getElementById('upload-zone-excel');
    const inp  = document.getElementById('inp-excel');
    if (zone && inp) {
        zone.addEventListener('click', (e) => {
            if (e.target !== inp) inp.click();
        });
        inp.addEventListener('change', () => mostrarNombreArchivo(inp));
    }
});

// Función: Muestra el nombre del archivo Excel seleccionado en la interfaz
function mostrarNombreArchivo(input) {
    const lbl = document.getElementById('file-name-label');
    if (input.files && input.files[0]) {
        lbl.textContent = 'Archivo seleccionado: ' + input.files[0].name;
        lbl.style.display = 'block';
    }
}

// Función: Configura el evento de envío del formulario y la simulación fluida de progreso
function initFormularioImportacion() {
    const formImport = document.querySelector('form[action="importar_excel.php"]');
    if (!formImport) return;

    formImport.addEventListener('submit', function(e) {
        const inp = document.getElementById('inp-excel');
        if (!inp.files || !inp.files[0]) return;

        const progContainer = document.getElementById('progress-container');
        const btnSubmit     = document.getElementById('btn-submit-import');

        if (progContainer) {
            progContainer.style.display = 'block';
            progContainer.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }

        if (btnSubmit) {
            btnSubmit.disabled = true;
            btnSubmit.style.opacity = '0.7';
            btnSubmit.innerHTML = '<i data-lucide="loader-2" class="lucide-spin" style="width:18px;height:18px;"></i> Procesando e importando...';
            if (typeof lucide !== 'undefined') {
                lucide.createIcons();
            }
        }

        // Simulación fluida de etapas durante el envío POST
        let step = 0;
        const timer = setInterval(() => {
            step++;
            
            // 1. Etapa Juguetes (0 a 1.2s)
            if (step <= 12) {
                const p = Math.min(100, Math.round((step / 12) * 100));
                const bar = document.getElementById('bar-juguetes');
                const pct = document.getElementById('pct-juguetes');
                const txt = document.getElementById('txt-status-juguetes');
                if (bar) bar.style.width = p + '%';
                if (pct) pct.innerText = p + '%';
                if (txt) {
                    txt.innerText = p < 100 ? 'Procesando catálogo y stock...' : '✅ Completado';
                    if (p === 100) {
                        txt.style.color = '#a7f3d0';
                        txt.style.borderColor = '#059669';
                    }
                }
            }

            // 2. Etapa Helados (1.0s a 2.4s)
            if (step >= 10 && step <= 24) {
                const p = Math.min(100, Math.round(((step - 10) / 14) * 100));
                const bar = document.getElementById('bar-helados');
                const pct = document.getElementById('pct-helados');
                const txt = document.getElementById('txt-status-helados');
                if (bar) bar.style.width = p + '%';
                if (pct) pct.innerText = p + '%';
                if (txt) {
                    txt.innerText = p < 100 ? 'Calculando costos y utilidades...' : '✅ Completado';
                    if (p === 100) {
                        txt.style.color = '#a7f3d0';
                        txt.style.borderColor = '#059669';
                    }
                }
            }

            // 3. Etapa Papelería (2.0s a 3.6s)
            if (step >= 20 && step <= 36) {
                const p = Math.min(100, Math.round(((step - 20) / 16) * 100));
                const bar = document.getElementById('bar-papeleria');
                const pct = document.getElementById('pct-papeleria');
                const txt = document.getElementById('txt-status-papeleria');
                if (bar) bar.style.width = p + '%';
                if (pct) pct.innerText = p + '%';
                if (txt) {
                    txt.innerText = p < 100 ? 'Sincronizando mayoreo y menudeo...' : '✅ Completado';
                    if (p === 100) {
                        txt.style.color = '#a7f3d0';
                        txt.style.borderColor = '#059669';
                    }
                }
            }

            if (step > 40) {
                clearInterval(timer);
            }
        }, 100);
    });
}
