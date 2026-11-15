<?php

namespace Tests\Feature;

use App\Models\ForoSalud;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ForoSaludTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['firebase.require_auth' => false]);
        $this->seed();
    }

    private function como(Usuario|string $quien): Usuario
    {
        $usuario = $quien instanceof Usuario ? $quien : Usuario::where('rol', $quien)->firstOrFail();
        $uid = 'prueba-'.$usuario->id_usuario;
        $usuario->update(['firebase_uid' => $uid]);
        $verificador = \Mockery::mock(\App\Services\FirebaseTokenVerifier::class);
        $verificador->shouldReceive('verify')->andReturn(['sub' => $uid]);
        $this->app->instance(\App\Services\FirebaseTokenVerifier::class, $verificador);
        $this->withToken('firebase-de-prueba');

        return $usuario;
    }

    private function otraPaciente(): Usuario
    {
        return Usuario::create([
            'nombre_completo' => 'Otra Paciente',
            'correo' => 'otra@salud.test',
            'contrasena' => 'secreto123',
            'rol' => 'paciente',
        ]);
    }

    public function test_publica_y_lista_con_busqueda_y_contadores(): void
    {
        $this->como('paciente');

        $this->postJson('/api/foro', ['titulo' => '', 'contenido' => 'x'])->assertUnprocessable();

        $this->postJson('/api/foro', ['titulo' => 'Migraña frecuente', 'contenido' => 'Cómo lo manejan?'])
            ->assertCreated()
            ->assertJsonPath('data.comentarios_count', 0)
            ->assertJsonPath('data.apoyos_count', 0)
            ->assertJsonPath('data.apoyado_por_mi', false);

        $this->getJson('/api/foro?q=Migra')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.titulo', 'Migraña frecuente');

        $propias = ForoSalud::where('id_usuario', Usuario::where('rol', 'paciente')->firstOrFail()->id_usuario)->count();
        $this->getJson('/api/foro?mias=1')->assertOk()->assertJsonCount($propias, 'data');
    }

    public function test_comentar_incrementa_contador_y_avisa_al_autor(): void
    {
        $autor = $this->como('paciente');
        $publicacion = ForoSalud::create([
            'id_usuario' => $autor->id_usuario, 'titulo' => 'Dudas', 'contenido' => 'Hola', 'fecha_publicacion' => now(),
        ]);

        $otra = $this->otraPaciente();
        $this->como($otra);

        $this->postJson("/api/foro/{$publicacion->id_publicacion}/comentarios", ['contenido' => ''])->assertUnprocessable();
        $this->postJson("/api/foro/{$publicacion->id_publicacion}/comentarios", ['contenido' => 'Mucho ánimo'])
            ->assertCreated()
            ->assertJsonPath('data.usuario.nombre_completo', 'Otra Paciente');

        $this->assertDatabaseHas('notificaciones', [
            'id_usuario' => $autor->id_usuario, 'tipo' => 'foro', 'leida' => false,
        ]);

        $this->getJson("/api/foro/{$publicacion->id_publicacion}/comentarios")
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->getJson("/api/foro/{$publicacion->id_publicacion}")
            ->assertOk()
            ->assertJsonPath('data.comentarios_count', 1);
    }

    public function test_comentar_en_tu_propia_publicacion_no_genera_aviso(): void
    {
        $autor = $this->como('paciente');
        $publicacion = ForoSalud::create([
            'id_usuario' => $autor->id_usuario, 'titulo' => 'Dudas', 'contenido' => 'Hola', 'fecha_publicacion' => now(),
        ]);

        $this->postJson("/api/foro/{$publicacion->id_publicacion}/comentarios", ['contenido' => 'Actualización'])->assertCreated();

        $this->assertDatabaseMissing('notificaciones', ['id_usuario' => $autor->id_usuario, 'tipo' => 'foro']);
    }

    public function test_apoyo_se_alterna_y_no_se_duplica(): void
    {
        $autor = $this->como('paciente');
        $publicacion = ForoSalud::create([
            'id_usuario' => $autor->id_usuario, 'titulo' => 'Dudas', 'contenido' => 'Hola', 'fecha_publicacion' => now(),
        ]);
        $url = "/api/foro/{$publicacion->id_publicacion}/apoyo";

        $this->postJson($url)->assertOk()->assertJsonPath('data.apoyado_por_mi', true)->assertJsonPath('data.apoyos_count', 1);
        $this->getJson('/api/foro')->assertJsonPath('data.0.apoyado_por_mi', true);

        $this->postJson($url)->assertOk()->assertJsonPath('data.apoyado_por_mi', false)->assertJsonPath('data.apoyos_count', 0);
        $this->assertDatabaseCount('foro_apoyos', 0);
    }

    public function test_solo_autor_o_admin_pueden_borrar(): void
    {
        $autor = $this->como('paciente');
        $publicacion = ForoSalud::create([
            'id_usuario' => $autor->id_usuario, 'titulo' => 'Dudas', 'contenido' => 'Hola', 'fecha_publicacion' => now(),
        ]);
        $comentario = $publicacion->comentarios()->create(['id_usuario' => $autor->id_usuario, 'contenido' => 'Nota']);

        $this->como($this->otraPaciente());
        $this->deleteJson("/api/foro/comentarios/{$comentario->id_comentario}")->assertForbidden();
        $this->putJson("/api/foro/{$publicacion->id_publicacion}", ['titulo' => 'Hack'])->assertForbidden();
        $this->deleteJson("/api/foro/{$publicacion->id_publicacion}")->assertForbidden();

        $this->como('administrador');
        $this->deleteJson("/api/foro/comentarios/{$comentario->id_comentario}")->assertOk();
        $this->deleteJson("/api/foro/{$publicacion->id_publicacion}")->assertOk();

        $this->assertDatabaseMissing('foro_salud', ['id_publicacion' => $publicacion->id_publicacion]);
    }
}
