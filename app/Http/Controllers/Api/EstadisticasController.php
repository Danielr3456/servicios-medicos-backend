<?php

namespace App\Http\Controllers\Api;

use App\Models\Cita;
use App\Models\DetalleReceta;
use App\Models\EstadoCita;
use App\Models\HistorialMedico;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EstadisticasController extends ApiController
{
    /** Datos para las grÃ¡ficas mÃ©dicas en la app */
    public function resumen(Request $request): JsonResponse
    {
        $user = $request->user();
        $esMedico = $user->rol === 'medico';
        $idMedico = $esMedico ? $user->medico?->id_medico : null;
        if ($esMedico && !$idMedico) return $this->fail('No hay perfil médico asociado.', 403);

        // 1. Citas por estado (Pendiente, Completada, Cancelada)
        $citasPorEstado = Cita::query()
            ->when($esMedico && $idMedico, fn($q) => $q->where('id_medico', $idMedico))
            ->when(!$esMedico, fn($q) => $q->where('id_usuario', $user->id_usuario))
            ->join('estados_cita', 'citas.id_estado', '=', 'estados_cita.id_estado')
            ->select('estados_cita.nombre_estado as estado', DB::raw('count(*) as total'))
            ->groupBy('estados_cita.nombre_estado')
            ->get();

        // 2. Top 5 Medicamentos mÃ¡s recetados
        $medicamentosTop = DetalleReceta::query()
            ->join('recetas', 'detalle_receta.id_receta', '=', 'recetas.id_receta')
            ->join('citas', 'recetas.id_cita', '=', 'citas.id_cita')
            ->join('medicamentos', 'detalle_receta.id_medicamento', '=', 'medicamentos.id_medicamento')
            ->when($esMedico && $idMedico, fn($q) => $q->where('citas.id_medico', $idMedico))
            ->when(!$esMedico, fn($q) => $q->where('citas.id_usuario', $user->id_usuario))
            ->select('medicamentos.nombre_medicamento as nombre', DB::raw('count(*) as total'))
            ->groupBy('medicamentos.nombre_medicamento')
            ->orderByDesc('total')
            ->limit(5)
            ->get();

        // 3. Totales generales
        $totalPacientes = Cita::when($esMedico && $idMedico, fn($q) => $q->where('id_medico', $idMedico))
            ->when(!$esMedico, fn($q) => $q->where('id_usuario', $user->id_usuario))
            ->distinct('id_usuario')
            ->count('id_usuario');

        $totalConsultas = Cita::when($esMedico && $idMedico, fn($q) => $q->where('id_medico', $idMedico))
            ->when(!$esMedico, fn($q) => $q->where('id_usuario', $user->id_usuario))
            ->count();

        return $this->ok([
            'total_pacientes' => $totalPacientes,
            'total_consultas' => $totalConsultas,
            'citas_por_estado' => $citasPorEstado,
            'medicamentos_top' => $medicamentosTop,
        ]);
    }

    /** Guardar registro de consulta y resultados de pruebas desde el mÃ©dico */
    public function registrarConsulta(Request $request): JsonResponse
{
    $data = $request->validate([
        'id_cita' => 'required|integer|exists:citas,id_cita',
        'diagnostico' => 'required|string|max:1000',
        'tratamiento' => 'nullable|string|max:1000',
        'resultados_pruebas' => 'nullable|string|max:2000',
        'observaciones' => 'nullable|string|max:1000',
    ]);

    $cita = Cita::findOrFail($data['id_cita']);
    $usuario = $request->user();
    if ($usuario->rol !== 'administrador' && !($usuario->rol === 'medico' && (int) $usuario->medico?->id_medico === (int) $cita->id_medico)) {
        return $this->fail('No autorizado para registrar esta consulta.', 403);
    }

    $tipoRegistroId = DB::table('tipos_registro')->value('id_tipo_registro') ?? 1;

    // Guardamos tratamiento y resultados de pruebas dentro de observaciones
    $notas = collect([
        !empty($data['tratamiento']) ? "Tratamiento: {$data['tratamiento']}" : null,
        !empty($data['resultados_pruebas']) ? "Resultados de pruebas: {$data['resultados_pruebas']}" : null,
        $data['observaciones'] ?? null,
    ])->filter()->implode("\n");

    $registro = HistorialMedico::updateOrCreate(
        ['id_cita' => $cita->id_cita],
        [
            'id_usuario' => $cita->id_usuario,
            'id_tipo_registro' => $tipoRegistroId,
            'diagnostico' => $data['diagnostico'],
            'observaciones' => $notas ?: null,
            'fecha_registro' => now(),
        ]
    );

    $completada = EstadoCita::where('nombre_estado', 'Completada')->value('id_estado');
    if ($completada) {
        $cita->update(['id_estado' => $completada]);
    }

    return $this->created($registro, 'Registro clÃ­nico y resultados guardados');
}
}