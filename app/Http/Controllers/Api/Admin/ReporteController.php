<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Api\ApiController;
use App\Models\CentroMedico;
use App\Models\Cita;
use App\Models\Especialidad;
use App\Models\Medico;
use Illuminate\Http\Request;

class ReporteController extends ApiController
{
    private function consulta(Request $request)
    {
        $data = $request->validate([
            'desde' => 'nullable|date_format:Y-m-d',
            'hasta' => array_filter([
                'nullable',
                'date_format:Y-m-d',
                $request->filled('desde') ? 'after_or_equal:desde' : null,
            ]),
            'id_estado' => 'nullable|integer|exists:estados_cita,id_estado',
            'id_medico' => 'nullable|integer|exists:medicos,id_medico',
            'id_cita' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        return Cita::query()
            ->when($data['desde'] ?? null, fn($q, $v) => $q->whereDate('fecha_hora', '>=', $v))
            ->when($data['hasta'] ?? null, fn($q, $v) => $q->whereDate('fecha_hora', '<=', $v))
            ->when($data['id_estado'] ?? null, fn($q, $v) => $q->where('id_estado', $v))
            ->when($data['id_medico'] ?? null, fn($q, $v) => $q->where('id_medico', $v))
            ->when($data['id_cita'] ?? null, fn($q, $v) => $q->where('id_cita', $v));
    }

    public function resumen(Request $request)
    {
        $query = $this->consulta($request);

        return $this->ok([
            'citas' => (clone $query)->count(),
            'medicos' => Medico::count(),
            'centros' => CentroMedico::count(),
            'especialidades' => Especialidad::count(),
            'por_estado' => (clone $query)
                ->join('estados_cita', 'citas.id_estado', '=', 'estados_cita.id_estado')
                ->selectRaw('estados_cita.nombre_estado, COUNT(*) as total')
                ->groupBy('estados_cita.nombre_estado')
                ->get(),
        ]);
    }

    public function citas(Request $request)
    {
        return $this->ok(
            $this->consulta($request)
                ->with(['medico.especialidad', 'estado', 'usuario:id_usuario,nombre_completo'])
                ->orderBy('fecha_hora')
                ->orderBy('id_cita')
                ->paginate($request->integer('per_page', 15)),
        );
    }
}
