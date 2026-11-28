<?php

/**
 * Inline SVG icons. One family, one stroke weight, currentColor so the icon
 * inherits the surrounding text colour.
 */
if (! function_exists('icon')) {
    function icon(string $name, string $class = ''): string
    {
        $paths = [
            'dashboard' => '<rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/>',
            'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4M16 3v4M3 10h18"/>',
            'book' => '<path d="M4 5.5A2.5 2.5 0 0 1 6.5 3H20v18H6.5A2.5 2.5 0 0 1 4 18.5Z"/><path d="M4 17.5A2.5 2.5 0 0 1 6.5 15H20"/>',
            'scissors' => '<circle cx="6" cy="6" r="2.5"/><circle cx="6" cy="18" r="2.5"/><path d="M8.1 8.1 20 20M20 4 8.1 15.9"/>',
            'users' => '<path d="M16 20v-1.5a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4V20"/><circle cx="9" cy="7" r="3.5"/><path d="M22 20v-1.5a4 4 0 0 0-3-3.87M16 3.6a3.5 3.5 0 0 1 0 6.8"/>',
            'team' => '<circle cx="12" cy="8" r="3.5"/><path d="M5.5 20a6.5 6.5 0 0 1 13 0"/><path d="M18.5 6.5a2.5 2.5 0 0 1 0 4.8M5.5 6.5a2.5 2.5 0 0 0 0 4.8"/>',
            'search' => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
            'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5M21 12H9"/>',
            'arrow-right' => '<path d="M4 12h15M13 6l6 6-6 6"/>',
            'arrow-left' => '<path d="M20 12H5M11 6l-6 6 6 6"/>',
            'check' => '<path d="m4.5 12.5 5 5 10-11"/>',
            'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3.5 2"/>',
            'wallet' => '<path d="M20 8V6a2 2 0 0 0-2-2H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6"/><path d="M16 13.5h.01"/>',
            'sparkle' => '<path d="M12 3.5 13.6 9l5.4 1.6-5.4 1.6L12 17.6l-1.6-5.4L5 10.6 10.4 9Z"/><path d="M18.5 15.5 19.2 18l2.3.7-2.3.8-.7 2.4-.7-2.4-2.3-.8 2.3-.7Z"/>',
            'close' => '<path d="M6 6l12 12M18 6 6 18"/>',
            'menu' => '<path d="M4 7h16M4 12h16M4 17h16"/>',
            'chevron-right' => '<path d="m9 5 7 7-7 7"/>',
            'chevron-left' => '<path d="m15 5-7 7 7 7"/>',
            'info' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>',
            'alert' => '<path d="M12 3 2.5 20h19Z"/><path d="M12 9v5M12 17h.01"/>',
            'receipt' => '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2Z"/><path d="M9 8h6M9 12h6"/>',
            'card' => '<rect x="2.5" y="5" width="19" height="14" rx="2"/><path d="M2.5 10h19"/>',
            'lock' => '<rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/>',
            'pin' => '<path d="M12 21s7-6.2 7-11a7 7 0 1 0-14 0c0 4.8 7 11 7 11Z"/><circle cx="12" cy="10" r="2.5"/>',
            'plus' => '<path d="M12 5v14M5 12h14"/>',
        ];

        $path = $paths[$name] ?? $paths['info'];

        return '<svg class="icon ' . esc($class, 'attr') . '" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $path . '</svg>';
    }
}
