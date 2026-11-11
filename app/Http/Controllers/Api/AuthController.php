<?php

namespace App\Http\Controllers\Api;

use App\Models\Especialidad;
use App\Models\Medico;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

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

    /** Especialidades para el formulario de registro de médicos (ruta pública, solo lectura). */
    public function especialidadesRegistro(): JsonResponse
    {
        return $this->ok(Especialidad::orderBy('nombre_especialidad')->get());
    }

    /**
     * Paso final del registro: la persona elige su rol (paciente o médico) una sola vez,
     * justo después de crear su cuenta en Firebase. El administrador no se elige aquí.
     */
    public function completarRegistro(Request $request): JsonResponse
    {
        $usuario = $request->user();

        if ($usuario->registro_completo) {
            return $this->fail('Tu registro ya estaba completo.', 409);
        }

        $data = $request->validate([
            'rol' => ['required', Rule::in(['paciente', 'medico'])],
            'nombre_completo' => 'sometimes|string|max:150',
            'id_especialidad' => ['required_if:rol,medico', 'nullable', 'integer', 'exists:especialidades,id_especialidad'],
            'idioma' => 'nullable|string|max:100',
        ]);

        DB::transaction(function () use ($usuario, $data) {
            $usuario->update([
                'rol' => $data['rol'],
                'nombre_completo' => $data['nombre_completo'] ?? $usuario->nombre_completo,
                'registro_completo' => true,
            ]);

            if ($data['rol'] === 'medico') {
                Medico::create([
                    'id_usuario' => $usuario->id_usuario,
                    'nombre_completo' => $usuario->nombre_completo,
                    'id_especialidad' => $data['id_especialidad'],
                    'idioma' => $data['idioma'] ?? 'Español',
                ]);
            }
        });

        return $this->ok($usuario->fresh()->load('medico.especialidad'), 'Registro completado');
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