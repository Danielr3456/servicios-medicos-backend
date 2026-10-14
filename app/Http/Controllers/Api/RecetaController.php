<?php

namespace App\Http\Controllers\Api;

use App\Models\Receta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RecetaController extends ApiController
{
    /** Recetas del usuario autenticado, con sus medicamentos. */
    public function index(Request $request): JsonResponse
    {
        $recetas = Receta::with(['detalles.medicamento', 'cita.medico'])
            ->where('id_usuario', $request->user()->id_usuario)
            ->orderByDesc('fecha_emision')
            ->paginate($request->integer('per_page', 15));

        return $this->ok($recetas);
    }

    public function show(Request $request, Receta $receta): JsonResponse
    {
        if ($receta->id_usuario !== $request->user()->id_usuario && $request->user()->rol !== 'administrador') {
            return $this->fail('No autorizado', 403);
        }

        return $this->ok($receta->load(['detalles.medicamento', 'cita.medico']));
    }
}
