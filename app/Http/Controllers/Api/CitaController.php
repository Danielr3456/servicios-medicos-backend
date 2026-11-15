<?php

namespace App\Http\Controllers\Api;

use App\Models\Cita;
use App\Models\EstadoCita;
use App\Models\Medico;
use App\Services\NotificacionService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CitaController extends ApiController
{
    public function __construct(private NotificacionService $notificaciones) {}

    private const RELACIONES = ['medico.especialidad', 'estado', 'usuario:id_usuario,nombre_completo,correo,telefono', 'receta.detalles.medicamento','historial'];

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $citas = Cita::with(self::RELACIONES)
            ->when($user->rol === 'paciente', fn($q) => $q->where('id_usuario', $user->id_usuario))
            ->when($user->rol === 'medico', fn($q) => $q->where('id_medico', $user->medico?->id_medico))
            ->when(in_array($user->rol, ['administrador', 'medico'], true) && $request->id_usuario, fn($q) => $q->where('id_usuario', $request->id_usuario))
            ->when($request->id_estado, fn($q, $v) => $q->where('id_estado', $v))
            ->when($request->desde, fn($q, $v) => $q->where('fecha_hora', '>=', $v))
            ->when($request->hasta, fn($q, $v) => $q->where('fecha_hora', '<=', $v))
            ->orderByDesc('fecha_hora')
            ->paginate($request->integer('per_page', 15));

        return $this->ok($citas);
    }

    /** Citas de un usuario concreto: GET /usuarios/{id}/citas (el propio usuario o un administrador). */
    public function porUsuario(Request $request, int $idUsuario): JsonResponse
    {
        $user = $request->user();

        if ($user->rol !== 'administrador' && (int) $user->id_usuario !== $idUsuario) {
            return $this->fail('No autorizado', 403);
        }

        $filters = $request->validate([
            'id_estado' => 'nullable|integer|exists:estados_cita,id_estado',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        $citas = Cita::with(self::RELACIONES)
            ->where('id_usuario', $idUsuario)
            ->when($filters['id_estado'] ?? null, fn($query, $state) => $query->where('id_estado', $state))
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
        ], [
            'id_medico.required' => 'Debe seleccionar un médico.',
            'fecha_hora.after' => 'La cita debe programarse para una fecha y hora futuras.',
            'motivo_consulta.required' => 'El motivo de la consulta es obligatorio.',
        ]);

        $medico = Medico::findOrFail($data['id_medico']);
        $fechaCita = Carbon::parse($data['fecha_hora']);

        $horario = $medico->horario_parsed;
        $diaSemanaNumero = $fechaCita->dayOfWeekIso; // 1 (Lunes) a 7 (Domingo)
        $horaCita = $fechaCita->format('H:i:s');

        if (! in_array($diaSemanaNumero, $horario['dias_permitidos'])) {
            return $this->fail("El médico {$medico->nombre_completo} no atiende en el día seleccionado. Su disponibilidad es: {$medico->disponibilidad}.", 422);
        }

        if ($horaCita < $horario['hora_inicio'] || $horaCita >= $horario['hora_fin']) {
            $inicio = Carbon::parse($horario['hora_inicio'])->format('g:i A');
            $fin = Carbon::parse($horario['hora_fin'])->format('g:i A');

            return $this->fail("El horario de atención para {$medico->nombre_completo} es de {$inicio} a {$fin}.", 422);
        }

        $data['id_usuario'] = $user->rol === 'administrador'
            ? ($data['id_usuario'] ?? $user->id_usuario)
            : $user->id_usuario;

        $cancelada = EstadoCita::where('nombre_estado', 'Cancelada')->value('id_estado');

        $ocupado = Cita::where('id_medico', $data['id_medico'])
            ->where('fecha_hora', $data['fecha_hora'])
            ->where('id_estado', '!=', $cancelada)
            ->exists();

        if ($ocupado) {
            return $this->fail('El médico ya tiene una cita en ese horario', 409);
        }

        $data['id_estado'] = EstadoCita::where('nombre_estado', 'Pendiente')->value('id_estado');

        $cita = Cita::create($data);
        $cita->load(self::RELACIONES);

        try {
            $this->notificaciones->avisarCita($cita, $user, 'creada');
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Error enviando notificación de cita creada: ' . $e->getMessage());
        }

        return $this->created($cita, 'Cita agendada');
    }

    public function show(Request $request, Cita $cita): JsonResponse
    {
        if (! $this->puedeVer($request, $cita)) {
            return $this->fail('No autorizado', 403);
        }

        return $this->ok($cita->load([...self::RELACIONES, 'receta.detalles.medicamento']));
    }

    public function update(Request $request, Cita $cita): JsonResponse
    {
        if (! $this->puedeVer($request, $cita)) {
            return $this->fail('No autorizado', 403);
        }

        $data = $request->validate([
            'fecha_hora' => 'sometimes|date|after:now',
            'motivo_consulta' => 'sometimes|nullable|string|max:1000',
        ]);

        if (isset($data['fecha_hora'])) {
            $data['fecha_hora'] = \Illuminate\Support\Carbon::parse($data['fecha_hora'])->toDateTimeString();
            $cancelada = EstadoCita::where('nombre_estado', 'Cancelada')->value('id_estado');
            if ($cita->id_estado !== $cancelada && $this->horarioOcupado($cita, $data['fecha_hora'])) {
                return $this->fail('El médico ya tiene una cita en ese horario', 409);
            }
        }

        $cita->update($data);
        $cita->load(self::RELACIONES);

        if ($cita->wasChanged('fecha_hora')) {
            $this->notificaciones->avisarCita($cita, $request->user(), 'reprogramada');
        }

        return $this->ok($cita, 'Cita actualizada');
    }

    public function cambiarEstado(Request $request, Cita $cita): JsonResponse
    {
        if (! $this->puedeVer($request, $cita)) {
            return $this->fail('No autorizado', 403);
        }

        $data = $request->validate(['id_estado' => 'required|integer|exists:estados_cita,id_estado']);
        $cancelada = EstadoCita::where('nombre_estado', 'Cancelada')->value('id_estado');

        if ($request->user()->rol === 'paciente') {
            if ((int) $data['id_estado'] !== $cancelada) {
                return $this->fail('Los pacientes solo pueden cancelar sus citas', 403);
            }
        }

        $cancelada = EstadoCita::where('nombre_estado', 'Cancelada')->value('id_estado');
        if ((int) $data['id_estado'] !== (int) $cancelada && $this->horarioOcupado($cita, $cita->fecha_hora)) {
            return $this->fail('El médico ya tiene una cita en ese horario', 409);
        }

        $cita->update(['id_estado' => $data['id_estado']]);
        $cita->load(self::RELACIONES);

        // NOTIFICACIÓN: solo si el estado realmente cambió
        if ($cita->wasChanged('id_estado')) {
            $this->notificaciones->avisarCita($cita, $request->user(), 'estado');
        }

        return $this->ok($cita, 'Estado actualizado');
    }

    public function destroy(Request $request, Cita $cita): JsonResponse
    {
        if (! $this->puedeVer($request, $cita)) {
            return $this->fail('No autorizado', 403);
        }

        $cita->delete();

        return $this->ok(null, 'Cita eliminada');
    }

    private function horarioOcupado(Cita $cita, $fecha): bool
    {
        $cancelada = EstadoCita::where('nombre_estado', 'Cancelada')->value('id_estado');

        return Cita::where('id_medico', $cita->id_medico)
            ->where('id_cita', '!=', $cita->id_cita)
            ->where('fecha_hora', $fecha)
            ->where('id_estado', '!=', $cancelada)
            ->exists();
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
