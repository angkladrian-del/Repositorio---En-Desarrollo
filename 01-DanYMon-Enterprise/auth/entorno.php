<?php
// auth/entorno.php - Cargador único de variables de entorno desde el archivo .env
// StockMaster POS — Enterprise Environment Loader
if (basename($_SERVER['PHP_SELF'] ?? '') === basename(__FILE__)) {
    http_response_code(403);
    exit('Acceso directo no permitido.');
}

if (!function_exists('cargarVariablesEntorno')) {
    /**
     * Lee el archivo .env de la raíz del proyecto y define las variables que aún no existen.
     * Una variable ya definida (con valor) en el entorno del contenedor/SO nunca se sobrescribe.
     */
    function cargarVariablesEntorno(?string $rutaArchivo = null): void {
        static $yaCargado = false;
        if ($yaCargado) {
            return;
        }
        $yaCargado = true;

        $rutaArchivo = $rutaArchivo ?? dirname(__DIR__) . '/.env';
        if (!file_exists($rutaArchivo)) {
            return;
        }

        foreach (file($rutaArchivo, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $linea) {
            $linea = trim($linea);
            $esComentario = $linea === '' || str_starts_with($linea, '#');
            if ($esComentario || !str_contains($linea, '=')) {
                continue;
            }

            [$clave, $valor] = array_map('trim', explode('=', $linea, 2));
            if ((str_starts_with($valor, '"') && str_ends_with($valor, '"')) ||
                (str_starts_with($valor, "'") && str_ends_with($valor, "'"))) {
                $valor = substr($valor, 1, -1);
            }
            $yaDefinida = getenv($clave) !== false && getenv($clave) !== '';
            if ($clave === '' || $yaDefinida) {
                continue;
            }

            putenv("$clave=$valor");
            $_ENV[$clave] = $valor;
        }
    }
}

if (!function_exists('leerVariableEntorno')) {
    /**
     * Devuelve el valor de una variable de entorno buscando en getenv(), $_ENV y $_SERVER.
     */
    function leerVariableEntorno(string $clave, string $valorPorDefecto = ''): string {
        $valor = getenv($clave);
        if ($valor === false || $valor === '') {
            $valor = $_ENV[$clave] ?? ($_SERVER[$clave] ?? '');
        }
        $valor = is_scalar($valor) ? (string) $valor : '';
        return $valor !== '' ? $valor : $valorPorDefecto;
    }
}

if (!function_exists('leerPrimeraVariableEntorno')) {
    /**
     * Devuelve el primer valor no vacío entre una lista de claves de entorno (con respaldo insensible a mayúsculas).
     */
    function leerPrimeraVariableEntorno(array $claves, string $valorPorDefecto = ''): string {
        foreach ($claves as $clave) {
            $valor = leerVariableEntorno((string) $clave, '');
            if ($valor !== '') {
                return $valor;
            }
        }

        $mapaMinusculas = [];
        $fuentes = [];
        $envGlobal = getenv();
        if (is_array($envGlobal)) {
            $fuentes[] = $envGlobal;
        }
        if (isset($_ENV) && is_array($_ENV)) {
            $fuentes[] = $_ENV;
        }
        if (isset($_SERVER) && is_array($_SERVER)) {
            $fuentes[] = $_SERVER;
        }
        foreach ($fuentes as $fuente) {
            foreach ($fuente as $k => $v) {
                $lk = strtolower((string) $k);
                if (!isset($mapaMinusculas[$lk]) && is_scalar($v) && (string) $v !== '') {
                    $mapaMinusculas[$lk] = (string) $v;
                }
            }
        }

        foreach ($claves as $clave) {
            $lk = strtolower((string) $clave);
            if (isset($mapaMinusculas[$lk])) {
                return $mapaMinusculas[$lk];
            }
        }

        return $valorPorDefecto;
    }
}

cargarVariablesEntorno();
