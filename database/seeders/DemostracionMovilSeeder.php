<?php
namespace Database\Seeders;
use App\Models\{Cita,EstadoCita,Medico,Usuario,Receta,Medicamento,HistorialMedico,TipoRegistro};
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Carbon\CarbonImmutable;
use RuntimeException;

/** Datos ficticios para grabación; se pueden cargar varias veces sin duplicarlos. */
class DemostracionMovilSeeder extends Seeder
{
    public function run(): void
    {
        if (!app()->environment(['local','testing'])) throw new RuntimeException('Solo disponible para pruebas locales.');
        $correo = getenv('DEMO_CORREO') ?: null;
        $usuarios = Usuario::query()->when($correo, fn($q) => $q->where('correo',$correo))
            ->when(!$correo, fn($q) => $q->whereNotNull('firebase_uid')->orWhere('correo','like','%@equipo.salud.test'))->get();
        if ($usuarios->isEmpty()) throw new RuntimeException('Primero inicia sesión para crear tu perfil en esta base.');
        $medicos = Medico::orderByRaw('id_usuario IS NULL')->orderBy('id_medico')->get();
        $estados = EstadoCita::pluck('id_estado','nombre_estado');
        if ($medicos->isEmpty() || collect(['Completada','Confirmada','Pendiente','Cancelada'])->contains(fn($e)=>!isset($estados[$e]))) throw new RuntimeException('Faltan médicos o estados de cita.');
        DB::transaction(function() use ($usuarios,$medicos,$estados) {
            $tipo = TipoRegistro::firstOrCreate(['nombre_tipo'=>'Consulta']);
            $tratamientos = [
                ['nombre' => 'Acetaminofén 500 mg', 'descripcion' => 'Analgésico y antipirético', 'diagnostico' => 'Cefalea tensional', 'motivo' => 'Dolor de cabeza', 'indicaciones' => 'Mantener una buena hidratación y horarios regulares de descanso. Control si las molestias persisten.', 'dosis' => '1 tableta por vía oral', 'frecuencia' => 'Cada 8 horas si hay dolor', 'duracion' => '3 días', 'observaciones' => 'Paciente estable, sin fiebre ni signos de alarma. Se indican medidas generales y seguimiento.'],
                ['nombre' => 'Loratadina 10 mg', 'descripcion' => 'Antihistamínico', 'diagnostico' => 'Rinitis alérgica', 'motivo' => 'Estornudos y congestión nasal', 'indicaciones' => 'Evitar la exposición al polvo y al humo. Mantener ventilados los espacios y acudir al control si persisten las molestias.', 'dosis' => '1 tableta por vía oral', 'frecuencia' => 'Cada 24 horas', 'duracion' => '5 días', 'observaciones' => 'Resultados de pruebas: evaluación clínica sin signos de infección respiratoria. Se programa seguimiento de síntomas.'],
            ];
            $anterior = Medicamento::where('nombre_medicamento', 'Medicamento de demostración')->first();
            foreach ($usuarios as $usuario) {
                foreach ([[-12,'Completada','Consulta general'],[-5,'Completada','Control de seguimiento'],[2,'Confirmada','Revisión programada'],[5,'Pendiente','Evaluación preventiva'],[-2,'Cancelada','Consulta reprogramada']] as $i=>[$dias,$estado,$motivo]) {
                    $medico = $medicos[$i % $medicos->count()];
                    $fecha = CarbonImmutable::parse('2026-11-15 09:00:00', config('app.timezone'))->addDays($dias)->addMinutes($usuario->id_usuario*10);
                    $identidad = ['id_usuario'=>$usuario->id_usuario, 'id_medico'=>$medico->id_medico, 'fecha_hora'=>$fecha];
                    $cita = Cita::where('id_usuario',$usuario->id_usuario)->where('motivo_consulta','[DEMO VIDEO] '.$motivo)->first()
                        ?? Cita::firstOrCreate($identidad, ['id_estado'=>$estados[$estado], 'motivo_consulta'=>$motivo]);
                    $cita->update(['motivo_consulta'=>$tratamientos[$i]['motivo'] ?? $motivo]);
                    if ($estado !== 'Completada') continue;
                    $t = $tratamientos[$i];
                    $medicamento = Medicamento::firstOrCreate(['nombre_medicamento'=>$t['nombre']], ['descripcion_basica'=>$t['descripcion']]);
                    $receta=Receta::updateOrCreate(['id_cita'=>$cita->id_cita],['id_usuario'=>$usuario->id_usuario,'fecha_emision'=>$fecha->toDateString(),'indicaciones_generales'=>$t['indicaciones']]);
                    $detalle = $anterior ? $receta->detalles()->where('id_medicamento',$anterior->id_medicamento)->first() : null;
                    $datos = ['id_medicamento'=>$medicamento->id_medicamento,'dosis'=>$t['dosis'],'frecuencia'=>$t['frecuencia'],'duracion'=>$t['duracion']];
                    if ($detalle) $detalle->update($datos);
                    else $receta->detalles()->updateOrCreate(['id_medicamento'=>$medicamento->id_medicamento],$datos);
                    HistorialMedico::updateOrCreate(['id_cita'=>$cita->id_cita],['id_usuario'=>$usuario->id_usuario,'id_tipo_registro'=>$tipo->id_tipo_registro,'diagnostico'=>$t['diagnostico'],'observaciones'=>$t['observaciones'],'fecha_registro'=>$fecha]);
                }
            }
            if ($anterior && !\App\Models\DetalleReceta::where('id_medicamento',$anterior->id_medicamento)->exists()) $anterior->delete();
        });
        $this->command?->info('Datos de demostración preparados para '.$usuarios->count().' cuentas.');
    }
}
