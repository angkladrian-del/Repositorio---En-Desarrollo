/**
 * js/activity-logger.js - Rastreador de clics y acciones para auditoría en StockMaster POS
 * Registra clics en botones de gestión de inventario, configuración, respaldos y navegación
 */

(function () {
    'use strict';

    // Determinar la ruta relativa al endpoint registrar_log.php
    function getEndpoint() {
        if (typeof window.STOCKMASTER_LOG_ENDPOINT !== 'undefined') {
            return window.STOCKMASTER_LOG_ENDPOINT;
        }
        const path = window.location.pathname.toLowerCase();
        if (path.includes('/inventario/') || path.includes('/menulateral/') || path.includes('/auth/') || path.includes('/respaldos/') || path.includes('/mantenimiento/') || path.includes('/accounts/')) {
            return '../procesos/registrar_log.php';
        }
        return 'procesos/registrar_log.php';
    }

    // Detectar sección actual
    function getSeccionActual() {
        const path = window.location.pathname.toLowerCase();
        if (path.includes('gestion_inventario') || path.includes('add_inven') || path.includes('alta_manual') || path.includes('kardex') || path.includes('proveedores') || path.includes('categorias') || path.includes('up_inveto') || path.includes('importar_excel')) {
            return 'Gestion Inventario';
        }
        if (path.includes('config.php') || path.includes('admin_accounts') || path.includes('customer_accounts') || path.includes('notificaciones')) {
            return 'Configuracion Sistema';
        }
        if (path.includes('respaldos')) {
            return 'Respaldos y Sincronizacion';
        }
        if (path.includes('mantenimiento')) {
            return 'Mantenimiento';
        }
        if (path.includes('acceso.php') || path.includes('registro.php') || path.includes('sesion.php')) {
            return 'Autenticacion / Acceso';
        }
        if (path.includes('profile.php') || path.includes('recuperar.php') || path.includes('restablecer.php') || path.includes('/accounts/')) {
            return 'Gestion de Cuenta / Perfil';
        }
        if (path.includes('papeleria') || path.includes('juguetes') || path.includes('helados') || path.includes('allproducts')) {
            return 'Catalogo Productos';
        }
        return 'Inicio / General';
    }

    // Enviar evento de clic
    function enviarLog(seccion, botonTexto, detalles = {}) {
        const url = getEndpoint();
        const payload = JSON.stringify({
            seccion: seccion,
            boton: botonTexto,
            detalles: Object.assign({
                url: window.location.href,
                resolucion: `${window.innerWidth}x${window.innerHeight}`
            }, detalles)
        });

        if (navigator.sendBeacon) {
            const blob = new Blob([payload], { type: 'application/json' });
            navigator.sendBeacon(url, blob);
        } else {
            fetch(url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: payload,
                keepalive: true
            }).catch(() => {});
        }
    }

    // Escuchar clics globales en botones y enlaces interactivos
    document.addEventListener('click', function (e) {
        const target = e.target.closest('button, a.btn-regreso, a.btn-form, a.btn-sync-action, .card-option, .btn-reordenar, [data-log-btn]');
        if (!target) return;

        // Extraer texto descriptivo del botón
        let botonTexto = target.getAttribute('data-log-btn') || target.innerText.trim() || target.getAttribute('title') || target.id || target.className;
        // Limpiar saltos de línea excesivos
        botonTexto = botonTexto.replace(/\s+/g, ' ').substring(0, 80);

        if (!botonTexto) botonTexto = 'Botón sin etiqueta';

        const seccion = target.getAttribute('data-log-seccion') || getSeccionActual();
        const detalles = {};

        // Si es un producto / tarjeta interactiva
        const productoCard = target.closest('.card, .producto-item, tr');
        if (productoCard && productoCard.getAttribute('data-id')) {
            detalles.producto_id = productoCard.getAttribute('data-id');
        }

        enviarLog(seccion, `Clic: ${botonTexto}`, detalles);
    }, true);

    // Exportar función global por si se necesita invocar manualmente
    window.registrarLogActividad = enviarLog;
})();
