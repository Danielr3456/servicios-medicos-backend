<?php

namespace Tests\Feature;

use App\Models\Cita;
use App\Models\EstadoCita;
use App\Models\Medico;
use App\Models\Usuario;
use App\Services\FirebaseTokenVerifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HistorialAjustesTest extends TestCase
{
    use RefreshDatabase;

    private function patient(): Usuario
    {
        $this->seed();
        $user = Usuario::where('rol', 'paciente')->firstOrFail();
        $user->update(['firebase_uid' => 'historial-test']);
        $verifier = \Mockery::mock(FirebaseTokenVerifier::class);
        $verifier->shouldReceive('verify')->andReturn(['sub' => 'historial-test']);
        $this->app->instance(FirebaseTokenVerifier::class, $verifier);
        $this->withToken('test-firebase');
        return $user;
    }

    public function test_historial_filtra_estado_y_pagina_sin_exponer_otro_paciente(): void
    {
        $user = $this->patient();
        $state = EstadoCita::firstOrFail();
        Cita::create(['id_usuario' => $user->id_usuario, 'id_medico' => Medico::first()->id_medico, 'id_estado' => $state->id_estado, 'fecha_hora' => now()->subDays(2)]);
        $other = Usuario::create(['nombre_completo' => 'Otro paciente', 'correo' => 'otro-historial@test.com', 'rol' => 'paciente']);
        $foreign = Cita::create(['id_usuario' => $other->id_usuario, 'id_medico' => Medico::first()->id_medico, 'id_estado' => $state->id_estado, 'fecha_hora' => now()->subDay()]);
        $response = $this->getJson('/api/usuarios/'.$user->id_usuario.'/citas?id_estado='.$state->id_estado.'&per_page=1')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.per_page', 1);
        foreach ($response->json('data') as $item) {
            $this->assertSame($user->id_usuario, $item['id_usuario']);
            $this->assertSame($state->id_estado, $item['id_estado']);
        }
        $this->getJson('/api/usuarios/'.$other->id_usuario.'/citas')->assertForbidden();
        $this->getJson('/api/citas/'.$foreign->id_cita)->assertForbidden();
        $this->getJson('/api/usuarios/'.$user->id_usuario.'/citas?per_page=101')->assertUnprocessable();
        $this->getJson('/api/usuarios/'.$user->id_usuario.'/citas?id_estado=99999')->assertUnprocessable();
    }

    public function test_ajustes_actualiza_perfil_sin_modificar_identidad_ni_rol(): void
    {
        $user = $this->patient();
        $this->putJson('/api/auth/me', ['nombre_completo' => 'Nombre actualizado', 'telefono' => '77777777', 'fecha_nacimiento' => '1998-05-10', 'rol' => 'administrador', 'correo' => 'cambiado@test.com'])
            ->assertOk()->assertJsonPath('data.nombre_completo', 'Nombre actualizado')
            ->assertJsonPath('data.rol', 'paciente')->assertJsonPath('data.correo', $user->correo);
        $this->getJson('/api/auth/me')->assertOk()->assertJsonPath('data.telefono', '77777777');
        $this->putJson('/api/auth/me', ['telefono' => null, 'fecha_nacimiento' => null])->assertOk()->assertJsonPath('data.fecha_nacimiento', null);
        $this->putJson('/api/auth/me', ['fecha_nacimiento' => now()->addDay()->toDateString()])->assertUnprocessable();
        $this->putJson('/api/auth/me', ['nombre_completo' => ''])->assertUnprocessable();
    }
    public function test_semilla_es_reutilizable_y_conserva_citas_reales(): void
    {
        $user = $this->patient();
        $existing = $user->citas()->count();
        $seeder = app(\Database\Seeders\HistorialCitasSeeder::class);
        $seeder->seedForUser($user);
        $seeder->seedForUser($user);
        $this->assertSame($existing + 12, $user->citas()->count());
        $this->assertFalse($user->citas()->where('motivo_consulta', 'like', '%PRUEBA HISTORIAL%')->exists());
        $seeder->run();
        $seeder->run();
        $this->assertDatabaseHas('usuarios', ['nombre_completo' => 'Enrique Rivas Aguirre', 'correo' => 'enrique@equipo.salud.test']);
        $omar = Usuario::where('correo', 'omar@equipo.salud.test')->firstOrFail();
        $this->assertSame(12, $omar->citas()->count());
        $this->assertNull($omar->firebase_uid);
    }

    public function test_historial_con_55_citas_solo_entrega_10_por_pagina(): void
    {
        $user = $this->patient();
        $count = $user->citas()->count();
        for ($i = $count; $i < 55; $i++) {
            Cita::create(['id_usuario' => $user->id_usuario, 'id_medico' => Medico::first()->id_medico, 'id_estado' => EstadoCita::first()->id_estado, 'fecha_hora' => now()->subDays($i), 'motivo_consulta' => 'Consulta de rutina']);
        }
        $first = $this->getJson('/api/usuarios/'.$user->id_usuario.'/citas?per_page=10&page=1')
            ->assertOk()->assertJsonCount(10, 'data')->assertJsonPath('meta.total', 55)->assertJsonPath('meta.last_page', 6);
        $second = $this->getJson('/api/usuarios/'.$user->id_usuario.'/citas?per_page=10&page=2')
            ->assertOk()->assertJsonCount(10, 'data');
        $this->assertEmpty(array_intersect(array_column($first->json('data'), 'id_cita'), array_column($second->json('data'), 'id_cita')));
        $this->getJson('/api/usuarios/'.$user->id_usuario.'/citas?per_page=10&page=6')->assertOk()->assertJsonCount(5, 'data');
    }

}
