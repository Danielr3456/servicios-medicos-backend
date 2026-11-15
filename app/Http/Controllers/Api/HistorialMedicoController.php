<?php

namespace App\Http\Controllers\Api;

use App\Models\HistorialMedico;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HistorialMedicoController extends ApiController
{
    /** Historial del usuario autenticado. Filtro opcional: id_tipo_registro. */
    public function index(Request $request): JsonResponse
    {
        $registros = HistorialMedico::with(['tipo', 'cita.medico'])
            ->where('id_usuario', $request->user()->id_usuario)
            ->when($request->id_tipo_registro, fn ($q, $v) => $q->where('id_tipo_registro', $v))
            ->orderByDesc('fecha_registro')
            ->paginate($request->integer('per_page', 15));

        return $this->ok($registros);
    }

    public function show(Request $request, HistorialMedico $historial): JsonResponse
    {
        if ((int) $historial->id_usuario !== (int) $request->user()->id_usuario && $request->user()->rol !== 'administrador') {
            return $this->fail('No autorizado', 403);
        }

        return $this->ok($historial->load(['tipo', 'cita.medico']));
    }
}
