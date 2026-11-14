<?php

namespace App\Http\Middleware;

use App\Models\Usuario;
use App\Services\FirebaseTokenVerifier;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use RuntimeException;


class AuthenticateApi
{
    public function __construct(private FirebaseTokenVerifier $firebase) {}

    public function handle(Request $request, Closure $next)
    {
        $token = $request->bearerToken();

        if ($token) {
            $usuario = $this->usuarioDesdeFirebase($token);
        } elseif (! config('firebase.require_auth')) {
            $usuario = $this->usuarioDeDesarrollo($request);
        } else {
            throw new AuthenticationException;
        }

        Auth::setUser($usuario);

        return $next($request);
    }

    private function usuarioDeDesarrollo(Request $request): Usuario
    {
        $id = $request->header('X-Usuario-Id');

        $usuario = $id
            ? Usuario::find($id)
            : Usuario::where('rol', 'paciente')->orderBy('id_usuario')->first();

        return $usuario ?? throw new AuthenticationException;
    }

    private function usuarioDesdeFirebase(string $token): Usuario
    {
        try {
            $claims = $this->firebase->verify($token);
        } catch (RuntimeException $e) {
            logger()->warning('Firebase rechazó el token.', ['motivo' => $e->getMessage()]);
            throw new AuthenticationException;
        }

        $uid = $claims['sub'];
        $correo = $claims['email'] ?? null;

        $usuario = Usuario::where('firebase_uid', $uid)->first();

        if (! $usuario && $correo && ($claims['email_verified'] ?? false)) {
            $usuario = Usuario::where('correo', $correo)->whereNull('firebase_uid')->first();
            $usuario?->update(['firebase_uid' => $uid]);
        }

        if (! $usuario && $correo && Usuario::where('correo', $correo)->exists()) {
            throw new AuthenticationException('No se pudo vincular la cuenta. Verifica el correo o consulta al administrador.');
        }

        return $usuario ?? Usuario::create([
            'firebase_uid' => $uid,
            'nombre_completo' => $claims['name'] ?? ($correo ?? 'Usuario'),
            'correo' => $correo ?? "{$uid}@firebase.local",
            'rol' => 'paciente',
            'registro_completo' => false,
        ]);
    }
}
