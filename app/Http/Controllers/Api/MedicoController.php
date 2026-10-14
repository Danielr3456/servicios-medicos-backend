<?php

namespace App\Http\Controllers\Api;

use App\Models\Medico;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MedicoController extends ApiController
{
    /**
     * Busqueda de medicos.
     * Filtros opcionales: id_especialidad, nombre, idioma, id_centro. Paginado con ?per_page=
     */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'id_especialidad' => 'nullable|integer',
            'id_centro' => 'nullable|integer',
            'nombre' => 'nullable|string|max:100',
            'idioma' => 'nullable|string|max:100',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        $medicos = Medico::with(['especialidad', 'centros'])
            ->when($request->id_especialidad, fn ($q, $v) => $q->where('id_especialidad', $v))
            ->when($request->nombre, fn ($q, $v) => $q->where('nombre_completo', 'like', "%{$v}%"))
            ->when($request->idioma, fn ($q, $v) => $q->where('idioma', 'like', "%{$v}%"))
            ->when($request->id_centro, fn ($q, $v) => $q->whereHas('centros', fn ($c) => $c->where('centros_medicos.id_centro', $v)))
            ->orderBy('nombre_completo')
            ->paginate($request->integer('per_page', 15));

        return $this->ok($medicos);
    }

    public function show(Medico $medico): JsonResponse
    {
        return $this->ok($medico->load(['especialidad', 'centros']));
    }
}
