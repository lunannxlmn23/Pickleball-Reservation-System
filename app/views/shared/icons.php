<?php

/**
 * Shared minimalist SVG icon system and brand mark for PickleReserve.
 * Uniform 24x24 viewBox, 1.75px rounded strokes, zero external icon-font dependencies.
 */

if (!function_exists('pr_brand_mark')) {
    function pr_brand_mark(string $variant = 'dark'): string
    {
        $isLightSurface = $variant === 'light';
        $tileFill = $isLightSurface ? '#143D2B' : '#174934';
        $tileStroke = $isLightSurface ? '#1E6044' : 'rgba(255, 255, 255, 0.22)';
        $paddle = '#FFFFFF';
        $ball = '#C7E84B';

        return '<span class="pr-brand-mark pr-brand-mark--' . htmlspecialchars($variant, ENT_QUOTES, 'UTF-8') . '" aria-hidden="true">'
            . '<svg viewBox="0 0 40 40" fill="none" xmlns="http://www.w3.org/2000/svg">'
            . '<rect x="1" y="1" width="38" height="38" rx="10.5" fill="' . $tileFill . '"/>'
            . '<rect x="1.75" y="1.75" width="36.5" height="36.5" rx="9.75" stroke="' . $tileStroke . '" stroke-width="1"/>'
            . '<g transform="translate(7.5 7.5) scale(1.04)">'
            . '<path fill="' . $paddle . '" d="M9.3 17.375q-1 0-1.937-.375t-1.688-1.125l-3.8-3.775q-.425-.425-.65-.987T1 9.975t.225-1.137t.65-.988L5.85 3.875q.425-.425.988-.65T7.974 3t1.138.225t.987.65l3.775 3.8q.75.75 1.125 1.688t.375 1.937q0 .9-.312 1.788T14.1 14.7l5.175 5.175q.3.3.3.713t-.3.712t-.7.3t-.7-.3L12.7 16.125q-.725.65-1.612.95t-1.788.3"/>'
            . '<path fill="' . $ball . '" d="M19.5 9q-1.45 0-2.475-1.025T16 5.5t1.025-2.475T19.5 2t2.475 1.025T23 5.5t-1.025 2.475T19.5 9"/>'
            . '</g>'
            . '</svg>'
            . '</span>';
    }
}

