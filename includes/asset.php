<?php

declare(strict_types=1);

/**
 * Cache-busting URLs for our own CSS and JS.
 *
 * Hostinger and browsers cache /assets/* by URL, so after a deploy visitors
 * can get the new HTML with the old stylesheet. Adding the file's modified
 * time as ?v= gives every changed file a new URL.
 *
 *   asset_url('assets/css/terminal.css')   -> assets/css/terminal.css?v=1798093000
 *   asset_url('/assets/js/theme.js')       -> /assets/js/theme.js?v=1798093000
 */
function asset_url(string $path): string
{
    $file = dirname(__DIR__) . '/' . ltrim($path, '/');
    $mtime = @filemtime($file);
    return $mtime === false ? $path : $path . '?v=' . $mtime;
}
