<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\{Usuario,Cita,Receta,HistorialMedico,Medico};
use App\Services\FirebaseTokenVerifier;
use Database\Seeders\DemostracionMovilSeeder;
class DemostracionMovilTest extends TestCase {
 use RefreshDatabase;
 private function como(Usuario $u): void {
  $uid='demo-'.$u->id_usuario; $u->update(['firebase_uid'=>$uid]);
  $v=\Mockery::mock(FirebaseTokenVerifier::class);$v->shouldReceive('verify')->andReturn(['sub'=>$uid]);$this->app->instance(FirebaseTokenVerifier::class,$v);$this->withToken('demo-firebase');
 }
 public function test_datos_repetibles_y_recetas_visibles_solo_para_su_paciente(): void {
  $this->seed();$u=Usuario::where('rol','paciente')->first();$this->como($u);
  $this->seed(DemostracionMovilSeeder::class);
  $conteos=[Cita::count(),Receta::count(),HistorialMedico::count()];
  $this->seed(DemostracionMovilSeeder::class);
  $this->assertSame($conteos,[Cita::count(),Receta::count(),HistorialMedico::count()]);
  $this->assertSame(5,Cita::where('id_usuario',$u->id_usuario)->whereIn('motivo_consulta',['Dolor de cabeza','Estornudos y congestión nasal','Revisión programada','Evaluación preventiva','Consulta reprogramada'])->count());
  $r=Receta::whereHas('cita',fn($q)=>$q->whereIn('motivo_consulta',['Dolor de cabeza','Estornudos y congestión nasal','Revisión programada','Evaluación preventiva','Consulta reprogramada']))->where('id_usuario',$u->id_usuario)->firstOrFail();
  $this->getJson('/api/recetas/'.$r->id_receta)->assertOk()->assertJsonCount(1,'data.detalles');
  $this->assertNotNull($r->detalles->first()->medicamento);
  $this->assertStringNotContainsString('ficticio', $r->indicaciones_generales);
  $this->getJson('/api/estadisticas/resumen')->assertOk();
  $otro=Usuario::create(['nombre_completo'=>'Otro','correo'=>'otro-demo@test.com','rol'=>'paciente']);$this->como($otro);
  $this->getJson('/api/recetas/'.$r->id_receta)->assertForbidden();
 }
 public function test_paciente_y_medico_ajeno_no_pueden_escribir_historial(): void {
  $this->seed();$c=Cita::firstOrFail();$this->como(Usuario::where('rol','paciente')->first());
  $this->postJson('/api/historial-medico',['id_cita'=>$c->id_cita,'diagnostico'=>'Prueba'])->assertForbidden();
  $medico=Usuario::where('rol','medico')->first();$this->como($medico);
  $otro=Medico::whereNull('id_usuario')->first();$c->update(['id_medico'=>$otro->id_medico]);
  $this->postJson('/api/historial-medico',['id_cita'=>$c->id_cita,'diagnostico'=>'Prueba'])->assertForbidden();
  $c->update(['id_medico'=>$medico->medico->id_medico]);
  $this->postJson('/api/historial-medico',['id_cita'=>$c->id_cita,'diagnostico'=>'Prueba'])->assertCreated();
 }
}