if (!function_exists('pr_icon')) {
    function pr_icon(string $name, string $class = 'pr-icon', string $ariaLabel = ''): string
    {
        static $paths = [
            'grid' => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
            'calendar' => '<rect x="3" y="4.5" width="18" height="16.5" rx="2"/><path d="M16 2.5v4M8 2.5v4M3 9.5h18"/>',
            'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3.2 2"/>',
            'map-pin' => '<path d="M20 10c0 5-8 11-8 11S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.75"/>',
            'court' => '<rect x="2.5" y="4.5" width="19" height="15" rx="1.5"/><path d="M12 4.5v15M7.5 4.5v15M16.5 4.5v15M2.5 12H7.5M16.5 12h5"/>',
            'paddle' => '<path d="M14.2 4.2a5.5 5.5 0 0 1 5.6 9.3l-3.7 3.7a2 2 0 0 1-2.8 0l-2.5-2.5a2 2 0 0 1 0-2.8l3.4-7.7Z"/><path d="m10.5 15.5-5 5"/><circle cx="18.5" cy="18.5" r="2.2"/>',
            'users' => '<path d="M16 20v-1.8a3.7 3.7 0 0 0-3.7-3.7H6.7A3.7 3.7 0 0 0 3 18.2V20"/><circle cx="9.5" cy="7.5" r="3.5"/><path d="M21 20v-1.8a3.7 3.7 0 0 0-2.6-3.54M15.5 4.1a3.5 3.5 0 0 1 0 6.8"/>',
            'user' => '<path d="M19 20v-1.8A4.2 4.2 0 0 0 14.8 14H9.2A4.2 4.2 0 0 0 5 18.2V20"/><circle cx="12" cy="7.5" r="3.75"/>',
            'user-circle' => '<circle cx="12" cy="12" r="9.5"/><circle cx="12" cy="9.2" r="3"/><path d="M6.8 18.8a6 6 0 0 1 10.4 0"/>',
            'chart' => '<path d="M4 20V11M10 20V5M16 20v-7M21 20H3"/>',
            'settings' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9c.26.6.85 1 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1Z"/>',
            'log-out' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/>',
            'log-in' => '<path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><path d="M10 17l5-5-5-5"/><path d="M15 12H3"/>',
            'help' => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9.2a2.5 2.5 0 1 1 4.4 1.6c-.9 1.1-1.9 1.4-1.9 2.9"/><path d="M12 17h.01"/>',
            'bell' => '<path d="M18 8.5a6 6 0 0 0-12 0c0 6.5-2.75 7.5-2.75 9h17.5c0-1.5-2.75-2.5-2.75-9"/><path d="M10.2 21a2 2 0 0 0 3.6 0"/>',
            'search' => '<circle cx="11" cy="11" r="7.5"/><path d="m20.5 20.5-4.1-4.1"/>',
            'arrow-right' => '<path d="M5 12h14"/><path d="m13 6 6 6-6 6"/>',
            'arrow-left' => '<path d="M19 12H5"/><path d="m11 6-6 6 6 6"/>',
            'chevron-left' => '<path d="m15 18-6-6 6-6"/>',
            'chevron-right' => '<path d="m9 18 6-6-6-6"/>',
            'check' => '<path d="M20 6 9 17l-5-5"/>',
            'check-circle' => '<circle cx="12" cy="12" r="9"/><path d="m8.75 12.25 2.25 2.25 4.5-4.75"/>',
            'x' => '<path d="M18 6 6 18M6 6l12 12"/>',
            'x-circle' => '<circle cx="12" cy="12" r="9"/><path d="m15 9-6 6M9 9l6 6"/>',
            'ban' => '<circle cx="12" cy="12" r="9"/><path d="m5.6 5.6 12.8 12.8"/>',
            'alert-circle' => '<circle cx="12" cy="12" r="9"/><path d="M12 8v4.5M12 16h.01"/>',
            'info' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>',
            'shield-check' => '<path d="M12 2.75 4.5 6v5.75c0 4.7 3.2 8.9 7.5 10 4.3-1.1 7.5-5.3 7.5-10V6L12 2.75Z"/><path d="m9 12.25 2 2 4-4.25"/>',
            'building' => '<path d="M4 21V5a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v16"/><path d="M16 10h4a1 1 0 0 1 1 1v10"/><path d="M2 21h20M8 7h2M12 7h2M8 11h2M12 11h2M8 15h2M12 15h2"/>',
            'home' => '<path d="M3 10.5 12 3l9 7.5"/><path d="M5.5 9.5V20h13V9.5"/>',
            'upload' => '<path d="M12 15V4"/><path d="m7.5 8.5 4.5-4.5 4.5 4.5"/><path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/>',
            'download' => '<path d="M12 4v11"/><path d="m7.5 10.5 4.5 4.5 4.5-4.5"/><path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/>',
            'file-text' => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8l-5-5Z"/><path d="M14 3v5h5M9 13h6M9 17h4"/>',
            'external-link' => '<path d="M14 4h6v6"/><path d="M10 14 20 4"/><path d="M18 13v6a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/>',
            'eye' => '<path d="M2 12s3.5-6.5 10-6.5S22 12 22 12s-3.5 6.5-10 6.5S2 12 2 12Z"/><circle cx="12" cy="12" r="2.75"/>',
            'eye-off' => '<path d="M3 3l18 18"/><path d="M10.6 5.6A9.8 9.8 0 0 1 12 5.5c6.5 0 10 6.5 10 6.5a17 17 0 0 1-3.1 4.1"/><path d="M6.5 6.8A16.5 16.5 0 0 0 2 12s3.5 6.5 10 6.5c1.5 0 2.9-.3 4.1-.9"/>',
            'copy' => '<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>',
            'rotate-ccw' => '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/>',
            'sun' => '<circle cx="12" cy="12" r="4"/><path d="M12 2.5v2M12 19.5v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2.5 12h2M19.5 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
            'sunset' => '<path d="M12 3v3M5.6 8.6l2.1 2.1M18.4 8.6l-2.1 2.1M3 16h18M7 16a5 5 0 0 1 10 0M5 20h14"/>',
            'plus' => '<path d="M12 5v14M5 12h14"/>',
            'filter' => '<path d="M3 5h18l-7 8v5l-4 2v-7L3 5Z"/>',
            'lock' => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
            'unlock' => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 7.4-2.1"/>',
            'edit' => '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L8 18l-4 1 1-4 11.5-11.5Z"/>',
            'trash' => '<path d="M3 6h18m-2 0-1 14H6L5 6m4 0V3h6v3M10 10v6m4-6v6"/>',
            'menu' => '<path d="M4 7h16M4 12h16M4 17h16"/>',
            'zap' => '<path d="M13 2 4.5 13.5H12L11 22l8.5-11.5H12L13 2Z"/>',
            'smartphone' => '<rect x="6" y="2.5" width="12" height="19" rx="2.5"/><path d="M11 18h2"/>',
            'phone' => '<path d="M21 16.2v2.6a2 2 0 0 1-2.2 2 19.6 19.6 0 0 1-8.5-3 19.2 19.2 0 0 1-5.9-5.9 19.6 19.6 0 0 1-3-8.6A2 2 0 0 1 3.4 1h2.6a2 2 0 0 1 2 1.7c.14 1 .39 1.98.73 2.92a2 2 0 0 1-.45 2.1l-1.1 1.1a15.8 15.8 0 0 0 5.9 5.9l1.1-1.1a2 2 0 0 1 2.1-.45c.94.34 1.92.59 2.92.73A2 2 0 0 1 21 16.2Z"/>',
            'briefcase' => '<rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2"/>',
            'credit-card' => '<rect x="2.5" y="5" width="19" height="14" rx="2"/><path d="M2.5 10h19M6.5 15h3.5"/>',
            'sliders' => '<path d="M4 21v-7M4 10V3M12 21v-9M12 8V3M20 21v-5M20 12V3M2 14h4M10 8h4M18 16h4"/>',
            'mail' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3.5 7 8.5 6 8.5-6"/>',
            'star' => '<polygon points="12 2.75 14.95 8.72 21.54 9.68 16.77 14.33 17.9 20.9 12 17.8 6.1 20.9 7.23 14.33 2.46 9.68 9.05 8.72 12 2.75"/>',
            'star-filled' => '<polygon points="12 2.75 14.95 8.72 21.54 9.68 16.77 14.33 17.9 20.9 12 17.8 6.1 20.9 7.23 14.33 2.46 9.68 9.05 8.72 12 2.75" fill="currentColor"/>',
            'message-square' => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
            'flag' => '<path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z"/><line x1="4" y1="22" x2="4" y2="15"/>',
        ];

        $body = $paths[$name] ?? '';
        $cls = htmlspecialchars($class, ENT_QUOTES, 'UTF-8');
        $aria = $ariaLabel !== ''
            ? 'role="img" aria-label="' . htmlspecialchars($ariaLabel, ENT_QUOTES, 'UTF-8') . '"'
            : 'aria-hidden="true"';

        return '<svg class="' . $cls . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" ' . $aria . '>' . $body . '</svg>';
    }
}
