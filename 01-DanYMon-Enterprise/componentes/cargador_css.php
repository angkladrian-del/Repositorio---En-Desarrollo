<?php
/**
 * componentes/cargador_css.php - Cargador Inteligente y Adaptativo de Estilos CSS
 * StockMaster POS — Enterprise Responsive Architecture (2016–2026)
 *
 * Perfiles CSS mutuamente excluyentes según viewport (cero colisiones / Zero-FOUC):
 * - CSSM: Celulares (<= 599px, o apaisados <= 1000px con alto <= 550px)
 * - CSST: Tablets y dispositivos solo-táctiles horizontales (600px a 1024px, o >= 1025px con pointer: coarse)
 * - CSSP: Escritorio (>= 1025px con puntero fino) o modo escritorio solicitado en navegador móvil
 *
 * @var array<string>|null $archivosCss Lista de módulos CSS a cargar (ej. ['styles', 'app-enterprise', 'forms'])
 */
if (basename($_SERVER['PHP_SELF'] ?? '') === basename(__FILE__)) {
    http_response_code(403);
    exit('Acceso directo no permitido.');
}

if (!defined('APP_VERSION')) {
    define('APP_VERSION', defined('STOCKMASTER_APP_VERSION') ? STOCKMASTER_APP_VERSION : '3.0.0');
}

/**
 * Determina el perfil de pantalla en servidor (SSR) desde la cookie 'app_perfil_pantalla'
 * con validación estricta de lista blanca. Cero User-Agent sniffing.
 * @return 'CSSM'|'CSST'|'CSSP'|'AUTO'
 */
if (!function_exists('determinarPerfilPantallaPHP')) {
    function determinarPerfilPantallaPHP(): string {
        $perfilCookie = $_COOKIE['app_perfil_pantalla'] ?? '';
        if (is_string($perfilCookie) && in_array($perfilCookie, ['CSSM', 'CSST', 'CSSP'], true)) {
            return $perfilCookie;
        }
        return 'AUTO';
    }
}

// Calcular ruta relativa segura (solo prefijos locales '../') hacia css/ y js/
$prefijoRelativo = '';
if (isset($rutaBase) && is_string($rutaBase) && preg_match('/^(?:\.\.\/)*$/', $rutaBase)) {
    $prefijoRelativo = $rutaBase;
} else {
    $dirRaiz = strtolower(str_replace('\\', '/', (string)realpath(__DIR__ . '/..')));
    $scriptFile = !empty($_SERVER['SCRIPT_FILENAME']) ? $_SERVER['SCRIPT_FILENAME'] : '';
    $scriptDir  = strtolower(str_replace('\\', '/', (string)realpath(dirname($scriptFile))));
    if ($dirRaiz !== '' && $scriptDir !== '' && strpos($scriptDir, $dirRaiz) === 0) {
        $rel = trim(substr($scriptDir, strlen($dirRaiz)), '/');
        $depth = ($rel === '') ? 0 : (substr_count($rel, '/') + 1);
        $prefijoRelativo = str_repeat('../', $depth);
    } elseif (file_exists('componentes/cargador_css.php')) {
        $prefijoRelativo = '';
    } elseif (file_exists('../componentes/cargador_css.php')) {
        $prefijoRelativo = '../';
    } elseif (file_exists('../../componentes/cargador_css.php')) {
        $prefijoRelativo = '../../';
    } else {
        $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
        if (preg_match('#/(auth|Inventario|accounts|respaldos|mantenimiento|frame|MenuLateral)/#i', $scriptName)) {
            $prefijoRelativo = '../';
        }
    }
}
$rutaBase = $prefijoRelativo;

$rutaCssBase = $prefijoRelativo . 'css/';
$rutaJsBase  = $prefijoRelativo . 'js/';
$versionCss  = APP_VERSION;

// Media queries mutuamente excluyentes (2016–2026)
$mediaCSSP = 'screen and (min-width: 1025px) and (pointer: fine)';
$mediaCSST = 'screen and (min-width: 600px) and (max-width: 1024px) and (min-height: 551px), screen and (min-width: 1001px) and (max-width: 1024px), screen and (min-width: 1025px) and (pointer: coarse)';
$mediaCSSM = 'screen and (max-width: 599px), screen and (max-width: 1000px) and (max-height: 550px)';

