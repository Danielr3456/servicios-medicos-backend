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

        try {
            $claims = (array) JWT::decode($idToken, $this->keys());
        } catch (Throwable $e) {
            throw new RuntimeException('Token de Firebase invalido: '.$e->getMessage());
        }

        if (($claims['aud'] ?? null) !== $projectId
            || ($claims['iss'] ?? null) !== "https://securetoken.google.com/{$projectId}"
            || empty($claims['sub'])) {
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
