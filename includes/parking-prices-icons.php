<?php
$priceIcon = static function (string $name): string {
    $path = match ($name) {
        'coins' => '<ellipse cx="12" cy="5" rx="8" ry="3"/><path d="M4 5v14c0 4 16 4 16 0V5M4 12c0 4 16 4 16 0"/>',
        'filter' => '<path d="M4 6h7m4 0h5M4 12h3m4 0h9M4 18h10m4 0h2"/><circle cx="13" cy="6" r="2"/><circle cx="9" cy="12" r="2"/><circle cx="16" cy="18" r="2"/>',
        'calendar' => '<rect x="4" y="5" width="16" height="16" rx="2"/><path d="M8 3v4m8-4v4M4 10h16"/>',
        'bolt' => '<path d="m13 2-9 12h7l-1 8 10-12h-7l1-8Z"/>',
        'search' => '<circle cx="10.5" cy="10.5" r="5.5"/><path d="m15 15 4.5 4.5"/>',
        'pass' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18m-14 5h4"/>',
        'gift' => '<path d="M4 11h16v9H4zM3 7h18v4H3zm9 0v13m0-13C4 8 6 1 10 4l2 3Zm0 0c8 1 6-6 2-3l-2 3Z"/>',
        'megaphone' => '<path d="m4 10 15-5v13L4 14zm2 5 2 5h3l-2-4M3 10v4m18-2h1"/>',
        'wallet' => '<path d="M20 8V6a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h13a2 2 0 0 0 2-2v-2M3 7h15m-2 2h5v6h-5a3 3 0 0 1 0-6Z"/>',
        'chart' => '<path d="M4 20h16M7 16v-4m5 4V8m5 8V4"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'shield' => '<path d="m12 3 7 3v6a9 9 0 0 1-7 9 9 9 0 0 1-7-9V6zm-3 9 2 2 4-4"/>',
        'summary' => '<path d="M8 5h12m-12 7h12m-12 7h12M4 5h.01M4 12h.01M4 19h.01"/>',
    };
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'.$path.'</svg>';
};
