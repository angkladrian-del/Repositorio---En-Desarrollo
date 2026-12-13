<?php
// auth/config_mail.php - Configuración del Servidor de Correo Electrónico (SMTP)
// Configurado para StockMaster POS con servidor oficial de Google SMTP.

if (!defined('MAIL_METODO')) {
    define('MAIL_METODO', 'smtp'); // Modo SMTP activo
    define('SMTP_HOST', 'smtp.gmail.com');
    define('SMTP_PUERTO', 587); // Puerto estándar seguro TLS
    define('SMTP_SEGURIDAD', 'tls'); // Cifrado TLS
    define('SMTP_USUARIO',   getenv('SMTP_USUARIO')   ?: '');  // ← Se configura en el panel Cloud / .env
    define('SMTP_PASSWORD',  getenv('SMTP_PASSWORD')  ?: '');  // ← Se configura en el panel Cloud / .env
    define('MAIL_REMITENTE_EMAIL', getenv('SMTP_USUARIO') ?: '');
    define('MAIL_REMITENTE_NOMBRE', 'StockMaster POS');
}
