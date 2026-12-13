/**
 * js/detector-pantalla.js - Motor Seguro de Detección de Tamaño de Pantalla
 * StockMaster POS — Enterprise Responsive Engine V6 (2016–2026)
 *
 * Determina el perfil CSS (CSSM, CSST, CSSP) usando dimensiones lógicas del viewport,
 * consultas nativas (matchMedia) y detección segura del modo escritorio en navegadores móviles.
 * Endurecido contra manipulación de globals, inyección de perfiles,
 * deshabilitación maliciosa de CSS y enlaces externos no confiables.
 */
(function (window, document) {
    'use strict';

    if (window.__APP_DETECTOR_INICIALIZADO__) return;

    var PERFILES_VALIDOS = Object.freeze({ CSSM: true, CSST: true, CSSP: true });
    var CLASES_PERFILES  = Object.freeze(['perfil-cssp', 'perfil-csst', 'perfil-cssm']);
    var REGEX_MODULO     = /^[a-zA-Z0-9_-]+$/;
    var REGEX_RUTA_CSS   = /\/css\/(?:CSS[PMT]\/)?[a-zA-Z0-9_-]+\.css$/i;
    var REGEX_RUTA_REL   = /^(?:\.\.\/)*css\/(?:CSS[PMT]\/)?[a-zA-Z0-9_-]+\.css(?:\?[^#\s]*)?$/i;
    var REGEX_UA_PC_ANDR = /\b(?:X11;\s*Linux|Windows NT)\b/i;
    var REGEX_UA_MAC     = /\bMacintosh\b/i;
    var REGEX_UA_MOVIL   = /\b(?:Android|iPhone|iPod|Mobile)\b/i;
    var MIN_DIM = 1;
    var MAX_DIM = 16384;

    function esPerfilValido(perfil) {
        return typeof perfil === 'string' && Object.prototype.hasOwnProperty.call(PERFILES_VALIDOS, perfil);
    }

    function sanitizarDimension(valor, respaldo) {
        var n = Math.round(Number(valor));
        if (typeof n !== 'number' || !isFinite(n) || n < MIN_DIM || n > MAX_DIM) {
            return respaldo;
        }
        return n;
    }

    /**
     * Ancho lógico del layout viewport (prioriza innerWidth para evitar lecturas
     * preliminares de 980px de documentElement.clientWidth en <head> en Android).
     * @returns {number}
     */
    function obtenerAnchoViewport() {
        var raw = window.innerWidth ||
            (document.documentElement ? document.documentElement.clientWidth : 0) ||
            (document.body ? document.body.clientWidth : 0);
        return sanitizarDimension(raw, 360);
    }

    /**
     * Alto lógico del layout viewport (inmune a visualViewport cuando abre el teclado virtual).
     * @returns {number}
     */
    function obtenerAltoViewport() {
        var raw = window.innerHeight ||
            (document.documentElement ? document.documentElement.clientHeight : 0) ||
            (document.body ? document.body.clientHeight : 0);
        return sanitizarDimension(raw, 640);
    }

    /**
     * Orientación real del dispositivo usando Screen Orientation API cuando está disponible
     * (inmune al cambio de relación de aspecto al abrir el teclado virtual en tablets).
     * @returns {boolean}
     */
    function esOrientacionHorizontal() {
        try {
            if (window.screen && window.screen.orientation && typeof window.screen.orientation.type === 'string') {
                return window.screen.orientation.type.indexOf('landscape') !== -1;
            }
        } catch (e) {}
        return obtenerAnchoViewport() > obtenerAltoViewport();
    }

    function esDispositivoTactilPrimario() {
        if (typeof window.matchMedia === 'function') {
            try {
                return window.matchMedia('(pointer: coarse)').matches;
            } catch (e) {}
        }
        return typeof navigator !== 'undefined' && Number(navigator.maxTouchPoints) > 0;
    }

    function esDispositivoSoloTactil() {
        if (typeof window.matchMedia === 'function') {
            try {
                return window.matchMedia('(pointer: coarse)').matches && !window.matchMedia('(any-pointer: fine)').matches;
            } catch (e) {}
        }
        return esDispositivoTactilPrimario();
    }

    /**
     * Detecta si un dispositivo solo-táctil activó explícitamente "Sitio para ordenadores / Request Desktop Site"
     * en su navegador móvil (Chrome, Brave, Edge, Opera, Samsung Internet, Firefox Android, Safari iOS).
     * Nunca altera <meta name="viewport"> ni depende de clientWidth preliminar (cero falsos positivos en móvil normal).
     * @returns {boolean}
     */
    function esModoEscritorioForzado() {
        if (!esDispositivoSoloTactil()) {
            return false;
        }

        var ua = (typeof navigator !== 'undefined' && typeof navigator.userAgent === 'string') ? navigator.userAgent : '';
        if (!ua || REGEX_UA_MOVIL.test(ua)) {
            return false;
        }

        var uaDataMovil = (typeof navigator !== 'undefined' && navigator.userAgentData && typeof navigator.userAgentData.mobile === 'boolean')
            ? navigator.userAgentData.mobile
            : null;
        if (uaDataMovil === true) {
            return false;
        }

        if (REGEX_UA_PC_ANDR.test(ua)) {
            return true;
        }

        var sw = (window.screen && typeof window.screen.width === 'number') ? sanitizarDimension(window.screen.width, 0) : 0;
        var sh = (window.screen && typeof window.screen.height === 'number') ? sanitizarDimension(window.screen.height, 0) : 0;
        var ladoCorto = (sw > 0 && sh > 0) ? Math.min(sw, sh) : 0;
        if (REGEX_UA_MAC.test(ua) && ladoCorto >= 240 && ladoCorto < 600) {
            return true;
        }

        return false;
    }

    /**
     * Determina el perfil CSS mutuamente excluyente (dispositivos 2016–2026):
     * - 'CSSP': Escritorio (>= 1025px con puntero fino) o navegador móvil con "Sitio para ordenadores" activo
     * - 'CSSM': Celulares (<= 599px; o horizontal corto <= 1000px y alto <= 550px)
     * - 'CSST': Tablets (600px–1024px, tablets táctiles <= 1380px, o dispositivos solo-táctiles en horizontal)
     *
     * @returns {'CSSM' | 'CSST' | 'CSSP'}
     */
    function determinarPerfilPantalla() {
        if (esModoEscritorioForzado()) {
            return 'CSSP';
        }

        var ancho = obtenerAnchoViewport();
        var alto  = obtenerAltoViewport();

        if (ancho <= 599 || (ancho <= 1000 && alto <= 550 && esOrientacionHorizontal())) {
            return 'CSSM';
        }

        if (ancho <= 1024 || esDispositivoSoloTactil() || (ancho <= 1380 && esDispositivoTactilPrimario())) {
            return 'CSST';
        }

        return 'CSSP';
    }

    /**
     * Sub-rango granular 2016–2026 para trazabilidad y adaptación fina.
     * @param {'CSSM'|'CSST'|'CSSP'} [perfil]
     * @returns {string}
     */
    function determinarRangoPantalla(perfil) {
        var p = esPerfilValido(perfil) ? perfil : determinarPerfilPantalla();
        var w = obtenerAnchoViewport();
        var h = obtenerAltoViewport();
        if (p === 'CSSM') {
            if (esOrientacionHorizontal() && h <= 550) return 'movil-land';
            if (w <= 359) return 'movil-xs';
            if (w <= 389) return 'movil-sm';
            if (w <= 429) return 'movil-md';
            return 'movil-lg';
        }
        if (p === 'CSST') {
            if (w <= 767) return 'tablet-sm';
            if (w <= 1024) return 'tablet-md';
            return 'tablet-lg';
        }
        if (w <= 1280) return 'pc-compact';
        if (w <= 1536) return 'pc-hd';
        if (w <= 1920) return 'pc-fhd';
        if (w <= 2560) return 'pc-qhd';
        return 'pc-uhd';
    }

    /**
     * Instantánea inmutable del estado actual del viewport (solo lectura).
     */
    function obtenerInfoPantalla() {
        var perfil = determinarPerfilPantalla();
        return Object.freeze({
            perfil: perfil,
            rango: determinarRangoPantalla(perfil),
            ancho: obtenerAnchoViewport(),
            alto: obtenerAltoViewport(),
            orientacion: esOrientacionHorizontal() ? 'landscape' : 'portrait',
            tactil: esDispositivoTactilPrimario(),
            modoEscritorioForzado: esModoEscritorioForzado()
        });
    }

    /**
     * Verifica que un <link data-perfil> pertenezca estrictamente al mismo origen y ruta /css/*.css
     * para impedir que enlaces inyectados de terceros sean activados por el detector.
     * @param {Element} link
     * @returns {boolean}
     */
    function esHojaDeEstiloSegura(link) {
        if (!link || link.tagName !== 'LINK') return false;
        if (String(link.rel || '').toLowerCase() !== 'stylesheet') return false;

        var linkPerfil = link.getAttribute('data-perfil');
        if (!esPerfilValido(linkPerfil)) return false;

        var modulo = link.getAttribute('data-modulo');
        if (modulo !== null && !REGEX_MODULO.test(modulo)) return false;

        var hrefAttr = link.getAttribute('href');
        if (!hrefAttr || typeof hrefAttr !== 'string') return false;

        try {
            if (typeof URL === 'function') {
                var url = new URL(hrefAttr, window.location.href);
                if (url.origin !== window.location.origin) return false;
                if (url.protocol !== 'http:' && url.protocol !== 'https:') return false;
                if (!REGEX_RUTA_CSS.test(url.pathname)) return false;
            } else if (!REGEX_RUTA_REL.test(hrefAttr)) {
                return false;
            }
        } catch (e) {
            return false;
        }

        return true;
    }

    function sincronizarHojasInterno(perfil) {
        if (!esPerfilValido(perfil)) return;
        try {
            var links = document.querySelectorAll('link[rel="stylesheet"][data-perfil]');
            for (var i = 0; i < links.length; i++) {
                var link = links[i];
                if (!esHojaDeEstiloSegura(link)) continue;

                var linkPerfil = link.getAttribute('data-perfil');
                var activo = (linkPerfil === perfil);
                if (!link.hasAttribute('data-media-original')) {
                    link.setAttribute('data-media-original', link.getAttribute('media') || 'all');
                }
                link.setAttribute('media', activo ? 'all' : 'not all');
                link.disabled = !activo;
            }
        } catch (e) {}
    }

    function actualizarClasesOrientacion() {
        var esLandscape = esOrientacionHorizontal();
        if (document.documentElement) {
            document.documentElement.classList.toggle('modo-landscape', esLandscape);
            document.documentElement.classList.toggle('modo-portrait', !esLandscape);
        }
        if (document.body) {
            document.body.classList.toggle('modo-landscape', esLandscape);
            document.body.classList.toggle('modo-portrait', !esLandscape);
        }
    }

    function aplicarPerfilEnDocumento(perfil, perfilAnterior) {
        if (!esPerfilValido(perfil) || !document.documentElement) return;

        var modoEscForzado = (perfil === 'CSSP' && esModoEscritorioForzado());
        var rango = determinarRangoPantalla(perfil);
        document.documentElement.setAttribute('data-app-perfil', perfil);
        document.documentElement.setAttribute('data-app-rango', rango);
        document.documentElement.setAttribute('data-app-modo-escritorio', modoEscForzado ? '1' : '0');

        for (var c = 0; c < CLASES_PERFILES.length; c++) {
            document.documentElement.classList.remove(CLASES_PERFILES[c]);
            if (document.body) document.body.classList.remove(CLASES_PERFILES[c]);
        }
        var claseActiva = 'perfil-' + perfil.toLowerCase();
        document.documentElement.classList.add(claseActiva);
        document.documentElement.classList.toggle('modo-escritorio-forzado', modoEscForzado);
        if (document.body) {
            document.body.classList.add(claseActiva);
            document.body.classList.toggle('modo-escritorio-forzado', modoEscForzado);
        }

        actualizarClasesOrientacion();
        sincronizarHojasInterno(perfil);

        // Cookie ligera de telemetría SSR (valor validado por lista blanca)
        try {
            var esHttps = window.location.protocol === 'https:';
            document.cookie = 'app_perfil_pantalla=' + perfil +
                '; path=/; max-age=2592000; SameSite=Lax' + (esHttps ? '; Secure' : '');
        } catch (e) {}

        if (perfilAnterior && perfilAnterior !== perfil) {
            try {
                window.dispatchEvent(new CustomEvent('app:cambio-pantalla', {
                    detail: Object.freeze({
                        perfil: perfil,
                        rango: rango,
                        perfilAnterior: perfilAnterior,
                        ancho: obtenerAnchoViewport(),
                        alto: obtenerAltoViewport()
                    })
                }));
            } catch (e) {}
        }
    }

    var perfilActual = null;
    var ultimoAncho  = 0;

    function esTecladoVirtualActivo(anchoActual) {
        var activo = document.activeElement;
        if (!activo || !activo.tagName) return false;
        var tag = activo.tagName.toUpperCase();
        var esCampo = (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || activo.isContentEditable);
        return esCampo && ultimoAncho > 0 && Math.abs(anchoActual - ultimoAncho) <= 2;
    }

    function evaluarYSincronizar() {
        ultimoAncho = obtenerAnchoViewport();
        var nuevoPerfil = determinarPerfilPantalla();
        var prev = perfilActual;
        perfilActual = nuevoPerfil;
        aplicarPerfilEnDocumento(nuevoPerfil, prev);
        return nuevoPerfil;
    }

    // Sincronización inmediata en <head> + refuerzo al completar DOM y carga
    evaluarYSincronizar();
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', evaluarYSincronizar);
    }

    var timerResize = null;
    function alCambiarTamano() {
        if (timerResize) clearTimeout(timerResize);
        timerResize = setTimeout(function () {
            var anchoActual = obtenerAnchoViewport();
            if (perfilActual && esTecladoVirtualActivo(anchoActual)) {
                return;
            }
            ultimoAncho = anchoActual;
            var nuevoPerfil = determinarPerfilPantalla();
            if (nuevoPerfil !== perfilActual) {
                var prev = perfilActual;
                perfilActual = nuevoPerfil;
                aplicarPerfilEnDocumento(nuevoPerfil, prev);
            } else {
                if (document.documentElement) {
                    document.documentElement.setAttribute('data-app-rango', determinarRangoPantalla(perfilActual));
                }
                actualizarClasesOrientacion();
            }
        }, 50);
    }

    window.addEventListener('resize', alCambiarTamano, { passive: true });
    window.addEventListener('load', evaluarYSincronizar, { passive: true });
    window.addEventListener('pageshow', evaluarYSincronizar, { passive: true });
    window.addEventListener('orientationchange', function () {
        ultimoAncho = 0;
        setTimeout(alCambiarTamano, 80);
    }, { passive: true });

    if (typeof window.matchMedia === 'function') {
        try {
            var consultas = [
                '(max-width: 599px)',
                '(max-width: 1000px) and (max-height: 550px)',
                '(min-width: 600px) and (max-width: 1024px)',
                '(min-width: 1025px) and (max-width: 1380px)',
                '(min-width: 1381px)',
                '(orientation: landscape)',
                '(pointer: coarse)',
                '(any-pointer: fine)'
            ];
            for (var m = 0; m < consultas.length; m++) {
                var mql = window.matchMedia(consultas[m]);
                if (mql.addEventListener) {
                    mql.addEventListener('change', alCambiarTamano);
                } else if (mql.addListener) {
                    mql.addListener(alCambiarTamano);
                }
            }
        } catch (e) {}
    }

    // Bloquear API pública en solo lectura (anti-hijacking / anti-redefinición)
    function exponerSeguro(nombre, valor) {
        try {
            Object.defineProperty(window, nombre, {
                value: valor,
                writable: false,
                configurable: false,
                enumerable: true
            });
        } catch (e) {}
    }

    exponerSeguro('__APP_DETECTOR_INICIALIZADO__', true);
    exponerSeguro('determinarPerfilPantalla', determinarPerfilPantalla);
    exponerSeguro('determinarRangoPantalla', determinarRangoPantalla);
    exponerSeguro('obtenerInfoPantalla', obtenerInfoPantalla);
    exponerSeguro('obtenerAnchoViewport', obtenerAnchoViewport);
    exponerSeguro('obtenerAltoViewport', obtenerAltoViewport);
    exponerSeguro('sincronizarHojasDeEstilo', function () { return evaluarYSincronizar(); });
    exponerSeguro('esPantallaMovil', function () { return determinarPerfilPantalla() === 'CSSM'; });
    exponerSeguro('esPantallaTablet', function () { return determinarPerfilPantalla() === 'CSST'; });
    exponerSeguro('esPantallaEscritorio', function () { return determinarPerfilPantalla() === 'CSSP'; });
    exponerSeguro('esModoEscritorioForzado', esModoEscritorioForzado);
    exponerSeguro('esOrientacionHorizontal', esOrientacionHorizontal);
    exponerSeguro('esOrientacionVertical', function () { return !esOrientacionHorizontal(); });

})(window, document);
