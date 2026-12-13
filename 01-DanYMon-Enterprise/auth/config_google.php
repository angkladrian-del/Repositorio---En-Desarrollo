<?php
// auth/config_google.php - Configuración de Google OAuth para StockMaster POS

// ─── Cargador de .env para entorno local XAMPP ──────────────────────────────
// En producción (Docker / Cloud PaaS) las variables ya llegan como env vars del sistema.
// En XAMPP local no hay env vars, así que las leemos del archivo .env.
$_envPathGoogle = dirname(__DIR__) . '/.env';
if (file_exists($_envPathGoogle)) {
    foreach (file($_envPathGoogle, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $_lineaG) {
        $_lineaG = trim($_lineaG);
        if ($_lineaG === '' || str_starts_with($_lineaG, '#')) continue;
        if (str_contains($_lineaG, '=')) {
            [$_claveG, $_valorG] = explode('=', $_lineaG, 2);
            $_claveG = trim($_claveG);
            $_valorG = trim($_valorG);
            if ($_claveG !== '' && (getenv($_claveG) === false || getenv($_claveG) === '')) {
                putenv("$_claveG=$_valorG");
                $_ENV[$_claveG] = $_valorG;
            }
        }
    }
}
unset($_envPathGoogle, $_lineaG, $_claveG, $_valorG);
// ────────────────────────────────────────────────────────────────────────────

if (!defined('GOOGLE_CLIENT_ID')) {
    // En producción: viene de la variable de entorno del panel Cloud / Docker
    // En local XAMPP: viene del .env cargado arriba
    $gClientId = getenv('GOOGLE_CLIENT_ID');
    if (!$gClientId && isset($_ENV['GOOGLE_CLIENT_ID'])) {
        $gClientId = $_ENV['GOOGLE_CLIENT_ID'];
    }
    define('GOOGLE_CLIENT_ID', $gClientId ?: '');
}
?>
