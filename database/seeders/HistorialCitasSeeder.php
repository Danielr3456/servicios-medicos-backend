<?php

namespace Database\Seeders;

use App\Models\Cita;
use App\Models\EstadoCita;
use App\Models\Medico;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Datos ficticios reproducibles; no crea cuentas ni contraseñas en Firebase. */
class HistorialCitasSeeder extends Seeder
{
    public function run(): void
    {
        $this->checkEnvironment();
        DB::transaction(function () {
            foreach ([
                ['Omar Alexander', 'omar@equipo.salud.test'],
                ['Enrique Rivas Aguirre', 'enrique@equipo.salud.test'],
                ['Cristina Noemí Flores', 'cristina@equipo.salud.test'],
                ['Helen Martínez', 'helen@equipo.salud.test'],
            ] as [$name, $email]) {
                $user = Usuario::firstOrCreate(['correo' => $email], ['nombre_completo' => $name, 'rol' => 'paciente']);
                $this->seedForUser($user);
            }
        });
    }

    public function seedForUser(Usuario $user): int
    {
        $this->checkEnvironment();
        $doctors = Medico::orderBy('id_medico')->get();
        $states = EstadoCita::pluck('id_estado', 'nombre_estado');
        if ($doctors->isEmpty() || collect(['Completada', 'Cancelada', 'Pendiente', 'Confirmada'])->contains(fn ($state) => !isset($states[$state]))) {
            throw new RuntimeException('Primero instala los catálogos y médicos del proyecto.');
        }
        // Fechas fijas: ejecutar otra vez no genera duplicados ni mueve citas existentes.
        $base = CarbonImmutable::parse('2026-11-02 15:00:00', 'UTC');
        $appointments = [
            [-45, 'Completada', 'Consulta general'],
            [-37, 'Completada', 'Control periódico de salud'],
            [-30, 'Cancelada', 'Evaluación de rutina'],
            [-23, 'Completada', 'Seguimiento de consulta'],
            [-18, 'Completada', 'Valoración médica general'],
            [-12, 'Completada', 'Consulta de seguimiento'],
            [-7, 'Cancelada', 'Revisión preventiva'],
            [-3, 'Completada', 'Control de seguimiento'],
            [2, 'Pendiente', 'Consulta de medicina general'],
            [5, 'Confirmada', 'Control médico programado'],
            [8, 'Confirmada', 'Evaluación preventiva'],
            [14, 'Pendiente', 'Revisión general de salud'],
        ];
        DB::transaction(function () use ($user, $doctors, $states, $base, $appointments) {
            foreach ($appointments as $index => [$days, $state, $reason]) {
                $identity = [
                    'id_usuario' => $user->id_usuario,
                    'id_medico' => $doctors[$index % $doctors->count()]->id_medico,
                    'fecha_hora' => $base->addDays($days)->addHours($index % 3)->toDateTimeString(),
                ];
                // Convertir únicamente los seis ejemplos que agregamos antes a este usuario.
                $legacy = Cita::where('id_usuario', $user->id_usuario)
                    ->where('motivo_consulta', 'like', '[PRUEBA HISTORIAL '.str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT).']%')->first();
                if ($legacy && ! Cita::where($identity)->exists()) {
                    $legacy->update([...$identity, 'id_estado' => $states[$state], 'motivo_consulta' => $reason]);
                } else {
                    Cita::firstOrCreate($identity, ['id_estado' => $states[$state], 'motivo_consulta' => $reason]);
                }
            }
        });
        return count($appointments);
    }

    private function checkEnvironment(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('La semilla del historial es solo para desarrollo y pruebas.');
        }
    }
}
