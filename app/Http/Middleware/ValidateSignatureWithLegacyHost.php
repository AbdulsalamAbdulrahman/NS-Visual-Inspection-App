<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * Laravel's `signed` check, plus links signed under the app's former address
 * (kens.legacy_url). Emailed owner links carry the old host in their
 * signature; after the move the old domain redirects here with the same path
 * and query, so the signature is checked against the old host as well.
 */
class ValidateSignatureWithLegacyHost
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->hasValidSignature() || $this->hasValidLegacySignature($request)) {
            return $next($request);
        }

        throw new InvalidSignatureException;
    }

    private function hasValidLegacySignature(Request $request): bool
    {
        $legacy = config('kens.legacy_url');

        if (! is_string($legacy) || $legacy === '') {
            return false;
        }

        $asSigned = Request::create(rtrim($legacy, '/').'/'.ltrim($request->path(), '/'), 'GET', $request->query());

        return URL::hasValidSignature($asSigned);
    }
}
