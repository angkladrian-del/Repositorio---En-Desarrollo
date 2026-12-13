// Script para la interfaz de acceso (login/registro) y validaciones.
document.addEventListener('DOMContentLoaded', () => { // Ejecuta el código cuando el DOM está listo.
    // Obtiene referencias a los botones y al contenedor del slider.
    const signUpButton = document.getElementById('signUp'); // Botón para mostrar registro.
    const signInButton = document.getElementById('signIn'); // Botón para mostrar inicio de sesión.
    const tabBtnLogin = document.getElementById('tab-btn-login'); // Pestaña móvil Iniciar Sesión.
    const tabBtnRegister = document.getElementById('tab-btn-register'); // Pestaña móvil Registrarse.
    const sliderContainer = document.getElementById('slider-container'); // Contenedor principal del slider.

    function sincronizarTabsMovil(esRegistro) {
        if (tabBtnLogin) {
            tabBtnLogin.classList.toggle('activo', !esRegistro);
            tabBtnLogin.setAttribute('aria-selected', (!esRegistro).toString());
        }
        if (tabBtnRegister) {
            tabBtnRegister.classList.toggle('activo', esRegistro);
            tabBtnRegister.setAttribute('aria-selected', esRegistro.toString());
        }
    }

    // Verifica si la URL pide mostrar el panel de registro directamente.
    const urlParams = new URLSearchParams(window.location.search); // Lee los parámetros de la URL.
    if (urlParams.get('action') === 'register' && sliderContainer) { // Si la acción es 'register'...
        
        // Desactiva temporalmente las animaciones para un cambio de panel instantáneo.
        const disableAnimations = document.createElement('style'); // Crea una etiqueta <style>.
        disableAnimations.innerHTML = '* { transition: none !important; animation: none !important; }'; // Regla CSS para anular transiciones.
        document.head.appendChild(disableAnimations); // Añade la regla al <head>.

        // Muestra el panel de registro sin animación.
        sliderContainer.classList.add('right-panel-active'); // Aplica la clase que activa el panel derecho.
        sincronizarTabsMovil(true);

        // Reactiva las animaciones después de un breve instante para futuros clics.
        setTimeout(() => {
            document.head.removeChild(disableAnimations); // Elimina la regla CSS.
        }, 9); // Un retardo mínimo es suficiente.
    }

    // Añade evento al botón para mostrar el panel de registro.
    if (signUpButton && sliderContainer) {
        signUpButton.addEventListener('click', (e) => {
            e.preventDefault(); // Previene la acción por defecto del botón.
            sliderContainer.classList.add('right-panel-active'); // Muestra el panel de registro.
            sincronizarTabsMovil(true);
        });
    }

    // Añade evento al botón para mostrar el panel de inicio de sesión.
    if (signInButton && sliderContainer) {
        signInButton.addEventListener('click', (e) => {
            e.preventDefault(); // Previene la acción por defecto del botón.
            sliderContainer.classList.remove('right-panel-active'); // Oculta el panel de registro.
            sincronizarTabsMovil(false);
        });
    }

    // Eventos para las pestañas táctiles móviles (CSSM).
    if (tabBtnLogin && sliderContainer) {
        tabBtnLogin.addEventListener('click', (e) => {
            e.preventDefault();
            sliderContainer.classList.remove('right-panel-active');
            sincronizarTabsMovil(false);
        });
    }
    if (tabBtnRegister && sliderContainer) {
        tabBtnRegister.addEventListener('click', (e) => {
            e.preventDefault();
            sliderContainer.classList.add('right-panel-active');
            sincronizarTabsMovil(true);
        });
    }
    // Validación del formulario de registro en el lado del cliente.
    const registroForm = document.getElementById('registro-form'); // Obtiene el formulario de registro.
    if(registroForm) {
        registroForm.addEventListener('submit', function(e) { // Se activa al intentar enviar.
            const pass = document.getElementById('reg-password').value; // Obtiene la contraseña.
            const confirmPass = document.getElementById('confirm-password').value; // Obtiene la confirmación.
            if (pass !== confirmPass) { // Compara las contraseñas.
                alert('Las contraseñas no coinciden. Por favor, verifica.'); // Muestra alerta si no coinciden.
                e.preventDefault(); // Detiene el envío del formulario.
            }
        });
    }

    // Validación del formulario de inicio de sesión en el lado del cliente.
    const loginForm = document.getElementById('login-form'); // Obtiene el formulario de login.
    if(loginForm) {
        loginForm.addEventListener('submit', function(e) { // Se activa al intentar enviar.
            const email = document.getElementById('login-email').value.trim(); // Obtiene el email sin espacios.
            const pass = document.getElementById('login-password').value.trim(); // Obtiene la contraseña sin espacios.
            if (email === '' || pass === '') { // Verifica si los campos están vacíos.
                alert('Completa todos los campos para iniciar sesión.'); // Muestra alerta si están vacíos.
                e.preventDefault(); // Detiene el envío del formulario.
            }
        });
    }

    // =========================================================================
    // INTEGRACIÓN GOOGLE SIGN-IN (Google OAuth 2.0 Token Client + ID Services)
    // =========================================================================
    let tokenClient = null;
    let googleInitialized = false;

    // Indicador visual en botones de Google
    function setGoogleButtonsLoading(loading, labelText) {
        const btns = [
            document.getElementById('btn-google-login'),
            document.getElementById('btn-google-register')
        ];
        btns.forEach(btn => {
            if (!btn) return;
            const span = btn.querySelector('span');
            if (loading) {
                btn.style.opacity = '0.65';
                btn.style.pointerEvents = 'none';
                if (span) span.textContent = labelText || 'Conectando...';
            } else {
                btn.style.opacity = '1';
                btn.style.pointerEvents = 'auto';
                if (span) span.textContent = 'Google';
            }
        });
    }

    // Envío seguro de credenciales o tokens al backend PHP (auth/google_auth.php)
    function enviarAutenticacionGoogle(dataPayload) {
        setGoogleButtonsLoading(true, 'Iniciando...');

        fetch('google_auth.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify(dataPayload)
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                if (data.message) {
                    // Opcional: mostrar breve confirmación antes de redireccionar
                    console.log('Google Auth éxito:', data.message);
                }
                window.location.href = data.redirect || '../index.php';
            } else {
                setGoogleButtonsLoading(false);
                alert(data.message || 'No se pudo iniciar sesión con Google.');
            }
        })
        .catch(err => {
            console.error('Error al procesar Google Auth:', err);
            setGoogleButtonsLoading(false);
            alert('Ocurrió un error al comunicarse con el servidor al autenticar con Google.');
        });
    }

    // Respuesta del flujo OAuth 2.0 Token Client (Ventana Emergente Popup)
    function handleTokenResponse(tokenResponse) {
        if (!tokenResponse) {
            setGoogleButtonsLoading(false);
            alert('No se obtuvo respuesta del selector de cuentas de Google.');
            return;
        }

        if (tokenResponse.error) {
            setGoogleButtonsLoading(false);
            console.error('Google OAuth error:', tokenResponse);
            if (tokenResponse.error !== 'popup_closed_by_user') {
                alert('Error al autenticar con Google: ' + (tokenResponse.error_description || tokenResponse.error));
            }
            return;
        }

        if (tokenResponse.access_token) {
            enviarAutenticacionGoogle({ access_token: tokenResponse.access_token });
        } else {
            setGoogleButtonsLoading(false);
        }
    }

    // Respuesta del flujo Google One Tap / ID Token (si aplica)
    function handleGoogleCallback(response) {
        if (!response || !response.credential) {
            return;
        }
        enviarAutenticacionGoogle({ credential: response.credential });
    }

    // Inicialización de librerías de Google
    function initGoogleServices() {
        const clientId = window.GOOGLE_CLIENT_ID;
        if (!clientId) {
            console.warn('Google Client ID no está configurado.');
            return;
        }

        if (typeof google === 'undefined' || !google.accounts) {
            return;
        }

        // 1. Inicializar cliente OAuth 2.0 (Diseñado para botones personalizados)
        if (google.accounts.oauth2 && !tokenClient) {
            try {
                tokenClient = google.accounts.oauth2.initTokenClient({
                    client_id: clientId,
                    scope: 'email profile openid',
                    callback: handleTokenResponse
                });
            } catch (err) {
                console.error('Error inicializando Google Token Client:', err);
            }
        }

        // 2. Inicializar Google Identity Services (One Tap complementario)
        if (google.accounts.id && !googleInitialized) {
            try {
                google.accounts.id.initialize({
                    client_id: clientId,
                    callback: handleGoogleCallback,
                    auto_select: false,
                    cancel_on_tap_outside: true
                });
                googleInitialized = true;
            } catch (err) {
                console.error('Error inicializando Google Identity Services:', err);
            }
        }
    }

    // Disponible globalmente para el callback onload del script de Google
    window.initGoogleServices = initGoogleServices;

    // Inicialización inmediata y al cargar ventana
    initGoogleServices();
    window.addEventListener('load', initGoogleServices);

    // Manejador del clic en el botón de Google
    function triggerGoogleAuth(e) {
        if (e) e.preventDefault();

        const clientId = window.GOOGLE_CLIENT_ID;
        if (!clientId) {
            alert('Error: El Client ID de Google no está configurado en el servidor.');
            return;
        }

        if (typeof google === 'undefined' || !google.accounts) {
            alert('Cargando servicios de Google... Si tienes un bloqueador de anuncios o privacidad activo, permite accounts.google.com.');
            initGoogleServices();
            return;
        }

        // Si el cliente no se ha inicializado aún, crearlo
        if (!tokenClient && google.accounts.oauth2) {
            try {
                tokenClient = google.accounts.oauth2.initTokenClient({
                    client_id: clientId,
                    scope: 'email profile openid',
                    callback: handleTokenResponse
                });
            } catch (err) {
                console.error('Error al inicializar Token Client:', err);
            }
        }

        if (tokenClient) {
            setGoogleButtonsLoading(true, 'Abriendo Google...');
            // Abre de inmediato el diálogo popup oficial de Google para elegir cuenta
            try {
                tokenClient.requestAccessToken({ prompt: 'select_account' });
            } catch (popupErr) {
                console.error('Error solicitando token de acceso:', popupErr);
                setGoogleButtonsLoading(false);
                alert('No se pudo abrir la ventana de Google. Por favor, revisa que los popups no estén bloqueados.');
            }
        } else if (google.accounts.id) {
            google.accounts.id.prompt();
        }
    }

    // Asignar los botones de Google (Login y Registro)
    const btnGoogleLogin = document.getElementById('btn-google-login');
    const btnGoogleRegister = document.getElementById('btn-google-register');

    if (btnGoogleLogin) {
        btnGoogleLogin.addEventListener('click', triggerGoogleAuth);
    }
    if (btnGoogleRegister) {
        btnGoogleRegister.addEventListener('click', triggerGoogleAuth);
    }

    // Botones de Facebook (mantener aviso informativo)
    const btnFbLogin = document.getElementById('btn-facebook-login');
    const btnFbRegister = document.getElementById('btn-facebook-register');

    [btnFbLogin, btnFbRegister].forEach(btn => {
        if (btn) {
            btn.addEventListener('click', (e) => {
                e.preventDefault();
                alert('El inicio de sesión mediante Facebook estará disponible próximamente en StockMaster POS.');
            });
        }
    });
});