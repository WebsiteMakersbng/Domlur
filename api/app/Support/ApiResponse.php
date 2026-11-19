<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;

/**
 * The one response shape every endpoint returns:
 * {"ok": bool, "data": ..., "meta": {...}, "error": {"code", "message"}}
 *
 * Kept as static helpers rather than a base controller trait so it's usable
 * from the global exception handler too (see bootstrap/app.php), which is
 * what guarantees a client never has to branch on two different shapes.
 */
class ApiResponse
{
    public static function ok(mixed $data = null, ?array $meta = null, ?string $message = null, int $status = 200): JsonResponse
    {
        $payload = ['ok' => true, 'data' => $data];
        if ($meta !== null) {
            $payload['meta'] = $meta;
        }
        if ($message !== null) {
            $payload['message'] = $message;
        }

        return response()->json($payload, $status);
    }

    public static function error(string $code, string $message, int $status, ?array $extra = null): JsonResponse
    {
        $payload = [
            'ok' => false,
            'error' => ['code' => $code, 'message' => $message],
        ];
        if ($extra !== null) {
            $payload = array_merge($payload, $extra);
        }

        return response()->json($payload, $status);
    }
}
