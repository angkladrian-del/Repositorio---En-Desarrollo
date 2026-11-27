<?php
/**
 * 01-DanYMon-Enterprise/src-samples/ui/cargador_css_sample.php
 * Muestra Arquitectónica: Cargador Adaptativo Zero-FOUC por Perfil de Viewport
 *
 * Perfiles separados por media queries estándar W3C (sin User-Agent sniffing):
 * - CSSP: Escritorio (> 1024px)
 * - CSST: Tablet (769px a 1024px)
 * - CSSM: Móvil (<= 768px o apaisado compacto)
 */

function renderAdaptiveCssTags(array $modules, string $cssBaseUrl = 'css/', string $version = '1.0.0'): string
{
    $profiles = [
        'CSSP' => 'screen and (min-width: 1025px)',
        'CSST' => 'screen and (min-width: 769px) and (max-width: 1024px) and (min-height: 501px)',
        'CSSM' => 'screen and (max-width: 768px), screen and (max-height: 500px) and (max-width: 960px)',
    ];

    $tags = [];
    foreach ($modules as $mod) {
        $cleanMod = preg_replace('/[^a-zA-Z0-9_-]/', '', $mod);
        if ($cleanMod === '') {
            continue;
        }
        foreach ($profiles as $profile => $mediaQuery) {
            $href = htmlspecialchars("{$cssBaseUrl}{$profile}/{$cleanMod}.css?v={$version}", ENT_QUOTES, 'UTF-8');
            $media = htmlspecialchars($mediaQuery, ENT_QUOTES, 'UTF-8');
            $tags[] = "<link rel=\"stylesheet\" href=\"{$href}\" media=\"{$media}\" data-perfil=\"{$profile}\">";
        }
    }

    return implode("\n", $tags);
}
