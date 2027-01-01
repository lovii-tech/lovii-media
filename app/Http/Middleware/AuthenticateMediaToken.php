<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateMediaToken
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();

        if (! is_string($token) || $token === '') {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $env = $this->resolveEnv($token);
        if ($env === null) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $request->attributes->set('media_env', $env);

        return $next($request);
    }

    private function resolveEnv(string $token): ?string
    {
        $map = [
            'stg' => (string) config('media.tokens.stg', ''),
            'prod' => (string) config('media.tokens.prod', ''),
        ];

        foreach ($map as $env => $expected) {
            if ($expected !== '' && hash_equals($expected, $token)) {
                return $env;
            }
        }

        return null;
    }
}
