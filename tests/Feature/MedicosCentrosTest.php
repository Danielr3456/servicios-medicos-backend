<?php

namespace Tests\Feature;

use App\Models\CentroMedico;
use App\Models\Especialidad;
use App\Models\Medico;
use App\Models\Usuario;
use App\Services\FirebaseTokenVerifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MedicosCentrosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $usuario = Usuario::where('rol', 'administrador')->firstOrFail();
        $usuario->update(['firebase_uid' => 'admin-centros']);
        $verifier = \Mockery::mock(FirebaseTokenVerifier::class);
        $verifier->shouldReceive('verify')->andReturn(['sub' => 'admin-centros']);
        $this->app->instance(FirebaseTokenVerifier::class, $verifier);
        $this->withToken('token-centros');
    }

    private function datos(): array
    {
        return ['nombre_completo' => 'Dra. Rivera', 'id_especialidad' => Especialidad::firstOrFail()->id_especialidad,
            'idioma' => 'Español', 'disponibilidad' => null];
    }

    public function test_alta_con_centros_y_edicion_conserva_horarios_e_idioma(): void
    {
        $centros = CentroMedico::take(2)->pluck('id_centro')->all();
        $totalCentros = CentroMedico::count();
        $response = $this->postJson('/api/admin/medicos', $this->datos() + ['centros' => $centros])->assertCreated();
        $id = $response->json('data.id_medico');
        $response->assertJsonCount(2, 'data.centros');
        $medico = Medico::findOrFail($id);
        $medico->centros()->updateExistingPivot($centros[0], ['horario_atencion' => 'Lunes 08:00-12:00']);
        $this->putJson("/api/admin/medicos/$id", ['nombre_completo' => 'Dra. Rivera editada', 'centros' => [$centros[0]]])
            ->assertOk()->assertJsonCount(1, 'data.centros')->assertJsonPath('data.idioma', 'Español');
        $this->assertSame('Lunes 08:00-12:00', $medico->fresh()->centros->first()->pivot->horario_atencion);
        $this->putJson("/api/admin/medicos/$id", ['disponibilidad' => 'Martes 09:00-11:00'])->assertOk()->assertJsonCount(1, 'data.centros');
        $this->deleteJson("/api/admin/medicos/$id")->assertConflict();
        $this->putJson("/api/admin/medicos/$id", ['centros' => []])->assertOk()->assertJsonCount(0, 'data.centros');
        $this->deleteJson("/api/admin/medicos/$id")->assertOk();
        $this->assertDatabaseCount('centros_medicos', $totalCentros);
    }

    public function test_centros_invalidos_no_guardan_perfil_parcial_y_duplicados_se_rechazan(): void
    {
        $medico = Medico::firstOrFail();
        $nombre = $medico->nombre_completo;
        $centros = $medico->centros()->pluck('centros_medicos.id_centro')->all();
        $this->putJson('/api/admin/medicos/'.$medico->id_medico, ['nombre_completo' => 'No guardar', 'centros' => [999999]])
            ->assertUnprocessable()->assertJsonValidationErrors('centros.0');
        $this->assertSame($nombre, $medico->fresh()->nombre_completo);
        $this->assertSame($centros, $medico->fresh()->centros()->pluck('centros_medicos.id_centro')->all());
        $centro = CentroMedico::firstOrFail()->id_centro;
        $this->postJson('/api/admin/medicos', $this->datos() + ['centros' => [$centro, $centro]])->assertUnprocessable();
        $this->postJson('/api/admin/medicos', $this->datos() + ['centros' => null])->assertUnprocessable();
    }
}
