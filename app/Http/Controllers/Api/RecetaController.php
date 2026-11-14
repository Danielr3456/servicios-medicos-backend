<?php

namespace App\Http\Controllers\Api;

use App\Models\Cita;
use App\Models\EstadoCita;
use App\Models\Receta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Services\NotificacionService;

class RecetaController extends ApiController
{
    public function __construct(private NotificacionService $notificaciones) {}

    private const RELACIONES = ['detalles.medicamento', 'cita.medico', 'usuario:id_usuario,nombre_completo'];

    /**
     * READ (lista): paciente = las suyas, medico = las de sus citas, administrador = todas.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $recetas = Receta::with(self::RELACIONES)
            ->when($user->rol === 'paciente', fn ($q) => $q->where('id_usuario', $user->id_usuario))
            ->when($user->rol === 'medico', fn ($q) => $q->whereHas(
                'cita',
                fn ($c) => $c->where('id_medico', $user->medico?->id_medico)
            ))
            ->orderByDesc('fecha_emision')
            ->orderByDesc('id_receta')
            ->paginate($request->integer('per_page', 15));

        return $this->ok($recetas);
    }

    /** READ (una receta). */
    public function show(Request $request, Receta $receta): JsonResponse
    {
        if (! $this->puedeVer($request, $receta)) {
            return $this->fail('No autorizado', 403);
        }

        return $this->ok($receta->load(self::RELACIONES));
    }

    /**
     * CREATE: emite la receta de una cita. Solo el medico de esa cita (o un administrador).
     * El paciente y la fecha salen de la cita.
     *
     * Body: {
     *   "id_cita": 1,
     *   "indicaciones_generales": "Reposo 3 dias",
     *   "medicamentos": [ { "id_medicamento": 1, "dosis": "1 tableta", "frecuencia": "Cada 8 horas", "duracion": "5 dias" } ]
     * }
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! in_array($user->rol, ['medico', 'administrador'], true)) {
            return $this->fail('Solo el personal médico puede emitir recetas', 403);
        }

        $data = $request->validate(['id_cita' => 'required|integer|exists:citas,id_cita'] + $this->reglas());

        $cita = Cita::findOrFail($data['id_cita']);

        if ($user->rol === 'medico' && (! $user->medico || (int) $user->medico->id_medico !== (int) $cita->id_medico)) {
            return $this->fail('Solo puedes emitir recetas de tus propias citas', 403);
        }

        $cancelada = EstadoCita::where('nombre_estado', 'Cancelada')->value('id_estado');

        if ((int) $cita->id_estado === (int) $cancelada) {
            return $this->fail('No se puede emitir una receta para una cita cancelada', 422);
        }

        if (Receta::where('id_cita', $cita->id_cita)->exists()) {
            return $this->fail('Esta cita ya tiene una receta', 409);
        }

        $receta = DB::transaction(function () use ($data, $cita) {
            $receta = Receta::create([
                'id_cita' => $cita->id_cita,
                'id_usuario' => $cita->id_usuario,
                'indicaciones_generales' => $data['indicaciones_generales'] ?? null,
                'fecha_emision' => now()->toDateString(),
            ]);

            $receta->detalles()->createMany($data['medicamentos']);

            return $receta;
        });

        $receta->load(self::RELACIONES);

        $this->notificaciones->avisarReceta($receta, $user);

        return $this->created($receta, 'Receta emitida');
    }

    public function update(Request $request, Receta $receta): JsonResponse
    {
        if (! $this->puedeGestionar($request, $receta)) {
            return $this->fail('Solo el médico de la cita puede modificar la receta', 403);
        }

        $data = $request->validate($this->reglas());

        DB::transaction(function () use ($receta, $data) {
            $receta->update(['indicaciones_generales' => $data['indicaciones_generales'] ?? null]);
            $receta->detalles()->delete();
            $receta->detalles()->createMany($data['medicamentos']);
        });

        return $this->ok($receta->fresh(self::RELACIONES), 'Receta actualizada');
    }

    public function destroy(Request $request, Receta $receta): JsonResponse
    {
        if (! $this->puedeGestionar($request, $receta)) {
            return $this->fail('Solo el médico de la cita puede eliminar la receta', 403);
        }

        DB::transaction(function () use ($receta) {
            $receta->detalles()->delete();
            $receta->delete();
        });

        return $this->ok(null, 'Receta eliminada');
    }

    private function reglas(): array
    {
        return [
            'indicaciones_generales' => 'nullable|string|max:2000',
            'medicamentos' => 'required|array|min:1|max:20',
            'medicamentos.*.id_medicamento' => 'required|integer|distinct|exists:medicamentos,id_medicamento',
            'medicamentos.*.dosis' => 'required|string|max:100',
            'medicamentos.*.frecuencia' => 'required|string|max:100',
            'medicamentos.*.duracion' => 'required|string|max:100',
        ];
    }

    private function puedeVer(Request $request, Receta $receta): bool
    {
        $user = $request->user();

        return match ($user->rol) {
            'administrador' => true,
            'medico' => $this->esMedicoDeLaReceta($request, $receta),
            default => (int) $user->id_usuario === (int) $receta->id_usuario,
        };
    }

    private function puedeGestionar(Request $request, Receta $receta): bool
    {
        return match ($request->user()->rol) {
            'administrador' => true,
            'medico' => $this->esMedicoDeLaReceta($request, $receta),
            default => false,
        };
    }

    private function esMedicoDeLaReceta(Request $request, Receta $receta): bool
    {
        $medico = $request->user()->medico;

        return $medico !== null && (int) $medico->id_medico === (int) $receta->cita?->id_medico;
    }
}
