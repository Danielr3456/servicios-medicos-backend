<?php

namespace Tests\Feature;

use App\Models\CentroMedico;
use App\Models\Cita;
use App\Models\Especialidad;
use App\Models\Medico;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminWebApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->authenticateRole('administrador');
    }

    private function authenticateRole(string $role): void
    {
        $user = Usuario::where('rol', $role)->firstOrFail();
        $user->update(['firebase_uid' => 'test-'.$role]);
        $verifier = \Mockery::mock(\App\Services\FirebaseTokenVerifier::class);
        $verifier->shouldReceive('verify')->andReturn(['sub' => 'test-'.$role]);
        $this->app->instance(\App\Services\FirebaseTokenVerifier::class, $verifier);
        $this->withToken('mock-firebase-'.$role);
    }

    public function test_administracion_denegada_a_paciente_y_medico(): void
    {
        foreach (['paciente', 'medico'] as $rol) {
            $this->authenticateRole($rol);
            foreach (
                [
                    '/api/admin/medicos',
                    '/api/admin/usuarios',
                    '/api/admin/resumen',
                    '/api/admin/reportes/citas',
                ]
                as $path
            ) {
                $this->getJson($path)->assertForbidden();
            }
            $this->postJson('/api/admin/especialidades', [
                'nombre_especialidad' => 'Prohibido',
            ])->assertForbidden();
        }
    }

    public function test_especialidades_crud_y_validacion(): void
    {
        $this->postJson('/api/admin/especialidades', [])->assertUnprocessable();
        $id = $this->postJson('/api/admin/especialidades', ['nombre_especialidad' => 'Neurología'])
            ->assertCreated()
            ->json('data.id_especialidad');
        $this->postJson('/api/admin/especialidades', [
            'nombre_especialidad' => 'Neurología',
        ])->assertUnprocessable();
        $this->putJson("/api/admin/especialidades/$id", [
            'nombre_especialidad' => 'Neurología clínica',
        ])->assertOk();
        $this->getJson("/api/admin/especialidades/$id")
            ->assertOk()
            ->assertJsonPath('data.nombre_especialidad', 'Neurología clínica');
        $this->deleteJson("/api/admin/especialidades/$id")->assertOk();
        $this->getJson("/api/admin/especialidades/$id")->assertNotFound();
    }

    public function test_medico_no_puede_vincular_cuenta_paciente(): void
    {
        $body = [
            'nombre_completo' => 'Prueba',
            'idioma' => 'Español',
            'id_especialidad' => Especialidad::first()->id_especialidad,
            'id_usuario' => Usuario::where('rol', 'paciente')->first()->id_usuario,
        ];
        $this->postJson('/api/admin/medicos', $body)->assertUnprocessable();
        unset($body['id_usuario']);
        $id = $this->postJson('/api/admin/medicos', $body)->assertCreated()->json('data.id_medico');
        $this->putJson("/api/admin/medicos/$id", [
            'nombre_completo' => 'Nombre actualizado',
        ])->assertOk();
        $this->deleteJson("/api/admin/medicos/$id")->assertOk();
    }

    public function test_listado_administrativo_de_medicos_filtra_por_nombre_y_especialidad(): void
    {
        $especialidad = Especialidad::firstOrFail();

        $this->getJson('/api/admin/medicos?nombre=Carlos&id_especialidad=' . $especialidad->id_especialidad)
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.nombre_completo', 'Dr. Carlos Ramirez');
    }

    public function test_centros_crud_y_coordenadas(): void
    {
        $data = [
            'nombre_centro' => 'Nuevo centro',
            'direccion' => 'San Salvador',
            'latitud' => 13.69,
            'longitud' => -89.19,
        ];
        $this->postJson(
            '/api/admin/centros-medicos',
            array_merge($data, ['latitud' => 91]),
        )->assertUnprocessable();
        $id = $this->postJson('/api/admin/centros-medicos', $data)
            ->assertCreated()
            ->json('data.id_centro');
        $this->putJson("/api/admin/centros-medicos/$id", [
            'direccion' => 'Nueva dirección',
        ])->assertOk();
        $this->getJson("/api/admin/centros-medicos/$id")->assertJsonPath(
            'data.direccion',
            'Nueva dirección',
        );
        $this->deleteJson("/api/admin/centros-medicos/$id")->assertOk();

        $idSinCoordenadas = $this->postJson('/api/admin/centros-medicos', [
            'nombre_centro' => 'Centro sin coordenadas',
            'direccion' => 'Dirección',
        ])->assertCreated()->json('data.id_centro');
        $this->assertDatabaseHas('centros_medicos', [
            'id_centro' => $idSinCoordenadas,
            'latitud' => null,
            'longitud' => null,
        ]);
        $this->deleteJson("/api/admin/centros-medicos/$idSinCoordenadas")->assertOk();
    }

    public function test_no_se_borran_relaciones_por_accidente(): void
    {
        $medico = Medico::first();
        $centro = $medico->centros()->first();
        $this->deleteJson('/api/admin/medicos/' . $medico->id_medico)->assertConflict();
        $this->deleteJson(
            '/api/admin/especialidades/' . $medico->id_especialidad,
        )->assertConflict();
        $this->deleteJson('/api/admin/centros-medicos/' . $centro->id_centro)->assertConflict();
        $this->assertDatabaseHas('medicos', ['id_medico' => $medico->id_medico]);
    }

    public function test_asignacion_unica_al_crear_y_actualizar(): void
    {
        $centro = CentroMedico::create([
            'nombre_centro' => 'Centro nuevo',
            'direccion' => 'Centro',
            'latitud' => 0,
            'longitud' => 0,
        ]);
        $medico = Medico::first();
        $body = [
            'id_medico' => $medico->id_medico,
            'id_centro' => $centro->id_centro,
            'horario_atencion' => 'Lunes',
        ];
        $id = $this->postJson('/api/admin/asignaciones', $body)
            ->assertCreated()
            ->json('data.id_asignacion');
        $this->postJson('/api/admin/asignaciones', $body)->assertUnprocessable();
        $existing = $medico
            ->centros()
            ->where('centros_medicos.id_centro', '!=', $centro->id_centro)
            ->first();
        $this->putJson("/api/admin/asignaciones/$id", [
            'id_centro' => $existing->id_centro,
        ])->assertUnprocessable();
        $this->putJson("/api/admin/asignaciones/$id", ['horario_atencion' => 'Martes'])->assertOk();
        $this->deleteJson("/api/admin/asignaciones/$id")->assertOk();
    }

    public function test_reporte_filtra_fecha_completa_y_estado(): void
    {
        $cita = Cita::first();
        $cita->update(['fecha_hora' => '2026-10-18 23:59:00']);
        $this->getJson(
            '/api/admin/reportes/citas?desde=2026-10-18&hasta=2026-10-18&id_estado=' .
                $cita->id_estado,
        )
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id_cita', $cita->id_cita);
        $this->getJson('/api/admin/reportes/citas?id_cita=' . $cita->id_cita)
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id_cita', $cita->id_cita);
        $this->getJson('/api/admin/resumen?desde=2026-10-18&hasta=2026-10-18')
            ->assertOk()
            ->assertJsonPath('data.citas', 1);
        $this->getJson(
            '/api/admin/reportes/citas?desde=2026-10-18&hasta=2026-10-01',
        )->assertUnprocessable();
        $this->getJson('/api/admin/medicos?per_page=99999')->assertUnprocessable();
        $this->getJson('/api/admin/reportes/citas?hasta=2026-10-18')->assertOk();
    }

    public function test_reprogramar_cita_rechaza_horario_ocupado(): void
    {
        $medico = Medico::firstOrFail();
        $usuario = Usuario::where('rol', 'paciente')->firstOrFail();
        $estado = \App\Models\EstadoCita::where('nombre_estado', 'Confirmada')->value('id_estado');
        $primeraFecha = now()->addDays(4)->setTime(10, 0, 0);
        $fechaOcupada = now()->addDays(5)->setTime(10, 0, 0);
        $primera = Cita::create([
            'id_usuario' => $usuario->id_usuario,
            'id_medico' => $medico->id_medico,
            'id_estado' => $estado,
            'fecha_hora' => $primeraFecha,
        ]);
        Cita::create([
            'id_usuario' => $usuario->id_usuario,
            'id_medico' => $medico->id_medico,
            'id_estado' => $estado,
            'fecha_hora' => $fechaOcupada,
        ]);

        $this->putJson('/api/citas/' . $primera->id_cita, [
            'fecha_hora' => $fechaOcupada->format('Y-m-d H:i:s'),
        ])->assertConflict()->assertJsonPath('message', 'El médico ya tiene una cita en ese horario');

        $this->assertDatabaseHas('citas', [
            'id_cita' => $primera->id_cita,
            'fecha_hora' => $primeraFecha->format('Y-m-d H:i:s'),
        ]);
    }

    public function test_confirmar_cita_cancelada_rechaza_horario_ocupado(): void
    {
        $medico = Medico::firstOrFail();
        $usuario = Usuario::where('rol', 'paciente')->firstOrFail();
        $fecha = now()->addDays(6)->setTime(11, 0, 0);
        $confirmada = \App\Models\EstadoCita::where('nombre_estado', 'Confirmada')->value('id_estado');
        $cancelada = \App\Models\EstadoCita::where('nombre_estado', 'Cancelada')->value('id_estado');
        $ocupada = Cita::create([
            'id_usuario' => $usuario->id_usuario,
            'id_medico' => $medico->id_medico,
            'id_estado' => $confirmada,
            'fecha_hora' => $fecha,
        ]);
        $cita = Cita::create([
            'id_usuario' => $usuario->id_usuario,
            'id_medico' => $medico->id_medico,
            'id_estado' => $cancelada,
            'fecha_hora' => $fecha,
        ]);

        $this->patchJson('/api/citas/' . $cita->id_cita . '/estado', [
            'id_estado' => $confirmada,
        ])->assertConflict();

        $this->assertDatabaseHas('citas', [
            'id_cita' => $cita->id_cita,
            'id_estado' => $cancelada,
        ]);
        $this->assertDatabaseHas('citas', ['id_cita' => $ocupada->id_cita]);
    }

    public function test_usuarios_no_exponen_contrasenas_y_lecturas_moviles_siguen_disponibles(): void
    {
        $response = $this->getJson('/api/admin/usuarios?rol=paciente')->assertOk();
        $this->assertArrayNotHasKey('contrasena', $response->json('data.0'));
        $this->assertArrayNotHasKey(
            'contrasena',
            $this->getJson('/api/auth/me')->assertOk()->json('data'),
        );
        $this->getJson('/api/medicos')->assertOk();
        $this->getJson('/api/centros-medicos')->assertOk();
    }
}
