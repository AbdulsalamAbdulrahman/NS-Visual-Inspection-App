<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

/*
 * KENS's document root sits under kadunaelectric.com's public_html, whose
 * .htaccess 404s any URL whose second segment is one of these (RedirectMatch,
 * which the subdomain can't override). No KENS route may use them there.
 */
test('no route has a second path segment the main site blocks', function () {
    $blocked = '/^(storage|bootstrap|database|config|app|routes|resources|tests|vendor|composer\.(json|lock)|artisan|phpunit\.xml)$/i';

    $clashes = collect(Route::getRoutes()->getRoutes())
        ->map(fn ($route) => $route->uri())
        ->filter(fn (string $uri) => preg_match($blocked, explode('/', trim($uri, '/'))[1] ?? '') === 1)
        ->values()
        ->all();

    expect($clashes)->toBe([]);
});
