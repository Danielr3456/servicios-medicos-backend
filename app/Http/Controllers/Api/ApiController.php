<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;

/**
 * Base de los controladores de la API.
 * Todas las respuestas siguen el formato:
 *   { "success": bool, "message": string, "data": mixed, "meta"?: {...} }
 */
abstract class ApiController extends Controller
{
    protected function ok(mixed $data = null, string $message = 'OK', int $status = 200): JsonResponse
    {
        $body = ['success' => true, 'message' => $message];

        if ($data instanceof LengthAwarePaginator) {
            $body['data'] = $data->items();
            $body['meta'] = [
                'current_page' => $data->currentPage(),
                'per_page' => $data->perPage(),
                'total' => $data->total(),
                'last_page' => $data->lastPage(),
            ];
        } else {
            $body['data'] = $data;
        }

        return response()->json($body, $status);
    }

    protected function created(mixed $data = null, string $message = 'Creado correctamente'): JsonResponse
    {
        return $this->ok($data, $message, 201);
    }

    protected function fail(string $message, int $status = 400, mixed $errors = null): JsonResponse
    {
        $body = ['success' => false, 'message' => $message];

        if ($errors !== null) {
            $body['errors'] = $errors;
        }

        return response()->json($body, $status);
    }
}
