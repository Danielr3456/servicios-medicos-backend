<?php

namespace Database\Seeders;

use App\Models\CentroMedico;
use App\Models\Cita;
use App\Models\Especialidad;
use App\Models\EstadoCita;
use App\Models\ForoSalud;
use App\Models\HistorialMedico;
use App\Models\Medicamento;
use App\Models\Medico;
use App\Models\Receta;
use App\Models\TipoRegistro;
use App\Models\Usuario;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // ---- Catalogos ----
        foreach (['Pendiente', 'Confirmada', 'Completada', 'Cancelada'] as $e) {
            EstadoCita::create(['nombre_estado' => $e]);
        }

        foreach (['Consulta', 'Diagnostico', 'Laboratorio', 'Vacuna', 'Alergia', 'Cirugia'] as $t) {
            TipoRegistro::create(['nombre_tipo' => $t]);
        }

        $esp = collect(['Medicina General', 'Pediatria', 'Cardiologia', 'Dermatologia', 'Psicologia', 'Ginecologia'])
            ->mapWithKeys(fn ($n) => [$n => Especialidad::create(['nombre_especialidad' => $n])]);

        $meds = collect([
            ['Paracetamol 500mg', 'Analgesico y antipiretico'],
            ['Ibuprofeno 400mg', 'Antiinflamatorio'],
            ['Amoxicilina 500mg', 'Antibiotico de amplio espectro'],
            ['Loratadina 10mg', 'Antihistaminico'],
        ])->map(fn ($m) => Medicamento::create(['nombre_medicamento' => $m[0], 'descripcion_basica' => $m[1]]));

        // ---- Usuarios (contrasena de todos: password123) ----
        $admin = Usuario::create([
            'nombre_completo' => 'Administrador General', 'correo' => 'admin@salud.test',
            'contrasena' => 'password123', 'telefono' => '5550000000', 'rol' => 'administrador',
        ]);

        $paciente = Usuario::create([
            'nombre_completo' => 'Ana Lopez', 'correo' => 'paciente@salud.test',
            'contrasena' => 'password123', 'telefono' => '5551112222',
            'fecha_nacimiento' => '1995-04-12', 'rol' => 'paciente',
        ]);

        $userMedico = Usuario::create([
            'nombre_completo' => 'Dr. Carlos Ramirez', 'correo' => 'medico@salud.test',
            'contrasena' => 'password123', 'telefono' => '5553334444', 'rol' => 'medico',
        ]);

        // ---- Medicos ----
        $m1 = Medico::create([
            'id_usuario' => $userMedico->id_usuario, 'nombre_completo' => 'Dr. Carlos Ramirez',
            'id_especialidad' => $esp['Medicina General']->id_especialidad,
            'idioma' => 'Español, Inglés', 'disponibilidad' => 'Lunes a Viernes 08:00-14:00',
        ]);
        $m2 = Medico::create([
            'nombre_completo' => 'Dra. Laura Mendoza', 'id_especialidad' => $esp['Pediatria']->id_especialidad,
            'idioma' => 'Español', 'disponibilidad' => 'Martes y Jueves 10:00-18:00',
        ]);
        $m3 = Medico::create([
            'nombre_completo' => 'Dr. Jorge Salinas', 'id_especialidad' => $esp['Cardiologia']->id_especialidad,
            'idioma' => 'Español, Inglés', 'disponibilidad' => 'Lunes, Miércoles y Viernes 09:00-15:00',
        ]);
        $m4 = Medico::create([
            'nombre_completo' => 'Dra. Sofia Herrera', 'id_especialidad' => $esp['Dermatologia']->id_especialidad,
            'idioma' => 'Español, Francés', 'disponibilidad' => 'Lunes a Jueves 12:00-19:00',
        ]);

        // ---- Centros medicos (coordenadas de ejemplo, cambialas por las de tu ciudad) ----
        $c1 = CentroMedico::create([
            'nombre_centro' => 'Clinica Central', 'direccion' => 'Av. Reforma 100, Centro',
            'latitud' => 19.4326077, 'longitud' => -99.1332080, 'telefono_contacto' => '5555550001',
        ]);
        $c2 = CentroMedico::create([
            'nombre_centro' => 'Hospital Norte', 'direccion' => 'Calzada del Norte 250',
            'latitud' => 19.4900000, 'longitud' => -99.1200000, 'telefono_contacto' => '5555550002',
        ]);
        $c3 = CentroMedico::create([
            'nombre_centro' => 'Centro de Salud Sur', 'direccion' => 'Calle Sur 45, Col. Jardines',
            'latitud' => 19.3600000, 'longitud' => -99.1700000, 'telefono_contacto' => '5555550003',
        ]);

        $m1->centros()->attach([$c1->id_centro => ['horario_atencion' => 'Lun-Vie 08:00-14:00'], $c3->id_centro => ['horario_atencion' => 'Sab 09:00-13:00']]);
        $m2->centros()->attach([$c2->id_centro => ['horario_atencion' => 'Mar y Jue 10:00-18:00']]);
        $m3->centros()->attach([$c1->id_centro => ['horario_atencion' => 'Lun, Mie, Vie 09:00-15:00'], $c2->id_centro => ['horario_atencion' => 'Mar 09:00-12:00']]);
        $m4->centros()->attach([$c3->id_centro => ['horario_atencion' => 'Lun-Jue 12:00-19:00']]);

        // ---- Citas, historial y receta de ejemplo para la paciente ----
        $estado = fn ($n) => EstadoCita::where('nombre_estado', $n)->value('id_estado');

        $pasada = Cita::create([
            'id_usuario' => $paciente->id_usuario, 'id_medico' => $m1->id_medico,
            'id_estado' => $estado('Completada'), 'fecha_hora' => now()->subDays(10)->setTime(9, 0),
            'motivo_consulta' => 'Dolor de garganta y fiebre',
        ]);
        Cita::create([
            'id_usuario' => $paciente->id_usuario, 'id_medico' => $m3->id_medico,
            'id_estado' => $estado('Confirmada'), 'fecha_hora' => now()->addDays(5)->setTime(10, 0),
            'motivo_consulta' => 'Chequeo cardiologico anual',
        ]);

        HistorialMedico::create([
            'id_usuario' => $paciente->id_usuario,
            'id_tipo_registro' => TipoRegistro::where('nombre_tipo', 'Consulta')->value('id_tipo_registro'),
            'id_cita' => $pasada->id_cita, 'diagnostico' => 'Faringitis aguda',
            'observaciones' => 'Reposo e hidratacion', 'fecha_registro' => $pasada->fecha_hora,
        ]);
        HistorialMedico::create([
            'id_usuario' => $paciente->id_usuario,
            'id_tipo_registro' => TipoRegistro::where('nombre_tipo', 'Alergia')->value('id_tipo_registro'),
            'diagnostico' => 'Alergia a la penicilina', 'observaciones' => 'Registrada por el paciente',
            'fecha_registro' => now()->subYear(),
        ]);

        $receta = Receta::create([
            'id_cita' => $pasada->id_cita, 'id_usuario' => $paciente->id_usuario,
            'indicaciones_generales' => 'Tomar abundantes liquidos y reposar 3 dias.',
            'fecha_emision' => $pasada->fecha_hora->toDateString(),
        ]);
        $receta->detalles()->createMany([
            ['id_medicamento' => $meds[0]->id_medicamento, 'dosis' => '1 tableta', 'frecuencia' => 'Cada 8 horas', 'duracion' => '5 dias'],
            ['id_medicamento' => $meds[1]->id_medicamento, 'dosis' => '1 tableta', 'frecuencia' => 'Cada 12 horas', 'duracion' => '3 dias'],
        ]);

        // ---- Foro ----
        ForoSalud::create([
            'id_usuario' => $paciente->id_usuario, 'titulo' => 'Consejos para dormir mejor',
            'contenido' => '¿Alguien tiene recomendaciones para mejorar la calidad del sueno?',
            'fecha_publicacion' => now()->subDays(2),
        ]);
        ForoSalud::create([
            'id_usuario' => $admin->id_usuario, 'titulo' => 'Bienvenidos al foro de salud',
            'contenido' => 'Comparte tus dudas y experiencias con respeto.',
            'fecha_publicacion' => now()->subDays(7),
        ]);
    }
}
