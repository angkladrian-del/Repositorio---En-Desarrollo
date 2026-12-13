/**
 * js/promos.js - Controlador Front-End para el Hub de Promociones y Códigos de Descuento StockMaster POS.
 * Proporciona cálculo bidireccional de precios/descuentos, generación de códigos, cambio de pestañas y modales.
 */

document.addEventListener('DOMContentLoaded', function () {
    // Inicializar íconos Lucide si la librería está disponible
    if (typeof lucide !== 'undefined' && lucide.createIcons) {
        lucide.createIcons();
    }

    // 1. Manejo de Pestañas (Promociones vs Códigos de Descuento)
    const tabBtns = document.querySelectorAll('.promos-tab-btn');
    const tabContenidos = document.querySelectorAll('.promos-tab-content');

    tabBtns.forEach(btn => {
        btn.addEventListener('click', function () {
            const targetId = this.getAttribute('data-tab');
            tabBtns.forEach(b => b.classList.remove('activo'));
            tabContenidos.forEach(c => c.style.display = 'none');

            this.classList.add('activo');
            const targetEl = document.getElementById(targetId);
            if (targetEl) targetEl.style.display = 'block';

            // Actualizar URL sin recargar
            const url = new URL(window.location.href);
            url.searchParams.set('tab', targetId === 'tab-cupones' ? 'cupones' : 'promos');
            window.history.replaceState({}, '', url);
        });
    });

    // 2. Cálculo Bidireccional de Precios y Porcentajes en Modal de Promoción
    const inputPrecioOrig = document.getElementById('promo-precio-orig');
    const inputPrecioPromo = document.getElementById('promo-precio-promo');
    const inputPctDesc = document.getElementById('promo-pct-desc');
    const selectProducto = document.getElementById('promo-select-producto');
    const previewImg = document.getElementById('promo-preview-img');
    const inputTitulo = document.getElementById('promo-titulo');

    if (selectProducto) {
        selectProducto.addEventListener('change', function () {
            const opt = this.options[this.selectedIndex];
            if (!opt || !opt.value) return;

            const precio = parseFloat(opt.getAttribute('data-precio') || '0');
            const imagen = opt.getAttribute('data-imagen') || '';
            const nombre = opt.getAttribute('data-nombre') || '';

            if (inputPrecioOrig) inputPrecioOrig.value = precio.toFixed(2);
            if (previewImg && imagen) previewImg.src = imagen;
            if (inputTitulo && (!inputTitulo.value || inputTitulo.getAttribute('data-auto') === '1')) {
                inputTitulo.value = nombre;
                inputTitulo.setAttribute('data-auto', '1');
            }

            // Recalcular precio promo si ya hay descuento o fijar 20% por defecto
            let pct = parseFloat(inputPctDesc.value || '20');
            if (isNaN(pct) || pct <= 0) pct = 20;
            inputPctDesc.value = pct.toFixed(0);

            const promoCalculado = Math.max(0, precio * (1 - (pct / 100)));
            if (inputPrecioPromo) inputPrecioPromo.value = promoCalculado.toFixed(2);
        });
    }

    if (inputPrecioPromo && inputPrecioOrig && inputPctDesc) {
        // Al escribir precio de promoción -> calcular porcentaje de descuento
        inputPrecioPromo.addEventListener('input', function () {
            const orig = parseFloat(inputPrecioOrig.value || '0');
            const promo = parseFloat(this.value || '0');
            if (orig > 0 && promo >= 0) {
                const diff = orig - promo;
                const pct = Math.max(0, Math.min(100, (diff / orig) * 100));
                inputPctDesc.value = pct.toFixed(1);
            }
        });

        // Al escribir porcentaje de descuento -> calcular precio de promoción
        inputPctDesc.addEventListener('input', function () {
            const orig = parseFloat(inputPrecioOrig.value || '0');
            const pct = parseFloat(this.value || '0');
            if (orig > 0 && pct >= 0 && pct <= 100) {
                const promo = Math.max(0, orig * (1 - (pct / 100)));
                inputPrecioPromo.value = promo.toFixed(2);
            }
        });
    }

    // 3. Generador de Códigos de Descuento Aleatorios
    const btnGenerarCodigo = document.getElementById('btn-generar-cupon');
    const inputCodigoCupon = document.getElementById('cupon-codigo');

    if (btnGenerarCodigo && inputCodigoCupon) {
        btnGenerarCodigo.addEventListener('click', function () {
            const prefijos = ['STK', 'PROMO', 'OFERTA', 'VIP', 'SUPER'];
            const prefijo = prefijos[Math.floor(Math.random() * prefijos.length)];
            const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
            let randomPart = '';
            for (let i = 0; i < 5; i++) {
                randomPart += chars.charAt(Math.floor(Math.random() * chars.length));
            }
            inputCodigoCupon.value = `${prefijo}-${randomPart}`;
            inputCodigoCupon.focus();
        });
    }

    // 4. Copiar Código al Portapapeles
    document.addEventListener('click', function (e) {
        const btnCopiar = e.target.closest('.btn-copiar-codigo');
        if (btnCopiar) {
            const codigo = btnCopiar.getAttribute('data-codigo');
            if (codigo) {
                navigator.clipboard.writeText(codigo).then(() => {
                    const textoOrig = btnCopiar.innerHTML;
                    btnCopiar.innerHTML = '✓ ¡Copiado!';
                    setTimeout(() => {
                        btnCopiar.innerHTML = textoOrig;
                        if (typeof lucide !== 'undefined') lucide.createIcons();
                    }, 2000);
                }).catch(err => {
                    alert('Código: ' + codigo);
                });
            }
        }
    });

    // 5. Filtro de búsqueda en tablas en tiempo real
    const searchPromos = document.getElementById('search-promos-input');
    if (searchPromos) {
        searchPromos.addEventListener('input', function () {
            const term = this.value.toLowerCase().trim();
            const filas = document.querySelectorAll('#tabla-promos-body tr');
            filas.forEach(fila => {
                const texto = fila.innerText.toLowerCase();
                fila.style.display = texto.includes(term) ? '' : 'none';
            });
        });
    }

    const searchCupones = document.getElementById('search-cupones-input');
    if (searchCupones) {
        searchCupones.addEventListener('input', function () {
            const term = this.value.toLowerCase().trim();
            const filas = document.querySelectorAll('#tabla-cupones-body tr');
            filas.forEach(fila => {
                const texto = fila.innerText.toLowerCase();
                fila.style.display = texto.includes(term) ? '' : 'none';
            });
        });
    }
});

