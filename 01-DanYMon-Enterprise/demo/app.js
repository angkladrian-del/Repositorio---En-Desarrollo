/**
 * Dan&Mon Enterprise — Tour HTML Interactivo de 8 pasos (Sandbox 100% Frontend)
 * Toda la información mostrada es sintética para fines de demostración de portafolio.
 * Cero conexión a bases de datos, credenciales o cuentas reales.
 */
(function () {
    'use strict';

    // ─── UTILIDADES SEGURAS ───
    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function showToast(message) {
        const container = document.getElementById('toast-container');
        if (!container) return;
        const el = document.createElement('div');
        el.className = 'toast-msg';
        el.textContent = message;
        container.appendChild(el);
        setTimeout(() => {
            if (el.parentElement) el.remove();
        }, 3800);
    }

    async function sha256Hex(text) {
        if (window.crypto && window.crypto.subtle) {
            try {
                const enc = new TextEncoder().encode(text);
                const buf = await window.crypto.subtle.digest('SHA-256', enc);
                return Array.from(new Uint8Array(buf)).map(b => b.toString(16).padStart(2, '0')).join('');
            } catch (_) { /* Fallback en contextos file:// sin TLS */ }
        }
        let h1 = 0xdeadbeef ^ text.length;
        let h2 = 0x41c6ce57 ^ text.length;
        for (let i = 0; i < text.length; i++) {
            const ch = text.charCodeAt(i);
            h1 = Math.imul(h1 ^ ch, 2654435761);
            h2 = Math.imul(h2 ^ ch, 1597334677);
        }
        return (h1 >>> 0).toString(16).padStart(8, '0') + (h2 >>> 0).toString(16).padStart(8, '0') + 'demo000000000000';
    }

    function generateQrSvg(seedText) {
        const size = 21;
        let hash = 2166136261;
        for (let i = 0; i < seedText.length; i++) {
            hash ^= seedText.charCodeAt(i);
            hash = Math.imul(hash, 16777619);
        }
        const isFinder = (r, c) =>
            (r < 7 && c < 7) || (r < 7 && c >= size - 7) || (r >= size - 7 && c < 7);
        const finderBit = (r, c) => {
            const lr = r < 7 ? r : r - (size - 7);
            const lc = c < 7 ? c : c - (size - 7);
            if (lr === 0 || lr === 6 || lc === 0 || lc === 6) return true;
            if (lr >= 2 && lr <= 4 && lc >= 2 && lc <= 4) return true;
            return false;
        };

        let rects = '';
        for (let r = 0; r < size; r++) {
            for (let c = 0; c < size; c++) {
                let on = false;
                if (isFinder(r, c)) {
                    on = finderBit(r, c);
                } else {
                    const mix = Math.imul(hash ^ (r * 31 + c * 17), 1103515245) >>> 0;
                    on = (mix % 3) === 0;
                }
                if (on) {
                    rects += `<rect x="${c * 4 + 4}" y="${r * 4 + 4}" width="4" height="4" fill="#071827"/>`;
                }
            }
        }
        return `<svg width="92" height="92" viewBox="0 0 92 92" style="background:#ffffff;border-radius:8px;padding:2px;" aria-label="Código QR de Nota Demo">${rects}</svg>`;
    }

    // ─── MUESTRAS PHP SANITIZADAS PARA EL VISOR INTEGRADO ───
    const PHP_SAMPLES = {
        failover: `// src-samples/auth/conexion_failover_sample.php
$resNube = self::conectarNube(); // TiDB Cloud TLS (timeout 4s)
if ($resNube['success']) {
    return [true, $resNube['cx'], 'cloud_tls'];
}
// Conmutación transparente sin errores HTTP 500
$resLocal = self::conectarLocal();
if ($resLocal['success']) {
    return [true, $resLocal['cx'], 'local_fallback'];
}`,
        acid: `// src-samples/controllers/ventas_transaccion_sample.php
$conn->begin_transaction();
$stmt = $conn->prepare('SELECT stock FROM productos WHERE id_producto = ? FOR UPDATE');
$stmt->bind_param('i', $idProducto);
$stmt->execute();
// Descuento atómico verificando concurrencia (stock >= cantidad)
$upd = $conn->prepare('UPDATE productos SET stock = stock - ? WHERE id_producto = ? AND stock >= ?');
if ($upd->affected_rows === 0) throw new RuntimeException('Conflicto de concurrencia');
$conn->commit();`,
        hash: `// src-samples/security/logger_hashchain_sample.php
public static function computeChainedLine(string $prevHash, string $eventLine): array {
    $cleanLine = self::sanitizeLogString($eventLine); // Anti-CRLF (CWE-117)
    $nextHash  = hash('sha256', $prevHash . '|' . $cleanLine);
    return ['line' => "{$cleanLine} | hash={$nextHash}", 'hash' => $nextHash];
}`,
        css: `// src-samples/ui/cargador_css_sample.php
$profiles = [
    'CSSP' => 'screen and (min-width: 1025px)',
    'CSST' => 'screen and (min-width: 769px) and (max-width: 1024px) and (min-height: 501px)',
    'CSSM' => 'screen and (max-width: 768px), screen and (max-height: 500px) and (max-width: 960px)',
];`
    };

    // ─── ESTADO SINTÉTICO DEL SANDBOX ───
    const state = {
        role: 'admin',
        viewport: 'desktop',
        activeView: 'dashboard',
        activeDept: 'todos',
        searchQuery: '',
        reorderMode: false,
        couponDiscountRate: 0,
        couponCode: '',
        cloudOnline: true,
        tourOpen: true,
        tourStep: 0,
        prevHash: '0'.repeat(64),
        nextId: 7,
        products: [
            { id: 1, sku: 'PAP-101', name: 'Cuaderno Profesional Demo', dept: 'papeleria', attr: 'Mayoreo: 10+ pzs (-12%)', emoji: '📓', price: 48, oldPrice: 60, stock: 34, reorder: 10 },
            { id: 2, sku: 'PAP-102', name: 'Set Plumas Gel 12 pzs', dept: 'papeleria', attr: 'Margen: 35%', emoji: '🖊️', price: 85, oldPrice: 0, stock: 8, reorder: 10 },
            { id: 3, sku: 'JUG-201', name: 'Bloques de Construcción 180 pzs', dept: 'juguetes', attr: 'Edad: 6+ años · Apartado OK', emoji: '🧱', price: 240, oldPrice: 290, stock: 14, reorder: 5 },
            { id: 4, sku: 'JUG-202', name: 'Ajedrez Magnético Portátil', dept: 'juguetes', attr: 'Edad: 8+ años', emoji: '♟️', price: 175, oldPrice: 0, stock: 3, reorder: 5 },
            { id: 5, sku: 'HEL-301', name: 'Paleta Cremosa Chocolate Demo', dept: 'helados', attr: 'Congelador #2 · 24 pzs/caja', emoji: '🍫', price: 26, oldPrice: 32, stock: 42, reorder: 12 },
            { id: 6, sku: 'HEL-302', name: 'Cono Vainilla Crunch', dept: 'helados', attr: 'Congelador #1 · 18 pzs/caja', emoji: '🍦', price: 30, oldPrice: 0, stock: 19, reorder: 12 }
        ],
        cart: [
            { productId: 1, qty: 2 },
            { productId: 3, qty: 1 }
        ],
        ventas: [
            {
                folio: '#DNY-DEMO-0088',
                pin: '7314',
                client: 'Sofía G. (Ejemplo)',
                payment: 'Mercado Pago (Sandbox)',
                total: 156,
                status: 'pagado',
                delivery: 'listo_para_entregar',
                stockReturned: false,
                items: [{ productId: 5, qty: 6, name: 'Paleta Cremosa Chocolate Demo' }]
            },
            {
                folio: '#DNY-DEMO-0089',
                pin: '2940',
                client: 'Mateo L. (Ejemplo)',
                payment: 'Pago en Mostrador',
                total: 240,
                status: 'pendiente',
                delivery: 'pendiente_recoleccion',
                stockReturned: false,
                items: [{ productId: 3, qty: 1, name: 'Bloques de Construcción 180 pzs' }]
            }
        ],
        kardex: [
            { time: '10:05:12', type: 'entrada', product: 'Cuaderno Profesional Demo', qty: 20, reason: 'Importación .xlsx lote #402' },
            { time: '10:14:40', type: 'salida', product: 'Paleta Cremosa Chocolate Demo', qty: 6, reason: 'Nota #DNY-DEMO-0088' },
            { time: '10:22:03', type: 'merma', product: 'Ajedrez Magnético Portátil', qty: 1, reason: 'Empaque dañado en exhibición' }
        ],
        encargos: [
            { id: 'ENC-101', client: 'Laura M. (Ejemplo)', item: 'Kit Escolar Completo x3', paid: 450, total: 900, phone: '+52 55 0000 0001' },
            { id: 'ENC-102', client: 'Carlos R. (Ejemplo)', item: 'Figura Coleccionable Ed. Especial', paid: 300, total: 650, phone: '+52 55 0000 0002' }
        ],
        salesSeries: [1450, 1890, 1620, 2340, 2110, 2780, 3150]
    };

    const TOUR_STEPS = [
        {
            view: 'dashboard',
            role: 'admin',
            viewport: 'desktop',
            title: 'Paso 1: Dashboard Ejecutivo ERP y Business Intelligence',
            desc: 'Arrancamos en el panel administrativo real: KPIs, semáforo de salud de stock y gráficas Chart.js que se actualizan cuando agregas productos, vendes o cancelas notas.'
        },
        {
            view: 'inventario',
            role: 'admin',
            viewport: 'desktop',
            title: 'Paso 2: Alta Dinámica por Departamento, Kardex y Exportación XML',
            desc: 'Cambia el departamento en el formulario para ver cómo mutan los campos de negocio (mayoreo, edad, congelador), crea un producto o ajusta stock para observar el Kardex.'
        },
        {
            view: 'ventas',
            role: 'admin',
            viewport: 'desktop',
            title: 'Paso 3: Notas de Venta Admin y Devolución Atómica de Stock',
            desc: 'Marca notas como Pagadas/Entregadas o presiona "Cancelar" para ejecutar el reintegro automático de piezas al inventario y registrar la devolución en Kardex.'
        },
        {
            view: 'catalogo',
            role: 'admin',
            viewport: 'desktop',
            title: 'Paso 4: Vitrina Pública, ChronoSkin y Reordenamiento Admin',
            desc: 'Los productos creados en el Paso 2 aparecen aquí al instante. Prueba el filtro por departamento, el buscador y el selector ChronoSkin en la cabecera.'
        },
        {
            view: 'checkout',
            role: 'cliente',
            viewport: 'desktop',
            title: 'Paso 5: Flujo de Compra (Cupón Antifraude DEMO20 y Nota QR)',
            desc: 'Con rol Cliente se bloquean los módulos ERP. Confirma un pedido con PIN de 4 dígitos y QR SVG, y revisa después cómo aparece en Notas de Venta Admin.'
        },
        {
            view: 'operacion',
            role: 'admin',
            viewport: 'desktop',
            title: 'Paso 6: Cupones Antifraude, Encargos y Cron de Recordatorios',
            desc: 'Normaliza alias de Gmail (puntos y +etiquetas), simula abonos a encargos y dispara la ejecución JSON del motor Cron de cobros.'
        },
        {
            view: 'tech',
            role: 'admin',
            viewport: 'desktop',
            title: 'Paso 7: Auto-Failover TiDB/Local, Logs SHA-256 y Código PHP',
            desc: 'Simula la caída de la nube, inspecciona la bitácora encadenada con SHA-256 generada por tus clics y revisa los patrones PHP sanitizados.'
        },
        {
            view: 'dashboard',
            role: 'admin',
            viewport: 'mobile',
            title: 'Paso 8: Responsividad CSSM y Admin Launcher Táctil',
            desc: 'Previsualiza el perfil móvil: desaparece la barra lateral y se activa la barra inferior con el botón "Admin" para abrir el lanzador táctil.'
        }
    ];

    let deptChart = null;
    let salesChart = null;

    // ─── AUDIT LOGGER CON SHA-256 HASH CHAINING ───
    async function logEvent(scope, action, detail, sensitiveSample = null) {
        const time = new Date().toTimeString().slice(0, 8);
        const sanitizedDetail = sensitiveSample
            ? `${detail} | password=[PROTEGIDO] | token=[PROTEGIDO]`
            : detail;
        const payload = `${time}|${scope.toUpperCase()}|role=${state.role}|${action}|${sanitizedDetail}`;
        const nextHash = await sha256Hex(`${state.prevHash}|${payload}`);
        state.prevHash = nextHash;

        const consoleEl = document.getElementById('audit-log-console');
        if (!consoleEl) return;

        const line = document.createElement('div');
        line.style.marginBottom = '6px';
        line.innerHTML =
            `<div class="${scope === 'admin' ? 'log-line-admin' : ''}">[${escapeHtml(time)}] [${escapeHtml(scope.toUpperCase())}] ${escapeHtml(payload)}</div>` +
            `<div class="log-line-hash">↳ chain_sha256: ${escapeHtml(nextHash)}</div>`;
        consoleEl.prepend(line);
    }

    function setViewport(mode) {
        state.viewport = mode;
        document.querySelectorAll('[data-viewport]').forEach(b => {
            b.classList.toggle('active', b.dataset.viewport === mode);
        });
        document.getElementById('app-frame').classList.toggle('is-mobile', mode === 'mobile');
    }

    // ─── CAMBIO DE VISTA Y CONTROL RBAC ───
    function setView(viewName) {
        const adminOnlyViews = ['dashboard', 'inventario', 'ventas', 'operacion'];
        if (adminOnlyViews.includes(viewName) && state.role !== 'admin') {
            showToast('🔒 Acceso denegado por RBAC: cambia el rol superior a "Admin" para abrir este módulo ERP.');
            logEvent('user', 'RBAC_BLOCK', `Intento de acceso a vista restringida: ${viewName}`);
            return;
        }

        state.activeView = viewName;
        document.querySelectorAll('.view-section').forEach(s => s.classList.remove('active'));
        const target = document.getElementById(`view-${viewName}`);
        if (target) target.classList.add('active');

        document.querySelectorAll('.nav-item, .bottom-item').forEach(btn => {
            btn.classList.toggle('active', btn.dataset.view === viewName);
        });

        if (viewName === 'dashboard') {
            renderDashboard();
        }
        closeAdminSheet();
    }

    function setRole(newRole) {
        state.role = newRole;
        document.querySelectorAll('[data-role]').forEach(btn => {
            btn.classList.remove('active', 'active-amber');
            if (btn.dataset.role === newRole) {
                btn.classList.add(newRole === 'admin' ? 'active-amber' : 'active');
            }
        });

        const roleNames = { visitante: 'Visitante', cliente: 'Cliente', admin: 'Admin' };
        document.getElementById('header-role-pill').textContent = `Rol: ${roleNames[newRole]}`;

        const isAdmin = newRole === 'admin';
        document.querySelectorAll('.admin-only-nav').forEach(btn => {
            btn.classList.toggle('is-locked', !isAdmin);
            const tag = btn.querySelector('.nav-tag');
            if (tag) {
                tag.classList.toggle('nav-tag-lock', !isAdmin);
                if (!isAdmin) tag.textContent = '🔒 Admin';
                else {
                    if (btn.dataset.view === 'dashboard') tag.textContent = 'Admin';
                    if (btn.dataset.view === 'inventario') tag.textContent = 'XLSX';
                    if (btn.dataset.view === 'ventas') tag.textContent = 'ACID';
                    if (btn.dataset.view === 'operacion') tag.textContent = 'Cron';
                }
            }
        });

        const reorderBtn = document.getElementById('btn-toggle-reorder');
        if (reorderBtn) {
            reorderBtn.style.display = isAdmin ? 'inline-flex' : 'none';
            if (!isAdmin) state.reorderMode = false;
        }

        const mobileAdminBtn = document.getElementById('btn-mobile-admin-sheet');
        if (mobileAdminBtn) {
            mobileAdminBtn.style.display = isAdmin ? 'flex' : 'none';
        }

        const rbacNote = document.getElementById('checkout-rbac-note');
        if (rbacNote) {
            rbacNote.innerHTML = newRole === 'visitante'
                ? '<strong>Regla Opción A (Visitante):</strong> En producción, el Checkout redirige a <code>auth/acceso.php</code> si no hay sesión. En esta demo puedes probar el flujo o cambiar a rol <em>Cliente</em>.'
                : '<strong>Sesión Verificada:</strong> Usuario autenticado con protección CSRF y revalidación de sesión activa.';
        }

        if (!isAdmin && ['dashboard', 'inventario', 'ventas', 'operacion'].includes(state.activeView)) {
            setView('catalogo');
        } else {
            renderCatalog();
        }

        logEvent(isAdmin ? 'admin' : 'user', 'ROLE_SWITCH', `Rol de simulación cambiado a ${roleNames[newRole]}`);
    }

    // ─── RENDER CATÁLOGO ───
    function renderCatalog() {
        const grid = document.getElementById('products-grid');
        if (!grid) return;

        const q = state.searchQuery.trim().toLowerCase();
        const filtered = state.products.filter(p => {
            const matchDept = state.activeDept === 'todos' || p.dept === state.activeDept;
            const matchQuery = !q || p.name.toLowerCase().includes(q) || p.sku.toLowerCase().includes(q) || p.dept.toLowerCase().includes(q);
            return matchDept && matchQuery;
        });

        if (filtered.length === 0) {
            grid.innerHTML = `<div class="panel-card" style="grid-column:1/-1;text-align:center;">Sin coincidencias para "${escapeHtml(state.searchQuery)}".</div>`;
            return;
        }

        grid.innerHTML = filtered.map((p, idx) => {
            const stockBadge = p.stock <= p.reorder
                ? `<span class="status-pill pill-crit">Stock bajo (${p.stock})</span>`
                : `<span class="status-pill pill-ok">Disponible (${p.stock})</span>`;
            const oldPriceHtml = p.oldPrice > 0 ? `<span class="price-old">$${p.oldPrice.toFixed(2)}</span>` : '';
            const reorderHtml = (state.reorderMode && state.role === 'admin')
                ? `<div style="display:flex;gap:6px;margin-top:6px;">
                     <button type="button" class="btn btn-outline btn-sm" data-move-up="${p.id}" ${idx === 0 ? 'disabled' : ''}>← Subir</button>
                     <button type="button" class="btn btn-outline btn-sm" data-move-down="${p.id}" ${idx === filtered.length - 1 ? 'disabled' : ''}>Bajar →</button>
                   </div>`
                : '';

            return `
                <article class="product-card ${state.reorderMode ? 'reorder-active' : ''}">
                    <div>
                        <div class="product-top">
                            <div class="product-emoji">${p.emoji}</div>
                            ${stockBadge}
                        </div>
                        <h4 class="product-title" style="margin-top:10px;">${escapeHtml(p.name)}</h4>
                        <div class="product-meta">${escapeHtml(p.sku)} · ${escapeHtml(p.attr)}</div>
                    </div>
                    <div>
                        <div class="product-price-row" style="margin-bottom:8px;">
                            <span class="price-now">$${p.price.toFixed(2)}</span>
                            ${oldPriceHtml}
                        </div>
                        <button type="button" class="btn btn-primary btn-sm" style="width:100%;" data-add-cart="${p.id}" ${p.stock <= 0 ? 'disabled' : ''}>
                            + Agregar al Carrito
                        </button>
                        ${reorderHtml}
                    </div>
                </article>
            `;
        }).join('');
    }

    // ─── CARRITO Y CHECKOUT ───
    function renderCart() {
        const listEl = document.getElementById('cart-items-list');
        const badgeEl = document.getElementById('cart-count-badge');
        if (!listEl || !badgeEl) return;

        let totalQty = 0;
        let subtotal = 0;

        if (state.cart.length === 0) {
            listEl.innerHTML = '<div style="font-size:13px;color:var(--text-muted);">Tu carrito demo está vacío. Agrega artículos desde el catálogo.</div>';
        } else {
            listEl.innerHTML = state.cart.map(item => {
                const prod = state.products.find(p => p.id === item.productId);
                if (!prod) return '';
                totalQty += item.qty;
                subtotal += prod.price * item.qty;
                return `
                    <div style="display:flex;justify-content:space-between;align-items:center;padding:7px 0;border-bottom:1px solid var(--border-color);gap:8px;">
                        <div>
                            <div style="font-size:13px;font-weight:700;">${prod.emoji} ${escapeHtml(prod.name)}</div>
                            <div style="font-size:11.5px;color:var(--text-muted);">$${prod.price.toFixed(2)} c/u</div>
                        </div>
                        <div style="display:flex;align-items:center;gap:6px;">
                            <button type="button" class="btn btn-outline btn-sm" data-cart-dec="${prod.id}">-</button>
                            <strong style="min-width:18px;text-align:center;">${item.qty}</strong>
                            <button type="button" class="btn btn-outline btn-sm" data-cart-inc="${prod.id}">+</button>
                        </div>
                    </div>
                `;
            }).join('');
        }

        const discount = subtotal * state.couponDiscountRate;
        const total = Math.max(0, subtotal - discount);

        badgeEl.textContent = String(totalQty);
        document.getElementById('cart-subtotal').textContent = `$${subtotal.toFixed(2)}`;
        document.getElementById('cart-discount').textContent = `-$${discount.toFixed(2)}`;
        document.getElementById('cart-total').textContent = `$${total.toFixed(2)}`;
    }

    function addToCart(productId) {
        const prod = state.products.find(p => p.id === productId);
        if (!prod || prod.stock <= 0) return;
        const existing = state.cart.find(c => c.productId === productId);
        if (existing) {
            if (existing.qty < prod.stock) existing.qty++;
        } else {
            state.cart.push({ productId, qty: 1 });
        }
        renderCart();
        showToast(`🛒 Agregado: ${prod.name}`);
        logEvent('user', 'CART_ADD', `Producto ${prod.sku} agregado al carrito demo`);
    }

    // ─── DASHBOARD KPI & CHART.JS ───
    function renderDashboard() {
        const totalStock = state.products.reduce((acc, p) => acc + p.stock, 0);
        const critical = state.products.filter(p => p.stock <= p.reorder).length;
        const totalValue = state.products.reduce((acc, p) => acc + p.stock * p.price, 0);

        document.getElementById('kpi-products').textContent = String(state.products.length);
        document.getElementById('kpi-stock').textContent = String(totalStock);
        document.getElementById('kpi-critical').textContent = String(critical);
        document.getElementById('kpi-value').textContent = `$${totalValue.toLocaleString('es-MX')}`;

        const sem = document.getElementById('health-semaphore');
        if (critical >= 3) {
            sem.className = 'status-pill pill-crit';
            sem.textContent = 'Semáforo: Reabastecimiento Urgente';
        } else if (critical > 0) {
            sem.className = 'status-pill pill-low';
            sem.textContent = 'Semáforo: Atención Stock Bajo';
        } else {
            sem.className = 'status-pill pill-ok';
            sem.textContent = 'Semáforo: Saludable';
        }

        if (typeof window.Chart === 'undefined') return;

        const depts = ['papeleria', 'juguetes', 'helados'];
        const deptStocks = depts.map(d => state.products.filter(p => p.dept === d).reduce((s, p) => s + p.stock, 0));

        const ctxDept = document.getElementById('chart-departments');
        if (ctxDept) {
            if (deptChart) deptChart.destroy();
            deptChart = new Chart(ctxDept, {
                type: 'doughnut',
                data: {
                    labels: ['Papelería', 'Juguetes', 'Helados'],
                    datasets: [{
                        data: deptStocks,
                        backgroundColor: ['#4cbfdc', '#f5a623', '#10b981'],
                        borderWidth: 0
                    }]
                },
                options: {
                    plugins: { legend: { labels: { color: '#9eb7cf' } } }
                }
            });
        }

        const ctxSales = document.getElementById('chart-sales');
        if (ctxSales) {
            if (salesChart) salesChart.destroy();
            salesChart = new Chart(ctxSales, {
                type: 'line',
                data: {
                    labels: ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Hoy'],
                    datasets: [{
                        label: 'Ventas Demo (MXN)',
                        data: state.salesSeries,
                        borderColor: '#4cbfdc',
                        backgroundColor: 'rgba(76, 191, 220, 0.16)',
                        fill: true,
                        tension: 0.35
                    }]
                },
                options: {
                    plugins: { legend: { labels: { color: '#9eb7cf' } } },
                    scales: {
                        x: { ticks: { color: '#9eb7cf' }, grid: { color: 'rgba(148,163,184,0.12)' } },
                        y: { ticks: { color: '#9eb7cf' }, grid: { color: 'rgba(148,163,184,0.12)' } }
                    }
                }
            });
        }
    }

    // ─── INVENTARIO Y KARDEX ───
    function renderInventory() {
        const invBody = document.getElementById('inventory-tbody');
        const kardexBody = document.getElementById('kardex-tbody');
        if (!invBody || !kardexBody) return;

        invBody.innerHTML = state.products.map(p => {
            const isCrit = p.stock <= p.reorder;
            const status = isCrit
                ? '<span class="status-pill pill-crit">Crítico</span>'
                : '<span class="status-pill pill-ok">Saludable</span>';
            return `
                <tr>
                    <td><code>${escapeHtml(p.sku)}</code></td>
                    <td><strong>${p.emoji} ${escapeHtml(p.name)}</strong></td>
                    <td><span class="status-pill pill-info">${escapeHtml(p.dept)}</span> <small style="color:var(--text-muted);">${escapeHtml(p.attr)}</small></td>
                    <td><strong>${p.stock}</strong> pzs</td>
                    <td>${status}</td>
                    <td>
                        <div style="display:flex;gap:5px;">
                            <button type="button" class="btn btn-success btn-sm" data-kardex-in="${p.id}">+5 Entrada</button>
                            <button type="button" class="btn btn-outline btn-sm" data-kardex-out="${p.id}">-1 Salida</button>
                        </div>
                    </td>
                </tr>
            `;
        }).join('');

        kardexBody.innerHTML = state.kardex.slice(0, 10).map(k => {
            const pill = k.type === 'entrada' ? 'pill-ok' : (k.type === 'salida' ? 'pill-info' : 'pill-crit');
            return `
                <tr>
                    <td>${escapeHtml(k.time)}</td>
                    <td><span class="status-pill ${pill}">${escapeHtml(k.type.toUpperCase())}</span></td>
                    <td>${escapeHtml(k.product)}</td>
                    <td><strong>${k.qty} pzs</strong></td>
                    <td>${escapeHtml(k.reason)}</td>
                </tr>
            `;
        }).join('');
    }

    function buildSpreadsheetXml() {
        const rowsXml = state.products.map(p =>
            `<Row><Cell><Data ss:Type="String">${escapeHtml(p.sku)}</Data></Cell>` +
            `<Cell><Data ss:Type="String">${escapeHtml(p.name)}</Data></Cell>` +
            `<Cell><Data ss:Type="String">${escapeHtml(p.dept)}</Data></Cell>` +
            `<Cell><Data ss:Type="Number">${p.stock}</Data></Cell>` +
            `<Cell><Data ss:Type="Number">${p.price.toFixed(2)}</Data></Cell></Row>`
        ).join('\n      ');
        return `<?xml version="1.0" encoding="UTF-8"?>\n<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">\n  <Worksheet ss:Name="Inventario_DanYMon">\n    <Table>\n      <Row><Cell><Data ss:Type="String">SKU</Data></Cell><Cell><Data ss:Type="String">Producto</Data></Cell><Cell><Data ss:Type="String">Departamento</Data></Cell><Cell><Data ss:Type="String">Stock</Data></Cell><Cell><Data ss:Type="String">Precio</Data></Cell></Row>\n      ${rowsXml}\n    </Table>\n  </Worksheet>\n</Workbook>`;
    }

    // ─── NOTAS DE VENTA ADMIN ───
    function renderVentas() {
        const tbody = document.getElementById('ventas-tbody');
        if (!tbody) return;

        tbody.innerHTML = state.ventas.map((v, idx) => {
            const itemsSummary = v.items.map(it => `${it.qty}x ${escapeHtml(it.name)}`).join(', ');
            const isCanceled = v.delivery === 'cancelado';
            const badge = isCanceled
                ? '<span class="status-pill pill-crit">CANCELADA (Stock reintegrado)</span>'
                : (v.delivery === 'entregado'
                    ? '<span class="status-pill pill-ok">ENTREGADO</span>'
                    : `<span class="status-pill ${v.status === 'pagado' ? 'pill-info' : 'pill-low'}">${escapeHtml(v.status.toUpperCase())} · ${escapeHtml(v.delivery)}</span>`);

            return `
                <tr>
                    <td><code>${escapeHtml(v.folio)}</code><br><small style="color:var(--accent-amber);">PIN: ${escapeHtml(v.pin)}</small></td>
                    <td><strong>${escapeHtml(v.client)}</strong><br><small style="color:var(--text-muted);">${itemsSummary}</small></td>
                    <td><strong>$${v.total.toFixed(2)}</strong><br><small style="color:var(--text-muted);">${escapeHtml(v.payment)}</small></td>
                    <td>${badge}</td>
                    <td>
                        <div style="display:flex;gap:5px;flex-wrap:wrap;">
                            <button type="button" class="btn btn-success btn-sm" data-venta-deliver="${idx}" ${isCanceled || v.delivery === 'entregado' ? 'disabled' : ''}>✓ Entregar</button>
                            <button type="button" class="btn btn-danger btn-sm" data-venta-cancel="${idx}" ${isCanceled ? 'disabled' : ''}>✕ Cancelar (Devolver Stock)</button>
                        </div>
                    </td>
                </tr>
            `;
        }).join('');
    }

    // ─── ENCARGOS ───
    function renderEncargos() {
        const tbody = document.getElementById('encargos-tbody');
        if (!tbody) return;

        tbody.innerHTML = state.encargos.map(e => {
            const saldo = Math.max(0, e.total - e.paid);
            const pct = Math.round((e.paid / e.total) * 100);
            return `
                <tr>
                    <td><code>${escapeHtml(e.id)}</code></td>
                    <td>${escapeHtml(e.client)}<br><small style="color:var(--text-muted);">${escapeHtml(e.phone)}</small></td>
                    <td>${escapeHtml(e.item)}</td>
                    <td>
                        $${e.paid} / $${e.total} (${pct}%)
                        <div style="height:6px;background:var(--border-color);border-radius:99px;overflow:hidden;margin-top:4px;">
                            <div style="height:100%;width:${pct}%;background:var(--accent-green);"></div>
                        </div>
                        <small style="color:var(--text-muted);">Saldo: $${saldo}</small>
                    </td>
                    <td>
                        <button type="button" class="btn btn-primary btn-sm" data-abono="${e.id}" ${saldo === 0 ? 'disabled' : ''}>
                            ${saldo === 0 ? 'Liquidado ✓' : '+ Abonar $100'}
                        </button>
                    </td>
                </tr>
            `;
        }).join('');
    }

    // ─── TOUR GUIADO ───
    function renderTourStep() {
        const step = TOUR_STEPS[state.tourStep];
        if (!step) return;

        document.getElementById('tour-step-pill').textContent = `Paso ${state.tourStep + 1} de ${TOUR_STEPS.length}`;
        document.getElementById('tour-step-title').textContent = step.title;
        document.getElementById('tour-step-desc').textContent = step.desc;

        const dots = document.getElementById('tour-dots');
        dots.innerHTML = TOUR_STEPS.map((_, i) =>
            `<button type="button" class="tour-dot ${i === state.tourStep ? 'active' : ''}" data-tour-goto="${i}" aria-label="Ir al paso ${i + 1}"></button>`
        ).join('');

        if (state.role !== step.role) setRole(step.role);
        if (state.viewport !== step.viewport) setViewport(step.viewport);
        setView(step.view);
    }

    // ─── CHRONOSKIN PARTÍCULAS ───
    let particleAnimId = null;
    function startParticles(skin) {
        const canvas = document.getElementById('demo-particles');
        if (!canvas) return;
        if (particleAnimId) {
            cancelAnimationFrame(particleAnimId);
            particleAnimId = null;
        }
        const ctx = canvas.getContext('2d');
        if (!ctx) return;

        if (skin === 'estandar') {
            ctx.clearRect(0, 0, canvas.width, canvas.height);
            return;
        }

        const resize = () => {
            canvas.width = canvas.parentElement.clientWidth;
            canvas.height = canvas.parentElement.clientHeight;
        };
        resize();

        const color = skin === 'muertos' ? 'rgba(245, 158, 11, 0.45)' : 'rgba(224, 242, 254, 0.55)';
        const dots = Array.from({ length: 24 }, () => ({
            x: Math.random() * canvas.width,
            y: Math.random() * canvas.height,
            r: 1.5 + Math.random() * 2.5,
            vy: 0.35 + Math.random() * 0.7,
            vx: (Math.random() - 0.5) * 0.4
        }));

        const loop = () => {
            ctx.clearRect(0, 0, canvas.width, canvas.height);
            ctx.fillStyle = color;
            for (const d of dots) {
                d.y += d.vy;
                d.x += d.vx;
                if (d.y > canvas.height) { d.y = -4; d.x = Math.random() * canvas.width; }
                ctx.beginPath();
                ctx.arc(d.x, d.y, d.r, 0, Math.PI * 2);
                ctx.fill();
            }
            particleAnimId = requestAnimationFrame(loop);
        };
        loop();
    }

    function openAdminSheet() {
        if (state.role !== 'admin') {
            showToast('🔒 El Admin Launcher táctil solo está disponible con rol Admin.');
            return;
        }
        document.getElementById('admin-sheet-backdrop').classList.add('open');
    }

    function closeAdminSheet() {
        document.getElementById('admin-sheet-backdrop').classList.remove('open');
    }

    // ─── EVENTOS E INICIALIZACIÓN ───
    document.addEventListener('DOMContentLoaded', () => {
        if (window.lucide) window.lucide.createIcons();

        document.querySelectorAll('[data-view]').forEach(btn => {
            btn.addEventListener('click', () => setView(btn.dataset.view));
        });

        document.querySelectorAll('[data-role]').forEach(btn => {
            btn.addEventListener('click', () => setRole(btn.dataset.role));
        });

        document.querySelectorAll('[data-viewport]').forEach(btn => {
            btn.addEventListener('click', () => {
                setViewport(btn.dataset.viewport);
                showToast(state.viewport === 'mobile'
                    ? '📱 Perfil CSSM activado: Bottom Nav + Admin Launcher táctil'
                    : '🖥️ Perfil CSSP Escritorio activado');
            });
        });

        const themeBtn = document.getElementById('btn-theme-mode');
        themeBtn.addEventListener('click', () => {
            const isDark = document.body.classList.toggle('theme-dark');
            themeBtn.textContent = isDark ? '☀️ Claro' : '🌙 Oscuro';
            logEvent('user', 'THEME_TOGGLE', `Tema cambiado a ${isDark ? 'Oscuro' : 'Claro'}`);
        });

        document.getElementById('chronoskin-select').addEventListener('change', e => {
            const skin = e.target.value;
            const frame = document.getElementById('app-frame');
            frame.classList.remove('skin-muertos', 'skin-navidad');
            if (skin !== 'estandar') frame.classList.add(`skin-${skin}`);
            startParticles(skin);
            logEvent('admin', 'CHRONOSKIN_UPDATE', `Skin visual actualizado a: ${skin}`);
            showToast(`🎨 ChronoSkin aplicado: ${skin}`);
        });

        const banner = document.getElementById('guided-tour-banner');
        document.getElementById('btn-toggle-tour').addEventListener('click', () => {
            state.tourOpen = !state.tourOpen;
            banner.classList.toggle('hidden', !state.tourOpen);
        });
        document.getElementById('btn-tour-prev').addEventListener('click', () => {
            state.tourStep = (state.tourStep - 1 + TOUR_STEPS.length) % TOUR_STEPS.length;
            renderTourStep();
        });
        document.getElementById('btn-tour-next').addEventListener('click', () => {
            state.tourStep = (state.tourStep + 1) % TOUR_STEPS.length;
            renderTourStep();
        });
        document.getElementById('tour-dots').addEventListener('click', e => {
            const idx = e.target.dataset.tourGoto;
            if (idx !== undefined) {
                state.tourStep = Number(idx);
                renderTourStep();
            }
        });

        // Formulario adaptativo Alta de Producto
        const deptSelect = document.getElementById('new-prod-dept');
        const attrLabel = document.getElementById('new-prod-attr-label');
        const attrInput = document.getElementById('new-prod-attr');
        deptSelect.addEventListener('change', () => {
            if (deptSelect.value === 'papeleria') {
                attrLabel.textContent = 'Regla Mayoreo / Margen';
                attrInput.value = 'Mayoreo: 6+ pzs (-10%)';
            } else if (deptSelect.value === 'juguetes') {
                attrLabel.textContent = 'Edad Recomendada / Apartado';
                attrInput.value = 'Edad: 5+ años · Apartado OK';
            } else {
                attrLabel.textContent = 'Congelador y Piezas/Caja';
                attrInput.value = 'Congelador #3 · 20 pzs/caja';
            }
        });

        document.getElementById('form-add-product').addEventListener('submit', e => {
            e.preventDefault();
            const dept = deptSelect.value;
            const name = document.getElementById('new-prod-name').value.trim();
            const price = Math.max(1, Number(document.getElementById('new-prod-price').value) || 50);
            const stock = Math.max(1, Number(document.getElementById('new-prod-stock').value) || 10);
            const attr = attrInput.value.trim() || 'Estándar';
            if (!name) return;

            const prefix = dept === 'papeleria' ? 'PAP' : (dept === 'juguetes' ? 'JUG' : 'HEL');
            const emoji = dept === 'papeleria' ? '📐' : (dept === 'juguetes' ? '🎮' : '🍨');
            const sku = `${prefix}-${100 + state.nextId}`;

            state.products.unshift({
                id: state.nextId++,
                sku,
                name,
                dept,
                attr,
                emoji,
                price,
                oldPrice: 0,
                stock,
                reorder: 8
            });
            state.kardex.unshift({
                time: new Date().toTimeString().slice(0, 8),
                type: 'entrada',
                product: name,
                qty: stock,
                reason: `Alta manual en depto. ${dept}`
            });

            document.getElementById('new-prod-name').value = '';
            renderInventory();
            renderCatalog();
            renderDashboard();
            showToast(`✅ Producto ${sku} dado de alta en ${dept} y registrado en Kardex.`);
            logEvent('admin', 'PRODUCT_CREATED', `Alta ${sku} (${name}) con ${stock} pzs`);
        });

        // Exportar XML Excel
        document.getElementById('btn-sim-xlsx').addEventListener('click', () => {
            const card = document.getElementById('xlsx-preview-card');
            card.style.display = card.style.display === 'none' ? 'block' : 'none';
            document.getElementById('xlsx-xml-preview').textContent = buildSpreadsheetXml();
            logEvent('admin', 'XLSX_PREVIEW', 'Generación de libro XML OpenSpreadsheet simulada');
        });
        document.getElementById('btn-download-xls').addEventListener('click', () => {
            const blob = new Blob([buildSpreadsheetXml()], { type: 'application/vnd.ms-excel;charset=utf-8' });
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = 'DanYMon_Inventario_Demo.xls';
            a.click();
            URL.revokeObjectURL(url);
            showToast('⬇ Descargado DanYMon_Inventario_Demo.xls (datos ficticios).');
        });

        // Filtros catálogo
        document.getElementById('dept-tabs').addEventListener('click', e => {
            if (!e.target.dataset.dept) return;
            state.activeDept = e.target.dataset.dept;
            document.querySelectorAll('.dept-tab').forEach(t => t.classList.remove('active'));
            e.target.classList.add('active');
            renderCatalog();
        });

        document.getElementById('global-search').addEventListener('input', e => {
            state.searchQuery = e.target.value;
            if (state.activeView !== 'catalogo') setView('catalogo');
            renderCatalog();
        });

        document.getElementById('btn-toggle-reorder').addEventListener('click', () => {
            if (state.role !== 'admin') return;
            state.reorderMode = !state.reorderMode;
            renderCatalog();
            showToast(state.reorderMode ? '↕️ Modo reordenar vitrina activo (simulación Drag & Drop)' : 'Orden guardado en sesión demo');
        });

        document.getElementById('btn-open-cart').addEventListener('click', () => setView('checkout'));

        document.getElementById('products-grid').addEventListener('click', e => {
            const addBtn = e.target.closest('[data-add-cart]');
            const upBtn = e.target.closest('[data-move-up]');
            const downBtn = e.target.closest('[data-move-down]');
            const addId = addBtn ? addBtn.dataset.addCart : null;
            const upId = upBtn ? upBtn.dataset.moveUp : null;
            const downId = downBtn ? downBtn.dataset.moveDown : null;
            if (addId) addToCart(Number(addId));
            if (upId || downId) {
                const id = Number(upId || downId);
                const idx = state.products.findIndex(p => p.id === id);
                const swapIdx = upId ? idx - 1 : idx + 1;
                if (idx >= 0 && swapIdx >= 0 && swapIdx < state.products.length) {
                    [state.products[idx], state.products[swapIdx]] = [state.products[swapIdx], state.products[idx]];
                    renderCatalog();
                    logEvent('admin', 'DROP_ORDER', `Reordenamiento de producto ID ${id}`);
                }
            }
        });

        document.getElementById('cart-items-list').addEventListener('click', e => {
            const incBtn = e.target.closest('[data-cart-inc]');
            const decBtn = e.target.closest('[data-cart-dec]');
            const inc = incBtn ? incBtn.dataset.cartInc : null;
            const dec = decBtn ? decBtn.dataset.cartDec : null;
            if (inc) {
                const item = state.cart.find(c => c.productId === Number(inc));
                const prod = state.products.find(p => p.id === Number(inc));
                if (item && prod && item.qty < prod.stock) item.qty++;
                renderCart();
            } else if (dec) {
                const idx = state.cart.findIndex(c => c.productId === Number(dec));
                if (idx >= 0) {
                    state.cart[idx].qty--;
                    if (state.cart[idx].qty <= 0) state.cart.splice(idx, 1);
                    renderCart();
                }
            }
        });

        document.getElementById('btn-apply-coupon').addEventListener('click', () => {
            const code = document.getElementById('chk-coupon').value.trim().toUpperCase();
            if (code === 'DEMO20') {
                state.couponDiscountRate = 0.20;
                state.couponCode = code;
                showToast('🎟️ Cupón DEMO20 aplicado (-20%). Validado contra abuso de alias.');
                logEvent('user', 'COUPON_APPLIED', 'Cupón DEMO20 validado correctamente');
            } else {
                state.couponDiscountRate = 0;
                state.couponCode = '';
                showToast('Cupón de prueba inválido. Usa: DEMO20');
            }
            renderCart();
        });

        document.getElementById('btn-confirm-order').addEventListener('click', () => {
            if (state.cart.length === 0) {
                showToast('Agrega al menos un producto al carrito primero.');
                return;
            }
            const name = document.getElementById('chk-name').value.trim() || 'Cliente Demo';
            const payment = document.getElementById('chk-payment').value;
            const folio = `#DNY-DEMO-${Math.floor(1000 + Math.random() * 9000)}`;
            const pin = String(Math.floor(1000 + Math.random() * 9000));
            const totalText = document.getElementById('cart-total').textContent;

            let numericTotal = 0;
            const soldItems = [];
            state.cart.forEach(item => {
                const p = state.products.find(prod => prod.id === item.productId);
                if (p) {
                    p.stock = Math.max(0, p.stock - item.qty);
                    numericTotal += p.price * item.qty;
                    soldItems.push({ productId: p.id, qty: item.qty, name: p.name });
                    state.kardex.unshift({
                        time: new Date().toTimeString().slice(0, 8),
                        type: 'salida',
                        product: p.name,
                        qty: item.qty,
                        reason: `Checkout ${folio}`
                    });
                }
            });
            const finalAmount = Math.round(numericTotal * (1 - state.couponDiscountRate));
            state.salesSeries[6] += finalAmount;
            state.ventas.unshift({
                folio,
                pin,
                client: name,
                payment,
                total: finalAmount,
                status: payment === 'Pago en Mostrador' ? 'pendiente' : 'pagado',
                delivery: 'pendiente_recoleccion',
                stockReturned: false,
                items: soldItems
            });

            document.getElementById('receipt-box').style.display = 'block';
            document.getElementById('receipt-folio').textContent = folio;
            document.getElementById('receipt-pin').textContent = pin;
            document.getElementById('receipt-summary').textContent =
                `Cliente: ${name} · Método: ${payment} · Total: ${totalText} · Entrega en sucursal.`;
            document.getElementById('receipt-qr').innerHTML = generateQrSvg(`${folio}-${pin}`);

            state.cart = [];
            renderCart();
            renderCatalog();
            renderInventory();
            renderVentas();
            showToast(`✅ Nota ${folio} generada y visible en Notas de Venta Admin.`);
            logEvent('user', 'CHECKOUT_SUCCESS', `Nota ${folio} generada (${payment})`, true);
        });

        // Notas de Venta Admin (Entregar / Cancelar con Devolución Atómica)
        document.getElementById('ventas-tbody').addEventListener('click', e => {
            const delIdx = e.target.dataset.ventaDeliver;
            const canIdx = e.target.dataset.ventaCancel;
            if (delIdx !== undefined) {
                const v = state.ventas[Number(delIdx)];
                if (!v) return;
                v.status = 'pagado';
                v.delivery = 'entregado';
                renderVentas();
                showToast(`✅ Nota ${v.folio} marcada como pagada y entregada.`);
                logEvent('admin', 'VENTA_ENTREGADA', `Nota ${v.folio} entregada en mostrador`);
            } else if (canIdx !== undefined) {
                const v = state.ventas[Number(canIdx)];
                if (!v || v.stockReturned) return;
                v.status = 'reembolsado';
                v.delivery = 'cancelado';
                v.stockReturned = true;
                v.items.forEach(item => {
                    const p = state.products.find(prod => prod.id === item.productId);
                    if (p) {
                        p.stock += item.qty;
                        state.kardex.unshift({
                            time: new Date().toTimeString().slice(0, 8),
                            type: 'entrada',
                            product: p.name,
                            qty: item.qty,
                            reason: `Devolución atómica por cancelación ${v.folio}`
                        });
                    }
                });
                renderVentas();
                renderInventory();
                renderCatalog();
                renderDashboard();
                showToast(`🔄 ${v.folio} cancelada: stock devuelto automáticamente al Inventario y Kardex.`);
                logEvent('admin', 'VENTA_CANCELADA_ROLLBACK', `Stock reintegrado para ${v.folio}`);
            }
        });

        // Inventario ajustes rápidos
        document.getElementById('inventory-tbody').addEventListener('click', e => {
            const inId = e.target.dataset.kardexIn;
            const outId = e.target.dataset.kardexOut;
            if (!inId && !outId) return;
            const prod = state.products.find(p => p.id === Number(inId || outId));
            if (!prod) return;

            if (inId) {
                prod.stock += 5;
                state.kardex.unshift({ time: new Date().toTimeString().slice(0, 8), type: 'entrada', product: prod.name, qty: 5, reason: 'Reabastecimiento manual demo' });
                logEvent('admin', 'KARDEX_IN', `+5 pzs a ${prod.sku}`);
            } else if (prod.stock > 0) {
                prod.stock -= 1;
                state.kardex.unshift({ time: new Date().toTimeString().slice(0, 8), type: 'salida', product: prod.name, qty: 1, reason: 'Ajuste transaccional FOR UPDATE (simulado)' });
                logEvent('admin', 'KARDEX_OUT', `-1 pza a ${prod.sku}`);
            }
            renderInventory();
            renderCatalog();
        });

        // Operación: Normalización canónica + Cron + Abonos
        document.getElementById('btn-test-canonical').addEventListener('click', () => {
            const raw = document.getElementById('alias-test-input').value.trim().toLowerCase();
            const parts = raw.split('@');
            let normalized = raw;
            if (parts.length === 2 && (parts[1] === 'gmail.com' || parts[1] === 'googlemail.com')) {
                const local = parts[0].split('+')[0].replace(/\./g, '');
                normalized = `${local}@gmail.com`;
            }
            document.getElementById('alias-test-output').textContent = `Correo canónico antifraude → ${normalized}`;
            logEvent('admin', 'CANONICAL_CHECK', `Normalización ejecutada: ${normalized}`);
        });

        document.getElementById('btn-run-cron').addEventListener('click', () => {
            const out = document.getElementById('cron-output');
            const pendientes = state.encargos.filter(e => e.total - e.paid > 0);
            out.style.display = 'block';
            out.textContent = JSON.stringify({
                exito: true,
                modo: 'simulacion_portafolio',
                ventana_horaria: '09:00:00 - 10:00:00',
                total_candidatos: pendientes.length,
                notificados_demo: pendientes.map(p => ({ folio: p.id, saldo: p.total - p.paid }))
            }, null, 2);
            logEvent('admin', 'CRON_SIMULATED', `Simulación cron_recordatorios (${pendientes.length} candidatos)`);
        });

        document.getElementById('encargos-tbody').addEventListener('click', e => {
            const id = e.target.dataset.abono;
            if (!id) return;
            const enc = state.encargos.find(x => x.id === id);
            if (!enc) return;
            enc.paid = Math.min(enc.total, enc.paid + 100);
            renderEncargos();
            showToast(`💵 Abono demo de $100 registrado en ${enc.id}`);
            logEvent('admin', 'ABONO_REGISTRADO', `Abono $100 en ${enc.id}`, true);
        });

        // Auto-Failover Simulator
        document.getElementById('btn-toggle-failover').addEventListener('click', () => {
            state.cloudOnline = !state.cloudOnline;
            const cloudNode = document.getElementById('node-cloud');
            const localNode = document.getElementById('node-local');
            const cloudTxt = document.getElementById('cloud-status-txt');
            const localTxt = document.getElementById('local-status-txt');
            const btn = document.getElementById('btn-toggle-failover');

            if (state.cloudOnline) {
                cloudNode.className = 'topo-node active-node';
                localNode.className = 'topo-node';
                cloudTxt.style.color = 'var(--accent-green)';
                cloudTxt.textContent = '● Conectado (TLS/SSL · 42 ms)';
                localTxt.style.color = 'var(--text-muted)';
                localTxt.textContent = '○ En espera (Standby < 4s)';
                btn.textContent = '⚡ Simular Caída de Nube';
                logEvent('admin', 'FAILOVER_RESTORE', 'Conexión primaria TiDB Cloud restablecida');
                showToast('☁️ Conexión primaria TiDB Cloud restaurada.');
            } else {
                cloudNode.className = 'topo-node down-node';
                localNode.className = 'topo-node active-node';
                cloudTxt.style.color = 'var(--accent-red)';
                cloudTxt.textContent = '✕ Timeout (> 4s) — Desconectado';
                localTxt.style.color = 'var(--accent-green)';
                localTxt.textContent = '● ACTIVO (Auto-Failover en 1.8s · Cero errores 500)';
                btn.textContent = '☁️ Restaurar Nube TiDB';
                logEvent('admin', 'AUTO_FAILOVER_TRIGGERED', 'Conmutación transparente a nodo local MySQL completada en 1.8s');
                showToast('🔄 Auto-Failover activado: operando sin caídas en nodo local.');
            }
        });

        // Visor de código PHP sanitizado
        const phpViewer = document.getElementById('php-code-viewer');
        if (phpViewer) {
            phpViewer.textContent = PHP_SAMPLES.failover;
            document.getElementById('code-tabs').addEventListener('click', e => {
                const key = e.target.dataset.sample;
                if (!key || !PHP_SAMPLES[key]) return;
                document.querySelectorAll('.code-tab-btn').forEach(b => b.classList.remove('active'));
                e.target.classList.add('active');
                phpViewer.textContent = PHP_SAMPLES[key];
            });
        }

        // Admin Launcher Móvil
        document.getElementById('btn-mobile-admin-sheet').addEventListener('click', openAdminSheet);
        document.getElementById('btn-close-sheet').addEventListener('click', closeAdminSheet);
        document.getElementById('admin-sheet-backdrop').addEventListener('click', e => {
            if (e.target.id === 'admin-sheet-backdrop') closeAdminSheet();
        });
        document.querySelectorAll('[data-sheet-view]').forEach(btn => {
            btn.addEventListener('click', () => setView(btn.dataset.sheetView));
        });

        // Inicialización
        renderCatalog();
        renderCart();
        renderInventory();
        renderVentas();
        renderEncargos();
        renderTourStep();
        logEvent('admin', 'SANDBOX_BOOT', 'Tour ERP Interactivo (8 pasos) inicializado sin credenciales ni BD real', true);
    });
})();