$GLOBALS['APP_CSS_MEDIAS'] = [
    'CSSP' => $mediaCSSP,
    'CSST' => $mediaCSST,
    'CSSM' => $mediaCSSM,
];
if (!isset($GLOBALS['APP_CSS_CARGADOS']) || !is_array($GLOBALS['APP_CSS_CARGADOS'])) {
    $GLOBALS['APP_CSS_CARGADOS'] = [];
}

$modulos = isset($archivosCss) && is_array($archivosCss) && !empty($archivosCss)
    ? $archivosCss
    : ['styles', 'app-enterprise'];

?>
<!-- Tokens Base Responsivos y Áreas Seguras -->
<link rel="stylesheet" href="<?php echo htmlspecialchars($rutaCssBase . 'base/variables.css?v=' . $versionCss, ENT_QUOTES, 'UTF-8'); ?>">

<?php
$docRoot = dirname(__DIR__);
foreach ($modulos as $modulo):
    if (!is_string($modulo)) continue;
    $nombreBase = preg_replace('/\.css$/i', '', trim($modulo));
    // Lista blanca estricta anti path-traversal (solo letras, números, guion y guion bajo)
    if (!preg_match('/^[a-zA-Z0-9_-]+$/', $nombreBase) || !empty($GLOBALS['APP_CSS_CARGADOS'][$nombreBase])) {
        continue;
    }
    $GLOBALS['APP_CSS_CARGADOS'][$nombreBase] = true;

    $archivoP    = "{$rutaCssBase}CSSP/{$nombreBase}.css";
    $archivoT    = "{$rutaCssBase}CSST/{$nombreBase}.css";
    $archivoM    = "{$rutaCssBase}CSSM/{$nombreBase}.css";
    $archivoRaiz = "{$rutaCssBase}{$nombreBase}.css";

    $existeP    = is_file("{$docRoot}/css/CSSP/{$nombreBase}.css");
    $existeT    = is_file("{$docRoot}/css/CSST/{$nombreBase}.css");
    $existeM    = is_file("{$docRoot}/css/CSSM/{$nombreBase}.css");
    $existeRaiz = is_file("{$docRoot}/css/{$nombreBase}.css");

    $tienePerfiles = ($existeP || $existeT || $existeM);
    $moduloEsc = htmlspecialchars($nombreBase, ENT_QUOTES, 'UTF-8');
?>
    <?php if ($tienePerfiles): ?>
        <?php if ($existeP || $existeRaiz): ?>
            <link rel="stylesheet" href="<?php echo htmlspecialchars(($existeP ? $archivoP : $archivoRaiz) . '?v=' . $versionCss, ENT_QUOTES, 'UTF-8'); ?>" media="<?php echo $mediaCSSP; ?>" data-perfil="CSSP" data-modulo="<?php echo $moduloEsc; ?>">
        <?php endif; ?>
        <?php if ($existeT || $existeRaiz): ?>
            <link rel="stylesheet" href="<?php echo htmlspecialchars(($existeT ? $archivoT : $archivoRaiz) . '?v=' . $versionCss, ENT_QUOTES, 'UTF-8'); ?>" media="<?php echo $mediaCSST; ?>" data-perfil="CSST" data-modulo="<?php echo $moduloEsc; ?>">
        <?php endif; ?>
        <?php if ($existeM || $existeRaiz): ?>
            <link rel="stylesheet" href="<?php echo htmlspecialchars(($existeM ? $archivoM : $archivoRaiz) . '?v=' . $versionCss, ENT_QUOTES, 'UTF-8'); ?>" media="<?php echo $mediaCSSM; ?>" data-perfil="CSSM" data-modulo="<?php echo $moduloEsc; ?>">
        <?php endif; ?>
    <?php elseif ($existeRaiz): ?>
        <link rel="stylesheet" href="<?php echo htmlspecialchars($archivoRaiz . '?v=' . $versionCss, ENT_QUOTES, 'UTF-8'); ?>" data-modulo="<?php echo $moduloEsc; ?>">
    <?php endif; ?>
<?php endforeach; ?>

<!-- Motor Seguro de Detección de Pantalla (2016–2026 + Modo Escritorio Móvil) -->
<script src="<?php echo htmlspecialchars($rutaJsBase . 'detector-pantalla.js?v=' . $versionCss, ENT_QUOTES, 'UTF-8'); ?>"></script>
