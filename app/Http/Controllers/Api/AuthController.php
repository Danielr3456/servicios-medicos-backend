<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * El registro y el inicio de sesion los hace la app directamente con Firebase Auth.
 * Laravel solo verifica el ID token (middleware auth.api) y crea el perfil local en el primer acceso.
 */
class AuthController extends ApiController
{
    /** Perfil del usuario autenticado (la primera llamada con un token nuevo crea su registro local). */
    public function me(Request $request): JsonResponse
    {
        return $this->ok($request->user()->load('medico.especialidad'));
    }

    /** Edita los datos personales del usuario autenticado. */
    public function actualizarPerfil(Request $request): JsonResponse
    {
        $data = $request->validate([
            'nombre_completo' => 'sometimes|string|max:150',
            'telefono' => 'sometimes|nullable|string|max:20',
            'fecha_nacimiento' => 'sometimes|nullable|date|before:today',
        ]);

        $request->user()->update($data);

        return $this->ok($request->user()->fresh(), 'Perfil actualizado');
    }
}
