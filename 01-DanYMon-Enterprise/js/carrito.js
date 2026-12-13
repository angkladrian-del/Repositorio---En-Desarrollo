/**
 * js/carrito.js — Controlador de Carrito E-Commerce (Zero-CDN, CSP Strict, Sin Handlers Inline)
 * StockMaster Enterprise — Sincronizado con localStorage (`stockmaster_carrito_v1`) y Drawer nativo <dialog>
 */
(function () {
    'use strict';

    const STORAGE_KEY = 'stockmaster_carrito_v1';

    function getBasePath() {
        return typeof window.STOCKMASTER_BASE_PATH === 'string' ? window.STOCKMASTER_BASE_PATH : '';
    }

    function leerCarrito() {
        try {
            const raw = localStorage.getItem(STORAGE_KEY);
            const parsed = raw ? JSON.parse(raw) : [];
            return Array.isArray(parsed) ? parsed : [];
        } catch (e) {
            return [];
        }
    }

    function guardarCarrito(items) {
        try {
            localStorage.setItem(STORAGE_KEY, JSON.stringify(items));
        } catch (e) {
            // Ignorar cuotas de almacenamiento en navegación privada estricta
        }
        renderizarBadgeYDrawer();
        window.dispatchEvent(new CustomEvent('stockmaster:cart-updated', { detail: { items: items } }));
    }

    function formatearMoneda(n) {
        return '$' + (Number(n) || 0).toFixed(2);
    }

    function mostrarToast(mensaje) {
        let toast = document.getElementById('sm-cart-toast');
        if (!toast) {
            toast = document.createElement('div');
            toast.id = 'sm-cart-toast';
            toast.className = 'sm-cart-toast';
            document.body.appendChild(toast);
        }
        toast.textContent = mensaje;
        toast.classList.add('visible');
        clearTimeout(toast._timer);
        toast._timer = setTimeout(function () {
            toast.classList.remove('visible');
        }, 2300);
    }

    function agregarProducto(item) {
        const id = parseInt(item.id, 10);
        if (!id || id <= 0) return false;
        const maxStock = Math.max(1, parseInt(item.stock, 10) || 99);
        const qtyAdd = Math.max(1, parseInt(item.cantidad, 10) || 1);
        const items = leerCarrito();
        const existente = items.find(function (p) { return parseInt(p.id, 10) === id; });

        if (existente) {
            existente.cantidad = Math.min(maxStock, (parseInt(existente.cantidad, 10) || 1) + qtyAdd);
            existente.stock = maxStock;
        } else {
            items.push({
                id: id,
                nombre: String(item.nombre || ('Producto #' + id)).slice(0, 120),
                precio: Math.max(0, Number(item.precio) || 0),
                stock: maxStock,
                imagen: String(item.imagen || 'Pictures/placeholder.svg'),
                cantidad: Math.min(maxStock, qtyAdd)
            });
        }
        guardarCarrito(items);
        mostrarToast('✓ Agregado al carrito: ' + String(item.nombre || 'Producto'));
        return true;
    }

    function actualizarCantidad(id, delta) {
        const numId = parseInt(id, 10);
        const items = leerCarrito();
        const idx = items.findIndex(function (p) { return parseInt(p.id, 10) === numId; });
        if (idx === -1) return;
        const maxStock = Math.max(1, parseInt(items[idx].stock, 10) || 99);
        const nueva = (parseInt(items[idx].cantidad, 10) || 1) + delta;
        if (nueva <= 0) {
            items.splice(idx, 1);
        } else {
            items[idx].cantidad = Math.min(maxStock, nueva);
        }
        guardarCarrito(items);
    }

    function eliminarProducto(id) {
        const numId = parseInt(id, 10);
        const items = leerCarrito().filter(function (p) { return parseInt(p.id, 10) !== numId; });
        guardarCarrito(items);
    }

    function vaciarCarrito() {
        guardarCarrito([]);
    }

    function calcularResumen(items) {
        let unidades = 0;
        let subtotal = 0;
        items.forEach(function (it) {
            const c = Math.max(1, parseInt(it.cantidad, 10) || 1);
            unidades += c;
            subtotal += c * (Number(it.precio) || 0);
        });
        return { unidades: unidades, subtotal: Math.round(subtotal * 100) / 100 };
    }

    function renderizarBadgeYDrawer() {
        const items = leerCarrito();
        const resumen = calcularResumen(items);
        const badge = document.getElementById('cart-header-badge');
        const totalEl = document.getElementById('cart-header-total');
        if (badge) {
            badge.textContent = String(resumen.unidades);
            badge.classList.toggle('is-empty', resumen.unidades === 0);
        }
        if (totalEl) {
            totalEl.textContent = formatearMoneda(resumen.subtotal);
        }

        const body = document.getElementById('cart-drawer-body');
        const subEl = document.getElementById('cart-drawer-subtotal');
        const btnCheckout = document.getElementById('btn-ir-checkout');
        if (subEl) subEl.textContent = formatearMoneda(resumen.subtotal) + ' MXN';
        if (btnCheckout) {
            btnCheckout.style.pointerEvents = items.length ? '' : 'none';
            btnCheckout.style.opacity = items.length ? '1' : '0.5';
        }
        if (!body) return;

        body.textContent = '';
        if (!items.length) {
            const empty = document.createElement('div');
            empty.className = 'cart-empty-box';
            const p1 = document.createElement('p');
            p1.style.fontWeight = '700';
            p1.style.fontSize = '15px';
            p1.style.marginBottom = '6px';
            p1.textContent = 'Tu carrito está vacío';
            const p2 = document.createElement('p');
            p2.style.fontSize = '13px';
            p2.textContent = 'Agrega productos del catálogo para probar el checkout interactivo y generar tu nota digital con QR.';
            empty.appendChild(p1);
            empty.appendChild(p2);
            body.appendChild(empty);
            return;
        }

        const base = getBasePath();
        items.forEach(function (it) {
            const card = document.createElement('div');
            card.className = 'cart-item-card';

            const img = document.createElement('img');
            img.className = 'cart-item-thumb';
            const rutaImg = String(it.imagen || 'Pictures/placeholder.svg').replace(/^(\.\.\/)+/, '');
            img.src = rutaImg.startsWith('http') ? 'Pictures/placeholder.svg' : (base + rutaImg);
            img.alt = String(it.nombre || 'Producto');
            img.addEventListener('error', function () {
                img.src = base + 'Pictures/placeholder.svg';
            });

            const info = document.createElement('div');
            const title = document.createElement('div');
            title.className = 'cart-item-name';
            title.textContent = String(it.nombre || 'Producto');

            const price = document.createElement('div');
            price.className = 'cart-item-price';
            price.textContent = formatearMoneda(it.precio) + ' c/u';

            const qtyBox = document.createElement('div');
            qtyBox.className = 'cart-qty-controls';

            const btnMenos = document.createElement('button');
            btnMenos.type = 'button';
            btnMenos.className = 'cart-qty-btn';
            btnMenos.dataset.cartDec = String(it.id);
            btnMenos.textContent = '−';

            const qtyVal = document.createElement('span');
            qtyVal.className = 'cart-qty-val';
            qtyVal.textContent = String(it.cantidad);

            const btnMas = document.createElement('button');
            btnMas.type = 'button';
            btnMas.className = 'cart-qty-btn';
            btnMas.dataset.cartInc = String(it.id);
            btnMas.textContent = '+';

            qtyBox.appendChild(btnMenos);
            qtyBox.appendChild(qtyVal);
            qtyBox.appendChild(btnMas);

            info.appendChild(title);
            info.appendChild(price);
            info.appendChild(qtyBox);

            const btnDel = document.createElement('button');
            btnDel.type = 'button';
            btnDel.className = 'cart-remove-btn';
            btnDel.dataset.cartRemove = String(it.id);
            btnDel.title = 'Quitar del carrito';
            btnDel.textContent = '✕';

            card.appendChild(img);
            card.appendChild(info);
            card.appendChild(btnDel);
            body.appendChild(card);
        });
    }

    function abrirDrawer() {
        const drawer = document.getElementById('stockmaster-cart-drawer');
        if (!drawer) return;
        renderizarBadgeYDrawer();
        if (typeof drawer.showModal === 'function') {
            if (!drawer.open) drawer.showModal();
        } else {
            drawer.setAttribute('open', 'open');
        }
    }

    function cerrarDrawer() {
        const drawer = document.getElementById('stockmaster-cart-drawer');
        if (!drawer) return;
        if (typeof drawer.close === 'function' && drawer.open) {
            drawer.close();
        } else {
            drawer.removeAttribute('open');
        }
    }

    // Delegación global de eventos (100% CSP-safe, 0 inline handlers)
    document.addEventListener('click', function (e) {
        const btnAbrir = e.target.closest('#btn-abrir-carrito');
        if (btnAbrir) {
            e.preventDefault();
            abrirDrawer();
            return;
        }

        const btnCerrar = e.target.closest('#btn-cerrar-carrito');
        if (btnCerrar) {
            e.preventDefault();
            cerrarDrawer();
            return;
        }

        const btnVaciar = e.target.closest('#btn-vaciar-carrito');
        if (btnVaciar) {
            e.preventDefault();
            vaciarCarrito();
            return;
        }

        const incBtn = e.target.closest('[data-cart-inc]');
        if (incBtn) {
            actualizarCantidad(incBtn.dataset.cartInc, 1);
            return;
        }

        const decBtn = e.target.closest('[data-cart-dec]');
        if (decBtn) {
            actualizarCantidad(decBtn.dataset.cartDec, -1);
            return;
        }

        const remBtn = e.target.closest('[data-cart-remove]');
        if (remBtn) {
            eliminarProducto(remBtn.dataset.cartRemove);
            return;
        }

        // Botones de agregar producto (.btn-carrito en catálogo o [data-add-cart] en vitrina)
        const addBtn = e.target.closest('.btn-carrito, [data-add-cart]');
        if (addBtn && !addBtn.disabled && !addBtn.classList.contains('btn-deshabilitado')) {
            e.preventDefault();
            e.stopPropagation();
            const card = addBtn.closest('.card, .card-deslizante, .card-mas-vendido');
            const selectorCant = addBtn.closest('.card-acciones-lateral')?.querySelector('.input-cantidad');
            const imgEl = card ? card.querySelector('img') : null;
            const imgSrc = addBtn.dataset.imagen || (imgEl ? imgEl.getAttribute('src') : 'Pictures/placeholder.svg');
            agregarProducto({
                id: addBtn.dataset.id || addBtn.dataset.addCart,
                nombre: addBtn.dataset.nombre || 'Producto',
                precio: parseFloat(addBtn.dataset.precio || '0'),
                stock: parseInt(addBtn.dataset.stock || '50', 10),
                imagen: imgSrc || 'Pictures/placeholder.svg',
                cantidad: selectorCant ? parseInt(selectorCant.value, 10) : 1
            });
        }
    });

    // Cerrar drawer al hacer clic en backdrop
    document.addEventListener('DOMContentLoaded', function () {
        const drawer = document.getElementById('stockmaster-cart-drawer');
        if (drawer) {
            drawer.addEventListener('click', function (e) {
                if (e.target === drawer) cerrarDrawer();
            });
        }
        renderizarBadgeYDrawer();
    });

    window.StockMasterCart = {
        leer: leerCarrito,
        guardar: guardarCarrito,
        agregar: agregarProducto,
        actualizarCantidad: actualizarCantidad,
        eliminar: eliminarProducto,
        vaciar: vaciarCarrito,
        resumen: function () { return calcularResumen(leerCarrito()); },
        abrir: abrirDrawer,
        cerrar: cerrarDrawer
    };
})();