// Funciones Globales para Control de Modales
function abrirModalPromo() {
    const modal = document.getElementById('modal-crear-promo');
    if (modal) {
        modal.style.display = 'flex';
        const form = document.getElementById('form-promo');
        if (form) form.reset();
        document.getElementById('promo-modal-titulo').innerText = 'Nueva Promoción de Catálogo';
        document.getElementById('promo-action').value = 'crear_promocion';
        document.getElementById('promo-id').value = '';
        if (typeof lucide !== 'undefined') lucide.createIcons();
    }
}

function cerrarModalPromo() {
    const modal = document.getElementById('modal-crear-promo');
    if (modal) modal.style.display = 'none';
}

function abrirModalCupon() {
    const modal = document.getElementById('modal-crear-cupon');
    if (modal) {
        modal.style.display = 'flex';
        const form = document.getElementById('form-cupon');
        if (form) form.reset();
        if (typeof lucide !== 'undefined') lucide.createIcons();
    }
}

function cerrarModalCupon() {
    const modal = document.getElementById('modal-crear-cupon');
    if (modal) modal.style.display = 'none';
}

function editarPromo(promoData) {
    abrirModalPromo();
    document.getElementById('promo-modal-titulo').innerText = 'Editar Promoción #' + promoData.id_promocion;
    document.getElementById('promo-action').value = 'editar_promocion';
    document.getElementById('promo-id').value = promoData.id_promocion;

    const select = document.getElementById('promo-select-producto');
    if (select) select.value = promoData.id_producto;

    document.getElementById('promo-titulo').value = promoData.titulo || '';
    document.getElementById('promo-desc').value = promoData.descripcion || '';
    document.getElementById('promo-precio-orig').value = parseFloat(promoData.precio_original || 0).toFixed(2);
    document.getElementById('promo-precio-promo').value = parseFloat(promoData.precio_promocional || 0).toFixed(2);
    document.getElementById('promo-pct-desc').value = parseFloat(promoData.descuento_porcentaje || 0).toFixed(1);

    if (promoData.fecha_inicio) {
        document.getElementById('promo-fecha-inicio').value = promoData.fecha_inicio.replace(' ', 'T').substring(0, 16);
    }
    if (promoData.fecha_fin) {
        document.getElementById('promo-fecha-fin').value = promoData.fecha_fin.replace(' ', 'T').substring(0, 16);
    }

    const chkCuenta = document.getElementById('promo-limite-cuenta');
    if (chkCuenta) chkCuenta.checked = parseInt(promoData.limite_por_cuenta) === 1;

    const preview = document.getElementById('promo-preview-img');
    if (preview && promoData.imagen) preview.src = promoData.imagen;
}

document.addEventListener('click', function (e) {
    const actBtn = e.target.closest('[data-promo-action]');
    if (actBtn) {
        const a = actBtn.dataset.promoAction;
        if (a === 'abrir-promo') abrirModalPromo();
        else if (a === 'abrir-cupon') abrirModalCupon();
        else if (a === 'cerrar-promo') cerrarModalPromo();
        else if (a === 'cerrar-cupon') cerrarModalCupon();
        return;
    }
    const edBtn = e.target.closest('[data-promo-editar]');
    if (edBtn) {
        try { editarPromo(JSON.parse(edBtn.dataset.promoEditar || '{}')); } catch (err) {}
    }
});
