<?php

namespace Tests\Feature;

use App\Models\Cita;
use App\Models\EstadoCita;
use App\Models\Usuario;
use App\Services\FirebaseTokenVerifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CitasAdministracionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $user = Usuario::where('rol', 'administrador')->firstOrFail();
        $user->update(['firebase_uid' => 'admin-citas']);
        $verifier = \Mockery::mock(FirebaseTokenVerifier::class);
        $verifier->shouldReceive('verify')->andReturn(['sub' => 'admin-citas']);
        $this->app->instance(FirebaseTokenVerifier::class, $verifier);
        $this->withToken('token-citas');
    }

    public function test_reprogramacion_rechaza_horario_ocupado_y_permite_el_libre(): void
    {
        $cita = Cita::firstOrFail();
        $ocupada = Cita::create([
            'id_usuario' => $cita->id_usuario, 'id_medico' => $cita->id_medico,
            'id_estado' => EstadoCita::where('nombre_estado', 'Confirmada')->value('id_estado'),
            'fecha_hora' => now()->addDays(4)->startOfHour(),
        ]);
        $original = $cita->fecha_hora->toDateTimeString();
        $this->putJson('/api/citas/'.$cita->id_cita, ['fecha_hora' => $ocupada->fecha_hora->format('Y-m-d\TH:i')])->assertConflict();
        $this->assertSame($original, $cita->fresh()->fecha_hora->toDateTimeString());
        $libre = now()->addDays(6)->startOfHour()->format('Y-m-d\TH:i');
        $this->putJson('/api/citas/'.$cita->id_cita, ['fecha_hora' => $libre, 'motivo_consulta' => 'Control actualizado'])->assertOk();
        $this->assertSame('Control actualizado', $cita->fresh()->motivo_consulta);
        $this->putJson('/api/citas/'.$cita->id_cita, ['motivo_consulta' => null])->assertOk();
        $this->assertNull($cita->fresh()->motivo_consulta);
    }

    public function test_reactivar_cancelada_no_duplica_horario_y_cancelar_lo_libera(): void
    {
        $cita = Cita::firstOrFail();
        $cancelada = EstadoCita::where('nombre_estado', 'Cancelada')->value('id_estado');
        $confirmada = EstadoCita::where('nombre_estado', 'Confirmada')->value('id_estado');
        $cita->update(['id_estado' => $cancelada]);
        $otra = Cita::create([
            'id_usuario' => $cita->id_usuario, 'id_medico' => $cita->id_medico,
            'id_estado' => $confirmada, 'fecha_hora' => $cita->fecha_hora,
        ]);
        $this->patchJson('/api/citas/'.$cita->id_cita.'/estado', ['id_estado' => $confirmada])->assertConflict();
        $this->patchJson('/api/citas/'.$otra->id_cita.'/estado', ['id_estado' => $cancelada])->assertOk();
        $this->patchJson('/api/citas/'.$cita->id_cita.'/estado', ['id_estado' => $confirmada])->assertOk();
        $this->patchJson('/api/citas/'.$cita->id_cita.'/estado', ['id_estado' => 99999])->assertUnprocessable();
    }

    public function test_reporte_incluye_final_del_dia_y_filtra_medico(): void
    {
        $cita = Cita::firstOrFail();
        $cita->update(['fecha_hora' => '2030-12-10 23:59:59']);
        $response = $this->getJson('/api/admin/reportes/citas?desde=2030-12-10&hasta=2030-12-10&id_medico='.$cita->id_medico)
            ->assertOk()->assertJsonPath('meta.total', 1);
        $this->assertSame($cita->id_cita, $response->json('data.0.id_cita'));
        $this->getJson('/api/admin/reportes/citas?desde=2030-12-11&hasta=2030-12-10')->assertUnprocessable();
    }
}
