<?php
    // auth/acceso.php - Portal de Acceso Seguro (Login / Registro)
    require_once __DIR__ . '/seguridad.php';
    iniciarSesionSegura();
    aplicarCabecerasAntiCacheDinamico();

    // Verificamos si el usuario ya tiene una sesión activa.
    if (isset($_SESSION['usuario'])) {
        header('Location: ../index.php');
        exit();
    }

    $alertaFlash = obtenerMensajeFlash();

    // Verificar estado de conexión con MySQL
    require_once __DIR__ . '/conexion.php';
    $mysqlOffline = (!$conectado || !$conexion);

    // Cargar configuración del Client ID de Google
    require_once __DIR__ . '/config_google.php';
?>
<!DOCTYPE html>
<html lang="es-mx">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Acceso - StockMaster POS</title>
    <?php
        $archivosCss = ['styles', 'forms', 'auth-recovery'];
        include __DIR__ . '/../componentes/cargador_css.php';
    ?>
    <?php if (defined('GOOGLE_CLIENT_ID') && GOOGLE_CLIENT_ID !== '' && !esValorCredencialInvalido(GOOGLE_CLIENT_ID)): ?>
    <!-- Google Identity Services SDK -->
    <script id="google-gsi-sdk" src="https://accounts.google.com/gsi/client" async defer></script>
    <?php endif; ?>
    <script <?php echo function_exists('atributoNonceCSP') ? atributoNonceCSP() : ''; ?>>
        window.GOOGLE_CLIENT_ID = <?php echo json_encode(GOOGLE_CLIENT_ID, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
    </script>
</head>
<body class="body-acceso">
    
    <!-- Botón para regresar al inicio. -->
    <div class="btn-regreso-container"><a href="../index.php" class="btn-regreso">Regresar al Inicio</a></div>

    <!-- Contenedor principal del slider de formularios. -->
    <div class="slider-container" id="slider-container"> 
        <!-- Selector táctil de pestañas visible solo en perfil móvil (CSSM) -->
        <div class="auth-mobile-switcher" role="tablist" aria-label="Cambiar entre Iniciar Sesión y Registrarse">
            <button type="button" class="btn-tab-auth activo" id="tab-btn-login" role="tab" aria-selected="true">Iniciar Sesión</button>
            <button type="button" class="btn-tab-auth" id="tab-btn-register" role="tab" aria-selected="false">Registrarse</button>
        </div>
        
        <!-- Formulario de Registro -->
        <div class="form-panel sign-up-panel">
            <form action="registro.php" method="post" id="registro-form">
                <?php echo campoTokenCSRF(); ?>
                <input type="text" name="hp_field" style="display:none !important;" tabindex="-1" autocomplete="off">
                <div class="form-logo">
                    <img src="../Logos/logo.svg" alt="StockMaster Logo" class="logo-img-form" style="max-height: 48px; width: auto;">
                </div>
                <h2>Crear una cuenta</h2>

                <?php if ($alertaFlash && ($_GET['action'] ?? '') === 'register'): ?>
                    <div class="alerta-box <?php echo htmlspecialchars($alertaFlash['tipo']); ?>" style="margin-bottom: 12px; font-size: 12.5px; padding: 10px 12px;">
                        <div><?php echo htmlspecialchars($alertaFlash['mensaje']); ?></div>
                    </div>
                <?php endif; ?>

                <div class="input-group">
                    <input type="text" name="username" placeholder="Nombre de Usuario" required maxlength="100">
                </div>
                <div class="input-group">
                    <input type="email" name="email" placeholder="Correo electrónico" required maxlength="190">
                </div>
                <div class="input-group">
                    <input type="password" id="reg-password" name="password" placeholder="Contraseña (mínimo 12 caracteres)" minlength="12" maxlength="128" required>
                </div>
                <div class="input-group">
                    <input type="password" id="confirm-password" name="confirm-password" placeholder="Confirmar contraseña" minlength="12" maxlength="128" required>
                </div>
                <button type="submit" class="btn-form">Registrarse</button>

                <!-- Inicio de Sesión / Registro Social -->
                <div class="social-divider">
                    <span>O registrarse con</span>
                </div>
                <div class="social-container">
                    <button type="button" class="btn-social google" id="btn-google-register">
                        <svg width="18" height="18" viewBox="0 0 24 24">
                            <path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/>
                            <path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/>
                            <path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.06H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.94l2.85-2.22.81-.63z"/>
                            <path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.06l3.66 2.84c.87-2.6 3.3-4.52 6.16-4.52z"/>
                        </svg>
                        <span>Google</span>
                    </button>
                    <button type="button" class="btn-social facebook" id="btn-facebook-register">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="#1877F2">
                            <path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/>
                        </svg>
                        <span>Facebook</span>
                    </button>
                </div>
            </form>
        </div>

        <!-- Formulario de Inicio de Sesión. -->
        <div class="form-panel sign-in-panel">
            <form action="sesion.php" method="post" id="login-form">
                <?php echo campoTokenCSRF(); ?>
                <input type="text" name="hp_field" style="display:none !important;" tabindex="-1" autocomplete="off">
                <div class="form-logo">
                    <img src="../Logos/logo.svg" alt="StockMaster Logo" class="logo-img-form" style="max-height: 48px; width: auto;">
                </div>
                <h2>Iniciar Sesión</h2>

                <?php if ($alertaFlash && ($_GET['action'] ?? '') !== 'register'): ?>
                    <div class="alerta-box <?php echo htmlspecialchars($alertaFlash['tipo']); ?>" style="margin-bottom: 12px; font-size: 12.5px; padding: 10px 12px;">
                        <div><?php echo htmlspecialchars($alertaFlash['mensaje']); ?></div>
                    </div>
                <?php endif; ?>

                <?php if ($mysqlOffline): ?>
                    <div style="margin-bottom: 14px; padding: 10px 14px; background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 8px; color: #1e40af; font-size: 12.5px; line-height: 1.5; text-align: left;">
                        <strong>ℹ️ Base de datos no inicializada:</strong><br>
                        Si es tu primera vez usando la plantilla, ejecuta el <a href="../install.php" style="color: #1d4ed8; font-weight: 700; text-decoration: underline;">Asistente de Instalación (install.php)</a> para configurar tu conexión y cargar los datos demo, o verifica tu archivo <code>.env</code>.
                    </div>
                <?php endif; ?>

                <!-- Demo Credentials Helper para Compradores / Evaluadores -->
                <div class="demo-credentials-box" style="margin-bottom: 16px; padding: 10px 14px; background: rgba(59, 130, 246, 0.08); border: 1px dashed rgba(59, 130, 246, 0.35); border-radius: 10px; font-size: 12px; text-align: left; width: 100%; box-sizing: border-box;">
                    <div style="font-weight: 700; color: #1d4ed8; margin-bottom: 6px; display: flex; align-items: center; justify-content: space-between;">
                        <span>⚡ Acceso Demo Rápido:</span>
                        <span style="font-size: 10px; background: #3b82f6; color: #fff; padding: 2px 6px; border-radius: 4px; font-weight: 600;">1-Click</span>
                    </div>
                    <div style="display: flex; gap: 8px;">
                        <button type="button" class="btn-demo-quick" data-demo-email="admin@demo.com" data-demo-pass="Admin123!" style="flex: 1; padding: 6px 8px; font-size: 11.5px; font-weight: 600; background: #fff; border: 1px solid #bfdbfe; border-radius: 6px; color: #1e40af; cursor: pointer; transition: all 0.2s;">
                            👑 Admin Demo
                        </button>
                        <button type="button" class="btn-demo-quick" data-demo-email="usuario@demo.com" data-demo-pass="Admin123!" style="flex: 1; padding: 6px 8px; font-size: 11.5px; font-weight: 600; background: #fff; border: 1px solid #bfdbfe; border-radius: 6px; color: #1e40af; cursor: pointer; transition: all 0.2s;">
                            👤 Usuario Demo
                        </button>
                    </div>
                </div>

                <div class="input-group">
                    <input type="email" id="login-email" name="email" placeholder="Correo electrónico" required maxlength="190">
                </div>
                <div class="input-group">
                    <input type="password" id="login-password" name="password" placeholder="Contraseña" required maxlength="128">
                </div>
                <div class="forgot-password-wrapper" style="display: flex; justify-content: flex-end; margin-top: -8px; margin-bottom: 16px;">
                    <a href="../accounts/recuperar.php" class="enlace-olvido" style="font-size: 13px; color: var(--color-texto-suave); text-decoration: none; font-weight: 600; transition: color 0.2s;">¿Olvidaste tu contraseña?</a>
                </div>
                <button type="submit" class="btn-form">Iniciar Sesión</button>

                <!-- Inicio de Sesión / Registro Social -->
                <div class="social-divider">
                    <span>O iniciar sesión con</span>
                </div>
                <div class="social-container">
                    <button type="button" class="btn-social google" id="btn-google-login">
                        <svg width="18" height="18" viewBox="0 0 24 24">
                            <path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/>
                            <path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/>
                            <path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.06H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.94l2.85-2.22.81-.63z"/>
                            <path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.06l3.66 2.84c.87-2.6 3.3-4.52 6.16-4.52z"/>
                        </svg>
                        <span>Google</span>
                    </button>
                    <button type="button" class="btn-social facebook" id="btn-facebook-login">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="#1877F2">
                            <path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/>
                        </svg>
                        <span>Facebook</span>
                    </button>
                </div>
            </form>
        </div>

        <!-- Panel deslizante interactivo con diseño Enterprise StockMaster POS -->
        <div class="overlay-container">
            <div class="overlay">
                
                <!-- Panel Izquierdo: Vista para invitar a Iniciar Sesión cuando está en Registro -->
                <div class="overlay-panel overlay-left">
                    <div class="svg-background">
                        <svg class="tech-pattern-svg" viewBox="0 0 450 740" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <defs>
                                <linearGradient id="glowGrad1" x1="0%" y1="0%" x2="100%" y2="100%">
                                    <stop offset="0%" stop-color="#3b82f6" stop-opacity="0.35"/>
                                    <stop offset="100%" stop-color="#1d4ed8" stop-opacity="0.05"/>
                                </linearGradient>
                            </defs>
                            <circle cx="225" cy="200" r="160" fill="url(#glowGrad1)" filter="blur(30px)"/>
                            <circle cx="225" cy="200" r="110" stroke="rgba(255,255,255,0.18)" stroke-width="2"/>
                            <circle cx="225" cy="200" r="70" stroke="rgba(255,255,255,0.25)" stroke-width="1.5" stroke-dasharray="8 8"/>
                            <!-- Icono Isométrico de Almacén/Caja -->
                            <path d="M225 155 L265 178 L225 201 L185 178 Z" fill="rgba(255,255,255,0.4)" stroke="#ffffff" stroke-width="2"/>
                            <path d="M185 178 L225 201 V245 L185 222 Z" fill="rgba(255,255,255,0.25)" stroke="#ffffff" stroke-width="2"/>
                            <path d="M265 178 L225 201 V245 L265 222 Z" fill="rgba(255,255,255,0.18)" stroke="#ffffff" stroke-width="2"/>
                            <circle cx="80" cy="520" r="90" stroke="rgba(255,255,255,0.08)" stroke-width="2"/>
                            <circle cx="370" cy="580" r="120" stroke="rgba(255,255,255,0.06)" stroke-width="2" stroke-dasharray="10 10"/>
                        </svg>
                    </div>
                    <div class="overlay-texto">
                        <div style="display:inline-block; padding: 4px 12px; background: rgba(59, 130, 246, 0.25); border: 1px solid rgba(147, 197, 253, 0.4); border-radius: 20px; font-size: 11px; font-weight: 700; color: #93c5fd; letter-spacing: 0.5px; text-transform: uppercase; margin-bottom: 12px;">StockMaster POS</div>
                        <h2>¡Bienvenido de nuevo!</h2>
                        <p>Inicia sesión con tus credenciales para acceder a la gestión de inventario, kardex y punto de venta.</p>
                        <button class="btn-form btn-fantasma" id="signIn">Iniciar Sesión</button>
                    </div>
                </div>

                <!-- Panel Derecho: Vista para invitar a Registrarse cuando está en Login -->
                <div class="overlay-panel overlay-right">
                    <div class="svg-background">
                        <svg class="tech-pattern-svg" viewBox="0 0 450 740" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <defs>
                                <linearGradient id="glowGrad2" x1="0%" y1="0%" x2="100%" y2="100%">
                                    <stop offset="0%" stop-color="#2563eb" stop-opacity="0.30"/>
                                    <stop offset="100%" stop-color="#0284c7" stop-opacity="0.05"/>
                                </linearGradient>
                            </defs>
                            <circle cx="225" cy="200" r="160" fill="url(#glowGrad2)" filter="blur(30px)"/>
                            <rect x="165" y="140" width="120" height="120" rx="28" stroke="rgba(255,255,255,0.22)" stroke-width="2"/>
                            <path d="M195 200 L215 220 L255 180" stroke="#ffffff" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
                            <circle cx="90" cy="500" r="110" stroke="rgba(255,255,255,0.08)" stroke-width="2" stroke-dasharray="12 12"/>
                            <circle cx="360" cy="460" r="70" stroke="rgba(255,255,255,0.07)" stroke-width="2"/>
                        </svg>
                    </div>
                    <div class="overlay-texto">
                        <div style="display:inline-block; padding: 4px 12px; background: rgba(59, 130, 246, 0.25); border: 1px solid rgba(147, 197, 253, 0.4); border-radius: 20px; font-size: 11px; font-weight: 700; color: #93c5fd; letter-spacing: 0.5px; text-transform: uppercase; margin-bottom: 12px;">Enterprise Starter Kit</div>
                        <h2>¡Hola, Amigo!</h2>
                        <p>Crea tu cuenta de acceso o utiliza las credenciales demo para explorar todas las funciones del sistema.</p>
                        <button class="btn-form btn-fantasma" id="signUp">Registrarse</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Script para la lógica de acceso y validaciones. -->
    <script src="../js/acceso.js?v=<?php echo defined('STOCKMASTER_APP_VERSION') ? STOCKMASTER_APP_VERSION : '3.0.0'; ?>"></script>
    <script src="../js/activity-logger.js"></script>
    <script <?php echo function_exists('atributoNonceCSP') ? atributoNonceCSP() : ''; ?>>
        function llenarCredenciales(correo, clave) {
            const emailInput = document.getElementById('login-email');
            const passInput = document.getElementById('login-password');
            if (emailInput && passInput) {
                emailInput.value = correo;
                passInput.value = clave;
                emailInput.focus();
            }
        }
        document.addEventListener('click', (e) => {
            const btn = e.target.closest('[data-demo-email]');
            if (btn) llenarCredenciales(btn.dataset.demoEmail || '', btn.dataset.demoPass || '');
        });
        const gsiEl = document.getElementById('google-gsi-sdk');
        if (gsiEl) {
            gsiEl.addEventListener('load', () => {
                if (typeof window.initGoogleServices === 'function') window.initGoogleServices();
            });
        }
    </script>
</body>
</html>
