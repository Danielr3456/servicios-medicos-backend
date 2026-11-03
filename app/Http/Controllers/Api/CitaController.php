<?php

namespace App\Http\Controllers\Api;

use App\Models\Cita;
use App\Models\EstadoCita;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CitaController extends ApiController
{
    private const RELACIONES = ['medico.especialidad', 'estado', 'usuario:id_usuario,nombre_completo,correo,telefono'];

    /**
     * Citas segun el rol: paciente = las suyas, medico = las que atiende, administrador = todas.
     * Filtros opcionales: id_estado, desde, hasta, id_usuario (solo admin).
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $citas = Cita::with(self::RELACIONES)
            ->when($user->rol === 'paciente', fn ($q) => $q->where('id_usuario', $user->id_usuario))
            ->when($user->rol === 'medico', fn ($q) => $q->where('id_medico', $user->medico?->id_medico))
            ->when($user->rol === 'administrador' && $request->id_usuario, fn ($q, $v) => $q->where('id_usuario', $v))
            ->when($request->id_estado, fn ($q, $v) => $q->where('id_estado', $v))
            ->when($request->desde, fn ($q, $v) => $q->where('fecha_hora', '>=', $v))
            ->when($request->hasta, fn ($q, $v) => $q->where('fecha_hora', '<=', $v))
            ->orderByDesc('fecha_hora')
            ->paginate($request->integer('per_page', 15));

        return $this->ok($citas);
    }

    /** Citas de un usuario concreto: GET /usuarios/{id}/citas (el propio usuario o un administrador). */
    public function porUsuario(Request $request, int $idUsuario): JsonResponse
    {
        $user = $request->user();

        if ($user->rol !== 'administrador' && $user->id_usuario !== $idUsuario) {
            return $this->fail('No autorizado', 403);
        }

        $filters = $request->validate([
            'id_estado' => 'nullable|integer|exists:estados_cita,id_estado',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        $citas = Cita::with(self::RELACIONES)
            ->where('id_usuario', $idUsuario)
            ->when($filters['id_estado'] ?? null, fn ($query, $state) => $query->where('id_estado', $state))
            ->orderByDesc('fecha_hora')
            ->orderByDesc('id_cita')
            ->paginate($filters['per_page'] ?? 15);

        return $this->ok($citas);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'id_usuario' => 'nullable|integer|exists:usuarios,id_usuario',
            'id_medico' => 'required|integer|exists:medicos,id_medico',
            'fecha_hora' => 'required|date|after:now',
            'motivo_consulta' => 'nullable|string|max:1000',
        ]);

        // Los pacientes solo agendan para si mismos; el admin puede agendar para otro usuario.
        $data['id_usuario'] = $user->rol === 'administrador'
            ? ($data['id_usuario'] ?? $user->id_usuario)
            : $user->id_usuario;

        $cancelada = EstadoCita::where('nombre_estado', 'Cancelada')->value('id_estado');

        $ocupado = Cita::where('id_medico', $data['id_medico'])
            ->where('fecha_hora', $data['fecha_hora'])
            ->where('id_estado', '!=', $cancelada)
            ->exists();

        if ($ocupado) {
            return $this->fail('El medico ya tiene una cita en ese horario', 409);
        }

        $data['id_estado'] = EstadoCita::where('nombre_estado', 'Pendiente')->value('id_estado');

        $cita = Cita::create($data);

        return $this->created($cita->load(self::RELACIONES), 'Cita agendada');
    }

    public function show(Request $request, Cita $cita): JsonResponse
    {
        if (! $this->puedeVer($request, $cita)) {
            return $this->fail('No autorizado', 403);
        }

        return $this->ok($cita->load([...self::RELACIONES, 'receta.detalles.medicamento']));
    }

    /** Reprogramar la cita o editar el motivo. */
    public function update(Request $request, Cita $cita): JsonResponse
    {
        if (! $this->puedeVer($request, $cita)) {
            return $this->fail('No autorizado', 403);
        }

        $data = $request->validate([
            'fecha_hora' => 'sometimes|date|after:now',
            'motivo_consulta' => 'sometimes|nullable|string|max:1000',
        ]);

        $cita->update($data);

        return $this->ok($cita->load(self::RELACIONES), 'Cita actualizada');
    }

    /** PATCH /citas/{cita}/estado. El paciente solo puede cancelar. */
    public function cambiarEstado(Request $request, Cita $cita): JsonResponse
    {
        if (! $this->puedeVer($request, $cita)) {
            return $this->fail('No autorizado', 403);
        }

        $data = $request->validate(['id_estado' => 'required|integer|exists:estados_cita,id_estado']);

        if ($request->user()->rol === 'paciente') {
            $cancelada = EstadoCita::where('nombre_estado', 'Cancelada')->value('id_estado');

            if ((int) $data['id_estado'] !== $cancelada) {
                return $this->fail('Los pacientes solo pueden cancelar sus citas', 403);
            }
        }

        $cita->update(['id_estado' => $data['id_estado']]);

        return $this->ok($cita->load(self::RELACIONES), 'Estado actualizado');
    }

    public function destroy(Request $request, Cita $cita): JsonResponse
    {
        if (! $this->puedeVer($request, $cita)) {
            return $this->fail('No autorizado', 403);
        }

        $cita->delete();

        return $this->ok(null, 'Cita eliminada');
    }

    private function puedeVer(Request $request, Cita $cita): bool
    {
        $user = $request->user();

        return match ($user->rol) {
            'administrador' => true,
            'medico' => $user->medico?->id_medico === $cita->id_medico,
            default => $user->id_usuario === $cita->id_usuario,
        };
    }
}
