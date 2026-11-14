<?php

namespace App\Http\Controllers\Api;

use App\Models\Medico;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MedicoController extends ApiController
{
    /**
     * Búsqueda de médicos.
     * Filtros opcionales: id_especialidad, nombre, idioma, id_centro. Paginado con ?per_page=
     */
    public function index(Request $request): JsonResponse
    {
        // 1. Validación estricta de los parámetros de entrada
        $request->validate([
            'id_especialidad' => 'nullable|integer',
            'id_centro'       => 'nullable|integer',
            'nombre'          => 'nullable|string|max:100',
            'idioma'          => 'nullable|string|max:100',
            'per_page'        => 'nullable|integer|min:1|max:100',
        ]);

        // 2. Consulta optimizada usando 'when' para filtros opcionales
        $medicos = Medico::with(['especialidad', 'centrosMedicos']) // Ajusta 'centrosMedicos' según tu modelo Medico.php
            ->when($request->id_especialidad, fn ($q, $v) => $q->where('id_especialidad', $v))
            ->when($request->nombre, function ($q, $v) {
                // Búsqueda flexible por nombre o apellido
                $q->where(function($query) use ($v) {
                    $query->where('nombre', 'LIKE', "%{$v}%")
                          ->orWhere('apellido', 'LIKE', "%{$v}%");
                });
            })
            ->when($request->idioma, fn ($q, $v) => $q->where('idioma', 'LIKE', "%{$v}%"))
            ->when($request->id_centro, function ($q, $v) {
                // Filtro a través de la relación de centros médicos
                $q->whereHas('centrosMedicos', fn ($c) => $c->where('centros_medicos.id', $v));
            })
            ->paginate($request->integer('per_page', 15));

        // 3. Retornamos la respuesta (usando $this->ok si lo tienes en ApiController o response()->json)
        return method_exists($this, 'ok') ? $this->ok($medicos) : response()->json($medicos, 200);
    }

    /**
     * Detalle de un médico específico.
     */
    public function show(Medico $medico): JsonResponse
    {
        $medico->load(['especialidad', 'centrosMedicos']);
        
        return method_exists($this, 'ok') ? $this->ok($medico) : response()->json($medico, 200);
    }
}