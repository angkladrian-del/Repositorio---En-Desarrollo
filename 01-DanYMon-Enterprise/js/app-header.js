/**
 * app-header.js - Controlador modular Enterprise para cabecera, sidebar y Buscador Global Omnicanal.
 * Incluye GoblaSearch: motor de búsqueda en tiempo real en toda la página y en la base de datos
 * con control estricto de roles y privilegios (Superusuario/Root, Administrador, Cliente y Visitante).
 */

(function () {
    // Si ya fue inicializado, solo refrescar íconos si es necesario y salir
    if (window.__stockmasterHeaderLoaded) {
        if (typeof lucide !== 'undefined') {
            lucide.createIcons();
        }
        return;
    }

    window.__stockmasterHeaderLoaded = true;
    window.__stockmasterHeaderInitialized = true;

    // Determinar la ruta base hacia la raíz de StockMaster POS
    function obtenerRutaBase() {
        if (typeof window.STOCKMASTER_BASE_PATH === 'string') {
            return window.STOCKMASTER_BASE_PATH;
        }
        const contenedor = document.getElementById('contenedor-buscador-global');
        if (contenedor && contenedor.dataset.rutaBase) {
            return contenedor.dataset.rutaBase;
        }
        // Fallback por detección de ruta en pathname
        const path = window.location.pathname.toLowerCase();
        if (path.includes('/inventario/') || path.includes('/menulateral/') || path.includes('/accounts/') || path.includes('/auth/') || path.includes('/frame/')) {
            return '../';
        }
        return '';
    }

    let abortControllerBusqueda = null;
    let indiceSeleccionado = -1;
    let datosBusquedaCache = null;
    let filtroActivoActual = 'todos';

    /**
     * Resalta visualmente las coincidencias del término buscado dentro de un texto
     */
    function resaltarTexto(texto, query) {
        if (!query || !texto) return texto || '';
        const regex = new RegExp(`(${query.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')})`, 'gi');
        return texto.replace(regex, '<span class="search-highlight">$1</span>');
    }

    /**
     * Filtra y resalta elementos directamente en el DOM de la página activa
     */
    function filtrarDOMPaginaActual(query) {
        const qNorm = (query || '').trim().toLowerCase();

        // 1. Tarjetas de catálogo y productos en la página actual
        const tarjetas = document.querySelectorAll('.card-deslizante, .card:not(.card-categoria), #contenedor-productos > .card, #grid-promociones > .card');
        if (tarjetas.length > 0) {
            tarjetas.forEach(tarjeta => {
                if (!qNorm) {
                    tarjeta.classList.remove('busqueda-coincide', 'busqueda-oculta');
                    tarjeta.style.display = '';
                    return;
                }
                const textoTarjeta = tarjeta.innerText.toLowerCase();
                if (textoTarjeta.includes(qNorm)) {
                    tarjeta.classList.add('busqueda-coincide');
                    tarjeta.classList.remove('busqueda-oculta');
                    tarjeta.style.display = '';
                } else {
                    tarjeta.classList.remove('busqueda-coincide');
                    tarjeta.classList.add('busqueda-oculta');
                }
            });
        }

        // 2. Si estamos en una tabla de inventario o altas con buscador interno, sincronizar si existe
        const inputFiltroLocal = document.getElementById('filtroTexto');
        if (inputFiltroLocal && typeof window.filtrarProductos === 'function') {
            if (inputFiltroLocal.value !== query) {
                inputFiltroLocal.value = query;
                window.filtrarProductos();
            }
        }
    }

    /**
     * Renderiza el contenido del panel desplegable de GoblaSearch según los datos y filtro activo
     */
    function renderizarResultados(datos, query) {
        const dropdown = document.getElementById('dropdown-resultados-busqueda');
        if (!dropdown) return;

        datosBusquedaCache = datos;
        indiceSeleccionado = -1;

        const rutaBase = obtenerRutaBase();
        const rol = datos.rol || 'visitante';
        const limites = datos.limites || {};
        const qSafe = query || '';

        // Contar elementos según categoría
        const numProds = (datos.productos || []).length;
        const numMods = (datos.modulos || []).length;
        const numClients = (datos.clientes || []).length;
        const totalItems = numProds + numMods + numClients;

        // Si no hay resultados de ningún tipo
        if (totalItems === 0) {
            const sugerencias = ['Paleta', 'Cuaderno', 'Pluma', 'Helados', 'Juguetes'];
            if (limites.puede_gestionar_inventario) {
                sugerencias.push('Inventario', 'Kardex', 'Proveedores');
            }
            if (limites.puede_ver_respaldos) {
                sugerencias.push('Respaldos', 'Administradores');
            }

            dropdown.innerHTML = `
                <div class="search-empty-state">
                    <div class="search-empty-icon">🔍</div>
                    <div class="search-empty-title">No encontramos resultados para "<strong>${escapeHtml(qSafe)}</strong>"</div>
                    <div style="font-size: 11.5px; color: var(--color-texto-suave);">Sugerencias rápidas para buscar en StockMaster POS:</div>
                    <div class="search-suggestions-tags">
                        ${sugerencias.map(s => `<button type="button" class="search-tag-chip" data-gobla-search="${escapeHtml(s)}">${escapeHtml(s)}</button>`).join('')}
                    </div>
                </div>
                <div class="search-footer-bar">
                    <span style="margin-left: auto; font-weight: 600;">0 coincidencias</span>
                </div>
            `;
            dropdown.classList.add('active');
            dropdown.style.display = 'flex';
            if (typeof lucide !== 'undefined') lucide.createIcons();
            return;
        }

        // Determinar etiquetas según nivel de cuenta (para visitantes y estándar dice Categorías)
        const esUsuarioPublico = (rol === 'visitante' || rol === 'cliente' || rol === 'standar');
        const etiquetaCategoriaTab = esUsuarioPublico ? '📁 Categorías' : '📁 Categorías';

        // Construcción de la cabecera con Pestañas de Filtro (SIN BADGE DE ROL)
        let htmlTabs = `
            <button type="button" class="search-tab-btn ${filtroActivoActual === 'todos' ? 'active' : ''}" data-filtro="todos">
                Todos (${totalItems})
            </button>
            <button type="button" class="search-tab-btn ${filtroActivoActual === 'productos' ? 'active' : ''}" data-filtro="productos">
                🛍️ Productos (${numProds})
            </button>
        `;

        if (numMods > 0) {
            htmlTabs += `
                <button type="button" class="search-tab-btn ${filtroActivoActual === 'modulos' ? 'active' : ''}" data-filtro="modulos">
                    ${etiquetaCategoriaTab} (${numMods})
                </button>
            `;
        }

        if (limites.puede_ver_clientes && numClients > 0) {
            htmlTabs += `
                <button type="button" class="search-tab-btn ${filtroActivoActual === 'clientes' ? 'active' : ''}" data-filtro="clientes">
                    👥 Clientes / Encargos (${numClients})
                </button>
            `;
        }

        let htmlHeader = `
            <div class="search-header-bar">
                <div class="search-filter-tabs">
                    ${htmlTabs}
                </div>
            </div>
        `;

        // Construcción del cuerpo de resultados
        let htmlBody = `<div class="search-results-body" role="listbox">`;

        // 1. Sección de Productos
        if ((filtroActivoActual === 'todos' || filtroActivoActual === 'productos') && numProds > 0) {
            htmlBody += `
                <div class="search-section-label">
                    <span>🛍️ Productos y Artículos</span>
                    <span style="font-size: 10px; opacity: 0.8;">${numProds} encontrado${numProds !== 1 ? 's' : ''}</span>
                </div>
            `;

            datos.productos.forEach(prod => {
                const urlDestino = rutaBase + prod.enlace_publico;
                const urlAdmin = prod.enlace_admin ? rutaBase + prod.enlace_admin : '';
                const nombreResaltado = resaltarTexto(escapeHtml(prod.nombre), qSafe);
                const precioFormatted = Number(prod.precio || 0).toFixed(2);
                const rutaImg = prod.imagen && prod.imagen.startsWith('http') ? prod.imagen : rutaBase + prod.imagen;

                // Insignias de existencias según permisos de cuenta
                let badgeStock = '';
                if (limites.puede_ver_stock_exacto) {
                    const st = Number(prod.stock || 0);
                    if (st <= 0) {
                        badgeStock = `<span class="search-badge-pill pill-stock-agotado">Agotado (0 pzs)</span>`;
                    } else if (st <= (prod.punto_reorden || 5)) {
                        badgeStock = `<span class="search-badge-pill pill-stock-bajo">⚠️ Solo ${st} pzs</span>`;
                    } else {
                        badgeStock = `<span class="search-badge-pill pill-stock-ok">✓ Stock: ${st} pzs</span>`;
                    }
                } else {
                    badgeStock = prod.disponible 
                        ? `<span class="search-badge-pill pill-stock-ok">Disponible</span>`
                        : `<span class="search-badge-pill pill-stock-agotado">Agotado</span>`;
                }

                // Insignia de SKU para Admin/Root
                let badgeSku = '';
                if (limites.puede_ver_sku && prod.sku) {
                    badgeSku = `<span class="search-badge-pill pill-sku">SKU: ${escapeHtml(prod.sku)}</span>`;
                }

                // Datos confidenciales de costos para Root
                let badgeRootCosto = '';
                if (limites.puede_ver_costos && typeof prod.costo !== 'undefined') {
                    const costoFmt = Number(prod.costo || 0).toFixed(2);
                    const gananciaFmt = Number(prod.ganancia_unitaria || 0).toFixed(2);
                    badgeRootCosto = `<span class="search-badge-pill pill-root-costo" title="Confidencial Root">Costo: $${costoFmt} | Gan: +$${gananciaFmt}</span>`;
                }

                // Botón de acción administrativa si es Admin o Root
                let btnAdminAccion = '';
                if (limites.puede_gestionar_inventario && urlAdmin) {
                    btnAdminAccion = `
                        <a href="${urlAdmin}" class="search-quick-btn" title="Editar en inventario" data-stop-prop="1">
                            ⚙️ Editar
                        </a>
                    `;
                }

                htmlBody += `
                    <div class="search-item-row" data-url="${urlDestino}" role="option" tabindex="0">
                        <div class="search-item-thumb">
                            <img src="${rutaImg}" alt="${escapeHtml(prod.nombre)}" data-fallback-img="${rutaBase}icon/cuaderno.svg">
                        </div>
                        <div class="search-item-info">
                            <div class="search-item-title">${nombreResaltado}</div>
                            <div class="search-item-meta">
                                <span class="search-badge-pill pill-depto">${escapeHtml(prod.categoria || prod.departamento || 'General')}</span>
                                ${badgeSku}
                                ${badgeStock}
                                ${badgeRootCosto}
                            </div>
                        </div>
                        <div class="search-price-pill">$${precioFormatted} <span style="font-size: 10px; font-weight: normal; color: inherit;">MXN</span></div>
                        <div class="search-item-actions">
                            ${btnAdminAccion}
                        </div>
                    </div>
                `;
            });
        }

        // 2. Sección de Categorías (antes llamada Módulos)
        if ((filtroActivoActual === 'todos' || filtroActivoActual === 'modulos') && numMods > 0) {
            const tituloSeccionMods = esUsuarioPublico ? '📁 Categorías' : '📁 Categorías y Gestión';
            htmlBody += `
                <div class="search-section-label" style="margin-top: 6px;">
                    <span>${tituloSeccionMods}</span>
                    <span style="font-size: 10px; opacity: 0.8;">${numMods} coincidencia${numMods !== 1 ? 's' : ''}</span>
                </div>
            `;

            datos.modulos.forEach(mod => {
                const urlDestino = rutaBase + mod.ruta;
                const tituloResaltado = resaltarTexto(escapeHtml(mod.titulo), qSafe);
                const descResaltada = resaltarTexto(escapeHtml(mod.descripcion), qSafe);
                const badgeText = esUsuarioPublico ? 'Categoría' : escapeHtml(mod.categoria || 'Categoría');

                htmlBody += `
                    <div class="search-item-row" data-url="${urlDestino}" role="option" tabindex="0">
                        <div class="search-item-thumb" style="background: rgba(17, 63, 111, 0.08);">
                            <i data-lucide="${escapeHtml(mod.icono || 'folder')}" style="width: 18px; height: 18px; color: var(--accent);"></i>
                        </div>
                        <div class="search-item-info">
                            <div class="search-item-title">${tituloResaltado}</div>
                            <div class="search-item-meta">
                                <span class="search-badge-pill pill-depto">${badgeText}</span>
                                <span style="font-size: 11px; color: var(--color-texto-suave);">${descResaltada}</span>
                            </div>
                        </div>
                        <div class="search-item-actions">
                            <span class="search-quick-btn" style="pointer-events: none;">Ver →</span>
                        </div>
                    </div>
                `;
            });
        }

        // 3. Sección de Clientes y Encargos (Exclusivo Administradores y Root)
        if ((filtroActivoActual === 'todos' || filtroActivoActual === 'clientes') && limites.puede_ver_clientes && numClients > 0) {
            htmlBody += `
                <div class="search-section-label" style="margin-top: 6px;">
                    <span>👥 Directorio y Cuentas</span>
                    <span style="font-size: 10px; opacity: 0.8;">${numClients} coincidencia${numClients !== 1 ? 's' : ''}</span>
                </div>
            `;

            datos.clientes.forEach(cl => {
                const urlDestino = rutaBase + cl.enlace;
                const nombreResaltado = resaltarTexto(escapeHtml(cl.nombre), qSafe);
                const detalleResaltado = resaltarTexto(escapeHtml(cl.detalle), qSafe);

                htmlBody += `
                    <div class="search-item-row" data-url="${urlDestino}" role="option" tabindex="0">
                        <div class="search-item-thumb" style="background: rgba(16, 185, 129, 0.08);">
                            <i data-lucide="${escapeHtml(cl.icono || 'user')}" style="width: 18px; height: 18px; color: #10b981;"></i>
                        </div>
                        <div class="search-item-info">
                            <div class="search-item-title">${nombreResaltado}</div>
                            <div class="search-item-meta">
                                <span class="search-badge-pill pill-stock-ok">${escapeHtml(cl.badge || 'Registro')}</span>
                                <span style="font-size: 11px; color: var(--color-texto-suave);">${detalleResaltado}</span>
                            </div>
                        </div>
                        <div class="search-item-actions">
                            <span class="search-quick-btn" style="pointer-events: none;">Ver →</span>
                        </div>
                    </div>
                `;
            });
        }

        htmlBody += `</div>`;

        // Pie del desplegable limpio sin atajos de teclado (Esc eliminado)
        const htmlFooter = `
            <div class="search-footer-bar">
                <span style="margin-left: auto; font-weight: 600;">${totalItems} resultado${totalItems !== 1 ? 's' : ''}</span>
            </div>
        `;

        dropdown.innerHTML = htmlHeader + htmlBody + htmlFooter;
        dropdown.classList.add('active');
        dropdown.style.display = 'flex';

        // Escuchadores para pestañas de filtro interno
        dropdown.querySelectorAll('.search-tab-btn').forEach(tabBtn => {
            tabBtn.addEventListener('click', function (ev) {
                ev.stopPropagation();
                filtroActivoActual = this.dataset.filtro;
                renderizarResultados(datosBusquedaCache, query);
            });
        });

        // Escuchadores de clic en cada fila de resultado
        dropdown.querySelectorAll('.search-item-row').forEach(row => {
            row.addEventListener('click', function () {
                const url = this.dataset.url;
                if (url) {
                    window.location.href = url;
                }
            });
        });

        // Inicializar íconos Lucide inyectados
        if (typeof lucide !== 'undefined') {
            lucide.createIcons();
        }
    }

    /**
     * Función auxiliar para escapar texto HTML
     */
    function escapeHtml(texto) {
        if (!texto) return '';
        return String(texto)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    /**
     * Cierra el panel de búsqueda y limpia selecciones
     */
    function cerrarDropdownBusqueda() {
        const dropdown = document.getElementById('dropdown-resultados-busqueda');
        if (dropdown) {
            dropdown.classList.remove('active');
            dropdown.style.display = 'none';
        }
        indiceSeleccionado = -1;
    }

    /**
     * GoblaSearch - Función global requerida para el buscador omnicanal
     * Puede invocarse directamente por código: window.GoblaSearch("Paleta")
     * 
     * @param {string} termino - Cadena de búsqueda
     * @param {object} opciones - Opciones adicionales { filtro, autoNavegar }
     */
    window.GoblaSearch = function (termino, opciones = {}) {
        const input = document.getElementById('input-busqueda-global');
        const btnClear = document.getElementById('btn-limpiar-busqueda');
        const dropdown = document.getElementById('dropdown-resultados-busqueda');

        const query = (typeof termino === 'string' ? termino : (input ? input.value : '')).trim();

        // Sincronizar input si la invocación fue externa
        if (input && input.value !== query) {
            input.value = query;
        }

        // Mostrar u ocultar botón de limpieza rápida
        if (btnClear) {
            btnClear.style.display = query.length > 0 ? 'flex' : 'none';
        }

        // 1. Filtrar en vivo el contenido en la página actual (DOM)
        filtrarDOMPaginaActual(query);

        // Si la cadena está vacía, cerrar panel y restablecer
        if (query.length === 0) {
            cerrarDropdownBusqueda();
            return;
        }

        // 2. Consultar la API global respetando límites de cuenta
        if (dropdown) {
            dropdown.innerHTML = `
                <div class="search-loading-state">
                    <div class="search-spinner"></div>
                    <span>Buscando producto...</span>
                </div>
            `;
            dropdown.classList.add('active');
            dropdown.style.display = 'flex';
        }

        if (abortControllerBusqueda) {
            abortControllerBusqueda.abort();
        }
        abortControllerBusqueda = new AbortController();

        const rutaBase = obtenerRutaBase();
        const urlApi = `${rutaBase}procesos/buscar_global.php?q=${encodeURIComponent(query)}&tipo=${encodeURIComponent(opciones.filtro || filtroActivoActual)}`;

        fetch(urlApi, { signal: abortControllerBusqueda.signal, cache: 'no-store' })
            .then(res => {
                if (!res.ok) throw new Error('HTTP ' + res.status);
                return res.json();
            })
            .then(datos => {
                if (datos && datos.success) {
                    renderizarResultados(datos, query);

                    // Si se solicitó autonavegar y hay un único resultado exacto
                    if (opciones.autoNavegar && datos.total === 1) {
                        const unico = (datos.productos[0] || datos.modulos[0] || datos.clientes[0]);
                        if (unico) {
                            const enlace = unico.enlace_publico || unico.ruta || unico.enlace;
                            if (enlace) window.location.href = rutaBase + enlace;
                        }
                    }
                } else {
                    if (dropdown) {
                        dropdown.innerHTML = `
                            <div class="search-empty-state">
                                <div class="search-empty-icon">⚠️</div>
                                <div class="search-empty-title">${escapeHtml(datos && datos.error ? datos.error : 'No se pudo completar la búsqueda')}</div>
                            </div>
                        `;
                    }
                }
            })
            .catch(err => {
                if (err.name === 'AbortError') return;
                console.warn('GoblaSearch: Error de consulta en búsqueda global', err);
                if (dropdown) {
                    dropdown.innerHTML = `
                        <div class="search-empty-state">
                            <div class="search-empty-icon">⚠️</div>
                            <div class="search-empty-title">Error al consultar el catálogo. Intente de nuevo.</div>
                        </div>
                    `;
                }
            });
    };

    // Alias transparentes para compatibilidad y robustez
    window.globalSearch = window.GoblaSearch;
    window.StockMasterSearch = window.GoblaSearch;

    /**
     * Inicialización centralizada de todos los componentes de la Cabecera
     */
    function inicializarCabecera() {
        // 1. Inicializar íconos vectoriales de Lucide
        if (typeof lucide !== 'undefined') {
            lucide.createIcons();
        }

        // 2. Control del botón de alternar / ocultar menú lateral (Sidebar) 🗂️
        const btnMenu = document.getElementById('btn-menubarra');
        if (btnMenu) {
            btnMenu.addEventListener('click', function (event) {
                event.preventDefault();
                const sidebar = document.querySelector('.sidebar-fija');
                if (!sidebar) return;

                const esMobil = (typeof window.esPantallaEscritorio === 'function')
                    ? !window.esPantallaEscritorio()
                    : window.innerWidth <= 1024;

                if (esMobil) {
                    const estaVisible = sidebar.classList.contains('visible-movil');
                    if (estaVisible) {
                        sidebar.classList.remove('visible-movil');
                        const overlay = document.getElementById('sidebar-overlay');
                        if (overlay) overlay.remove();
                    } else {
                        sidebar.classList.add('visible-movil');
                        const overlay = document.createElement('div');
                        overlay.id = 'sidebar-overlay';
                        overlay.className = 'sidebar-overlay';
                        overlay.addEventListener('click', function () {
                            sidebar.classList.remove('visible-movil');
                            overlay.remove();
                        });
                        document.body.appendChild(overlay);
                    }
                } else {
                    sidebar.classList.toggle('oculta');
                }

                const estaOculta = esMobil
                    ? !sidebar.classList.contains('visible-movil')
                    : sidebar.classList.contains('oculta');
                btnMenu.setAttribute('aria-expanded', (!estaOculta).toString());
            });
        }

        // 3. Control de Desplegable de Notificaciones 🔔
        const notifContainer = document.querySelector('.notif-dropdown-container');
        const notifBell = document.querySelector('.notif-bell');
        const notifMenu = document.querySelector('.notif-dropdown-menu');

        if (notifBell && notifMenu) {
            notifBell.addEventListener('click', function (event) {
                event.stopPropagation();
                const userMenu = document.querySelector('.user-dropdown-menu');
                if (userMenu) userMenu.classList.remove('active');
                cerrarDropdownBusqueda();
                notifMenu.classList.toggle('active');
            });
        }

        // 4. Control de Desplegable de Perfil de Usuario 👤
        const userContainer = document.querySelector('.user-dropdown-container');
        const userTrigger = document.querySelector('.user-dropdown-trigger');
        const userMenu = document.querySelector('.user-dropdown-menu');

        if (userTrigger && userMenu) {
            userTrigger.addEventListener('click', function (event) {
                event.stopPropagation();
                if (notifMenu) notifMenu.classList.remove('active');
                cerrarDropdownBusqueda();
                userMenu.classList.toggle('active');
            });
        }

        // 5. Configuración Interactiva del Buscador GoblaSearch 🔎
        const inputBusqueda = document.getElementById('input-busqueda-global');
        const btnLimpiar = document.getElementById('btn-limpiar-busqueda');
        const contenedorBusqueda = document.getElementById('contenedor-buscador-global');
        const dropdownBusqueda = document.getElementById('dropdown-resultados-busqueda');

        if (inputBusqueda) {
            let temporizadorDebounce = null;

            // Escuchar escritura en tiempo real con debounce
            inputBusqueda.addEventListener('input', function () {
                const val = this.value;
                if (btnLimpiar) btnLimpiar.style.display = val.length > 0 ? 'flex' : 'none';

                clearTimeout(temporizadorDebounce);
                temporizadorDebounce = setTimeout(() => {
                    window.GoblaSearch(val);
                }, 220);
            });

            // Reabrir desplegable al enfocar el campo si ya tiene texto
            inputBusqueda.addEventListener('focus', function () {
                if (this.value.trim().length > 0) {
                    window.GoblaSearch(this.value.trim());
                }
            });

            // Atajos de teclado en el campo de búsqueda (Enter, Flechas, Escape)
            inputBusqueda.addEventListener('keydown', function (event) {
                if (!dropdownBusqueda || !dropdownBusqueda.classList.contains('active')) {
                    if (event.key === 'Enter') {
                        event.preventDefault();
                        window.GoblaSearch(this.value.trim(), { autoNavegar: true });
                    }
                    return;
                }

                const filas = dropdownBusqueda.querySelectorAll('.search-item-row');
                if (filas.length === 0) return;

                if (event.key === 'ArrowDown') {
                    event.preventDefault();
                    indiceSeleccionado = (indiceSeleccionado + 1) % filas.length;
                    actualizarFilaSeleccionada(filas);
                } else if (event.key === 'ArrowUp') {
                    event.preventDefault();
                    indiceSeleccionado = (indiceSeleccionado - 1 + filas.length) % filas.length;
                    actualizarFilaSeleccionada(filas);
                } else if (event.key === 'Enter') {
                    event.preventDefault();
                    if (indiceSeleccionado >= 0 && filas[indiceSeleccionado]) {
                        filas[indiceSeleccionado].click();
                    } else if (filas[0]) {
                        filas[0].click();
                    }
                } else if (event.key === 'Escape') {
                    event.preventDefault();
                    cerrarDropdownBusqueda();
                    this.blur();
                }
            });

            function actualizarFilaSeleccionada(filas) {
                filas.forEach((f, idx) => {
                    if (idx === indiceSeleccionado) {
                        f.classList.add('is-selected');
                        f.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
                    } else {
                        f.classList.remove('is-selected');
                    }
                });
            }
        }

        // Botón para limpiar campo y restaurar la página
        if (btnLimpiar) {
            btnLimpiar.addEventListener('click', function (ev) {
                ev.stopPropagation();
                if (inputBusqueda) {
                    inputBusqueda.value = '';
                    inputBusqueda.focus();
                }
                this.style.display = 'none';
                filtrarDOMPaginaActual('');
                cerrarDropdownBusqueda();
            });
        }

        // 6. Cerrar desplegables al hacer clic en cualquier parte exterior del documento
        document.addEventListener('click', function (event) {
            if (notifMenu && notifContainer && !notifContainer.contains(event.target)) {
                notifMenu.classList.remove('active');
            }
            if (userMenu && userContainer && !userContainer.contains(event.target)) {
                userMenu.classList.remove('active');
            }
            if (contenedorBusqueda && !contenedorBusqueda.contains(event.target)) {
                cerrarDropdownBusqueda();
            }
        });

        // 7. Auto-detección y resaltado si la URL incluye parámetros ?buscar= o anclas #prod-
        const urlParams = new URLSearchParams(window.location.search);
        const terminoUrl = urlParams.get('buscar') || urlParams.get('q');
        if (terminoUrl && inputBusqueda) {
            inputBusqueda.value = terminoUrl;
            filtrarDOMPaginaActual(terminoUrl);
            if (btnLimpiar) btnLimpiar.style.display = 'flex';
        }

        // Scroll suave y resaltado si viene un ancla directa de producto (ej. #prod-99)
        const hash = window.location.hash;
        if (hash && hash.startsWith('#prod-')) {
            const idProd = hash.replace('#prod-', '');
            const tarjetaProd = document.querySelector(`[data-id="${idProd}"]`);
            if (tarjetaProd) {
                setTimeout(() => {
                    tarjetaProd.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    tarjetaProd.classList.add('busqueda-coincide');
                    setTimeout(() => tarjetaProd.classList.remove('busqueda-coincide'), 4500);
                }, 350);
            }
        }
    }

    // Delegación global CSP-safe (Fase 19 — cero handlers HTML inline)
    document.addEventListener('error', function (e) {
        const img = e.target;
        if (img && img.tagName === 'IMG' && img.dataset && img.dataset.fallbackImg) {
            const fb = img.dataset.fallbackImg;
            if (img.dataset.fallbackApplied !== '1') {
                img.dataset.fallbackApplied = '1';
                img.src = fb;
            }
        }
    }, true);

    document.addEventListener('click', function (e) {
        const stopEl = e.target.closest('[data-stop-prop="1"]');
        if (stopEl && e.target.closest('a, button')) {
            e.stopPropagation();
        }
        const chip = e.target.closest('[data-gobla-search]');
        if (chip && typeof window.GoblaSearch === 'function') {
            window.GoblaSearch(chip.dataset.goblaSearch || '');
            return;
        }
        const subtab = e.target.closest('[data-subtab]');
        if (subtab && typeof window.cambiarSubtabNotif === 'function') {
            window.cambiarSubtabNotif(subtab.dataset.subtab || 'cupones');
            return;
        }
        const copyBtn = e.target.closest('[data-copy-cupon]');
        if (copyBtn) {
            e.stopPropagation();
            const cod = copyBtn.dataset.copyCupon || '';
            if (cod && navigator.clipboard) {
                navigator.clipboard.writeText(cod).catch(() => {});
            }
            alert('¡Código copiado: ' + cod + '!');
            return;
        }
        const navEl = e.target.closest('[data-nav-url]');
        if (navEl && !e.target.closest('a, button, input, select, textarea')) {
            const url = navEl.dataset.navUrl || '';
            if (url) window.location.href = url;
        }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' || e.key === ' ') {
            const navEl = e.target.closest && e.target.closest('[data-nav-url]');
            if (navEl) {
                e.preventDefault();
                const url = navEl.dataset.navUrl || '';
                if (url) window.location.href = url;
            }
        }
    });

    document.addEventListener('submit', function (e) {
        const form = e.target;
        if (form && form.dataset && form.dataset.confirmSubmit) {
            if (!confirm(form.dataset.confirmSubmit)) {
                e.preventDefault();
            }
        }
    });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', inicializarCabecera);
    } else {
        inicializarCabecera();
    }
})();
