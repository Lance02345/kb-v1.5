<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Sending the same form again (repeated clicks, a slow network, the back button) saves one item.
 * The copies get the first one's result, so the person still lands on the right page.
 */
class PreventDuplicateSubmissions
{
    private const ROUTES = [
        'user.store_vehiclesale',
        'user.sparepartsstore',
        'user.store_carevent',
        'user.garages',
        'user.post_invoice',
        'user.saved_searches.store',
        'admin.*.store',
    ];

    private const REMEMBER_SECONDS = 600;
    private const WORKING_SECONDS = 180;

    /** How long a copy waits for the first one to finish. */
    public static int $waitSeconds = 25;

    public function handle(Request $request, Closure $next)
    {
        $versionKey = 'submissions-version:' . $request->user()->id;

        if ($request->isMethod('DELETE')) {
            $response = $next($request);
            // Someone who deletes an item may post the same one again.
            Cache::put($versionKey, uniqid('', true), self::REMEMBER_SECONDS);

            return $response;
        }

        if (!$request->isMethod('POST') || !$request->routeIs(...self::ROUTES)) {
            return $next($request);
        }

        $key = 'submission:' . hash('sha256', serialize([
            $request->user()->id,
            $request->route()->getName(),
            Cache::get($versionKey),
            Arr::except($request->input(), '_token'),
            $this->fileHashes($request->allFiles()),
        ]));

        $deadline = microtime(true) + self::$waitSeconds;

        while (!Cache::add($key, 'working', self::WORKING_SECONDS)) {
            $result = Cache::get($key);

            if (is_array($result)) {
                Log::info('Duplicate submission ignored.', ['route' => $request->route()->getName(), 'user_id' => $request->user()->id]);

                return isset($result['url'])
                    ? redirect()->to($result['url'])->with('success', $result['success'] ?? 'Already saved.')
                    : response()->json($result['json']);
            }

            if (microtime(true) >= $deadline) {
                $message = 'Your first submission is still being saved. Check your list in a minute before posting again.';

                return $request->expectsJson()
                    ? response()->json(['message' => $message], 409)
                    : back()->withInput()->with('info', $message);
            }

            usleep(250_000);
        }

        $result = null;

        try {
            $response = $next($request);
            $result = $this->successfulResult($request, $response);

            return $response;
        } finally {
            // A failed attempt is forgotten, so the person can correct it and try again.
            $result ? Cache::put($key, $result, self::REMEMBER_SECONDS) : Cache::forget($key);
        }
    }

    private function successfulResult(Request $request, mixed $response): ?array
    {
        if ($response instanceof JsonResponse && $response->isSuccessful()) {
            return ['json' => $response->getData(true)];
        }

        $flashed = (array) $request->session()->get('_flash.new', []);

        if ($response instanceof RedirectResponse && !array_intersect(['errors', 'error'], $flashed)) {
            return ['url' => $response->getTargetUrl(), 'success' => $request->session()->get('success')];
        }

        return null;
    }

    private function fileHashes(array $files): array
    {
        return array_map(fn ($file) => match (true) {
            is_array($file) => $this->fileHashes($file),
            $file instanceof UploadedFile && $file->isValid() => hash_file('sha256', $file->getPathname()),
            default => 'invalid',
        }, $files);
    }
}
