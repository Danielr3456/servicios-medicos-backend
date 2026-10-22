<?php

namespace App\Services;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/** Verifica ID tokens de Firebase Auth (JWT RS256 firmados por Google) sin necesitar credenciales secretas. */
class FirebaseTokenVerifier
{
    /** @return array<string, mixed> claims del token (sub = uid, email, name, ...) */
    public function verify(string $idToken): array
    {
        $projectId = config('firebase.project_id');

        if (! $projectId) {
            throw new RuntimeException('Firebase no esta configurado (FIREBASE_PROJECT_ID).');
        }

        $previousLeeway = JWT::$leeway;
        JWT::$leeway = 30;

        try {
            $claims = (array) JWT::decode($idToken, $this->keys());
        } catch (Throwable $e) {
            throw new RuntimeException('Token de Firebase invalido: '.$e->getMessage());
        } finally {
            JWT::$leeway = $previousLeeway;
        }

        $now = time();

        // La firma no basta: comprobar también las fechas y la identidad del proyecto.
        if (($claims['aud'] ?? null) !== $projectId
            || ($claims['iss'] ?? null) !== "https://securetoken.google.com/{$projectId}"
            || ! is_string($claims['sub'] ?? null)
            || $claims['sub'] === ''
            || strlen($claims['sub']) > 128
            || ! is_int($claims['exp'] ?? null)
            || $claims['exp'] <= $now
            || ! is_int($claims['iat'] ?? null)
            || $claims['iat'] > $now + 30
            || ! is_int($claims['auth_time'] ?? null)
            || $claims['auth_time'] > $now + 30) {
            throw new RuntimeException('El token no pertenece a este proyecto de Firebase.');
        }

        return $claims;
    }

    /** @return array<string, Key> */
    private function keys(): array
    {
        $certs = Cache::remember('firebase.certs', 3600, function () {
            $response = Http::timeout(10)->get(config('firebase.certs_url'));

            if (! $response->ok()) {
                throw new RuntimeException('No se pudieron obtener las llaves publicas de Firebase.');
            }

            return $response->json();
        });

        return collect($certs)->map(fn ($pem) => new Key($pem, 'RS256'))->all();
    }
}
