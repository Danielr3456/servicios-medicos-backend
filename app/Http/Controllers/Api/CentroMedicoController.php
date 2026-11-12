<?php

namespace App\Http\Controllers\Api;

use App\Models\CentroMedico;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CentroMedicoController extends ApiController
{
    /** Lista completa (sin paginar) pensada para pintar pines en el mapa: id, nombre, latitud, longitud y sus médicos */
    public function index(Request $request): JsonResponse
    {
        $centros = CentroMedico::with('medicos.especialidad')
            ->when($request->id_especialidad, fn ($q, $v) => $q->whereHas(
                'medicos', fn ($m) => $m->where('medicos.id_especialidad', $v)
            ))
            ->orderBy('nombre_centro')
            ->get();

        return $this->ok($centros);
    }

    public function show(CentroMedico $centro): JsonResponse
    {
        return $this->ok($centro->load('medicos.especialidad'));
    }
}