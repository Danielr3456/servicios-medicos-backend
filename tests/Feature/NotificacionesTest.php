<?php

namespace Tests\Feature;

use App\Models\Cita;
use App\Models\DispositivoPush;
use App\Models\EstadoCita;
use App\Models\Medico;
use App\Models\Notificacion;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class NotificacionesTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'ExponentPushToken[abc123]';

    protected function setUp(): void
    {
        parent::setUp();
        config(['firebase.require_auth' => false]);
        $this->seed();
        Http::fake(['exp.host/*' => Http::response(['data' => [['status' => 'ok']]])]);
    }

    private function como(string $rol): Usuario
    {
        $usuario = Usuario::where('rol', $rol)->firstOrFail();
        $uid = 'prueba-'.$usuario->id_usuario;
        $usuario->update(['firebase_uid' => $uid]);
        $verificador = \Mockery::mock(\App\Services\FirebaseTokenVerifier::class);
        $verificador->shouldReceive('verify')->andReturn(['sub' => $uid]);
        $this->app->instance(\App\Services\FirebaseTokenVerifier::class, $verificador);
        $this->withToken('firebase-de-prueba');

        return $usuario;
    }

    public function test_registra_dispositivo_y_valida_el_formato_del_token(): void
    {
        $paciente = $this->como('paciente');

        $this->postJson('/api/notificaciones/dispositivos', ['token' => 'cualquier-cosa'])->assertUnprocessable();
        $this->postJson('/api/notificaciones/dispositivos', ['token' => self::TOKEN, 'plataforma' => 'android'])->assertOk();

        $this->assertDatabaseHas('dispositivos_push', ['token' => self::TOKEN, 'id_usuario' => $paciente->id_usuario]);

        $this->postJson('/api/notificaciones/dispositivos/eliminar', ['token' => self::TOKEN])->assertOk();
        $this->assertDatabaseMissing('dispositivos_push', ['token' => self::TOKEN]);
    }

    public function test_agendar_cita_avisa_al_medico_y_manda_push(): void
    {
        $medico = Medico::whereNotNull('id_usuario')->firstOrFail();
        DispositivoPush::create(['id_usuario' => $medico->id_usuario, 'token' => self::TOKEN]);
        $this->como('paciente');

        $fecha = now()->next('Tuesday')->setTime(10, 0)->toDateTimeString();
        $this->postJson('/api/citas', ['id_medico' => $medico->id_medico, 'fecha_hora' => $fecha])->assertCreated();

        $this->assertDatabaseHas('notificaciones', ['id_usuario' => $medico->id_usuario, 'tipo' => 'cita_creada', 'leida' => false]);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'exp.host') && $request[0]['to'] === self::TOKEN);
    }

    public function test_cancelar_cita_avisa_al_medico_pero_no_a_quien_cancela(): void
    {
        $paciente = $this->como('paciente');
        $cita = Cita::where('id_usuario', $paciente->id_usuario)->firstOrFail();
        $cancelada = EstadoCita::where('nombre_estado', 'Cancelada')->value('id_estado');

        $this->patchJson("/api/citas/{$cita->id_cita}/estado", ['id_estado' => $cancelada])->assertOk();

        $this->assertDatabaseMissing('notificaciones', ['id_usuario' => $paciente->id_usuario, 'tipo' => 'cita_estado']);
        $this->assertDatabaseHas('notificaciones', ['id_usuario' => $cita->medico->id_usuario, 'tipo' => 'cita_estado']);
    }

    public function test_bandeja_es_privada_y_se_puede_marcar_leida_y_eliminar(): void
    {
        $paciente = $this->como('paciente');
        $otro = Usuario::where('rol', 'medico')->firstOrFail();
        $propia = Notificacion::create(['id_usuario' => $paciente->id_usuario, 'tipo' => 'aviso', 'titulo' => 'Hola', 'mensaje' => 'Mensaje']);
        $ajena = Notificacion::create(['id_usuario' => $otro->id_usuario, 'tipo' => 'aviso', 'titulo' => 'Privada', 'mensaje' => 'No']);

        $this->getJson('/api/notificaciones')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/notificaciones/no-leidas')->assertOk()->assertJsonPath('data.total', 1);

        $this->patchJson("/api/notificaciones/{$ajena->id_notificacion}/leida")->assertForbidden();
        $this->deleteJson("/api/notificaciones/{$ajena->id_notificacion}")->assertForbidden();

        $this->patchJson("/api/notificaciones/{$propia->id_notificacion}/leida")->assertOk();
        $this->getJson('/api/notificaciones/no-leidas')->assertJsonPath('data.total', 0);

        $this->deleteJson("/api/notificaciones/{$propia->id_notificacion}")->assertOk();
        $this->assertDatabaseMissing('notificaciones', ['id_notificacion' => $propia->id_notificacion]);
    }

    public function test_envio_manual_respeta_los_roles(): void
    {
        $nuevo = Usuario::create(['nombre_completo' => 'Paciente nuevo', 'correo' => 'nuevo@test.com', 'rol' => 'paciente']);
        $cuerpo = ['titulo' => 'Aviso', 'mensaje' => 'Trae tus estudios', 'id_usuario' => $nuevo->id_usuario];

        $this->como('paciente');
        $this->postJson('/api/notificaciones/enviar', $cuerpo)->assertForbidden();

        // El médico solo puede escribirle a pacientes con citas con él.
        $medico = $this->como('medico');
        $this->postJson('/api/notificaciones/enviar', $cuerpo)->assertForbidden();

        Cita::create([
            'id_usuario' => $nuevo->id_usuario,
            'id_medico' => $medico->medico->id_medico,
            'id_estado' => EstadoCita::where('nombre_estado', 'Pendiente')->value('id_estado'),
            'fecha_hora' => now()->addDays(3),
        ]);
        $this->postJson('/api/notificaciones/enviar', $cuerpo)->assertOk()->assertJsonPath('data.enviadas', 1);
        $this->assertDatabaseHas('notificaciones', ['id_usuario' => $nuevo->id_usuario, 'tipo' => 'aviso']);

        $this->como('administrador');
        $this->postJson('/api/notificaciones/enviar', ['titulo' => 'Mantenimiento', 'mensaje' => 'Esta noche', 'grupo' => 'pacientes'])
            ->assertOk();
        $this->postJson('/api/notificaciones/enviar', ['titulo' => 'Sin destino', 'mensaje' => 'x'])->assertUnprocessable();
    }

    public function test_recordatorios_se_envian_una_sola_vez(): void
    {
        $paciente = Usuario::where('rol', 'paciente')->firstOrFail();
        $cita = Cita::create([
            'id_usuario' => $paciente->id_usuario,
            'id_medico' => Medico::whereNotNull('id_usuario')->firstOrFail()->id_medico,
            'id_estado' => EstadoCita::where('nombre_estado', 'Confirmada')->value('id_estado'),
            'fecha_hora' => now()->addHours(5),
        ]);
        $cita->forceFill(['created_at' => now()->subDay()])->save();

        $this->artisan('citas:recordatorios')->assertSuccessful();
        $primeros = Notificacion::where('tipo', 'recordatorio_cita')->count();
        $this->assertGreaterThanOrEqual(1, $primeros);

        $this->artisan('citas:recordatorios')->assertSuccessful();
        $this->assertSame($primeros, Notificacion::where('tipo', 'recordatorio_cita')->count());
    }
}