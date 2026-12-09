<?php

namespace App\Http\Controllers;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

abstract class Controller
{
    /** Ditangani handler framework (error field, 401/403/404/419); tidak boleh tertelan catch controller. */
    private const FRAMEWORK_EXCEPTIONS = [
        ValidationException::class,
        AuthorizationException::class,
        AuthenticationException::class,
        HttpExceptionInterface::class,
        ModelNotFoundException::class,
        TokenMismatchException::class,
    ];

    /**
     * Catat exception yang ditangkap action ke log; exception milik framework dilempar ulang tanpa dicatat.
     * Konteks hanya metadata route (tanpa isi request) supaya password/token tidak masuk log.
     *
     * @throws Throwable exception framework (lihat FRAMEWORK_EXCEPTIONS)
     */
    protected function reportError(Throwable $e, string $level = 'error'): void
    {
        foreach (self::FRAMEWORK_EXCEPTIONS as $class) {
            if ($e instanceof $class) {
                throw $e;
            }
        }

        $route = request()->route();
        $action = Str::afterLast((string) $route?->getActionName(), '\\');
        $action = str_contains($action, '@') ? $action : "{$action}@__invoke"; // route invokable tanpa nama method

        Log::log($level, "{$action}: {$e->getMessage()}", [
            'action' => $action,
            'user_id' => auth()->id(),
            'route' => $route?->getName(),
            'params' => array_map(fn ($p) => $p instanceof Model ? $p->getKey() : $p, $route?->parameters() ?? []),
            'message' => $e->getMessage(),
            'exception' => $e,
        ]);
    }

    /**
     * Filter query string index: tiap key ada di hasil; nilai non-string atau kosong jadi null.
     *
     * @return array<string, string|null>
     */
    protected function queryFilters(Request $request, array $keys): array
    {
        return collect($keys)->mapWithKeys(function (string $key) use ($request) {
            $value = $request->query($key);

            return [$key => is_string($value) && trim($value) !== '' ? trim($value) : null];
        })->all();
    }
}
