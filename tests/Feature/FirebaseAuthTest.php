<?php

namespace Tests\Feature;

use App\Models\Usuario;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FirebaseAuthTest extends TestCase
{
    use RefreshDatabase;

    private $privateKey;

    protected function setUp(): void
    {
        parent::setUp();

        config(['firebase.project_id' => 'demo-proyecto', 'firebase.require_auth' => true]);
        Cache::flush();

        // Par de llaves propio que hace de "Google" en la prueba.
        $this->privateKey = openssl_pkey_new(['private_key_bits' => 2048] + $this->ssl());
        $csr = openssl_csr_new(['commonName' => 'test'], $this->privateKey, $this->ssl());
        $cert = openssl_csr_sign($csr, null, $this->privateKey, 1, $this->ssl());
        openssl_x509_export($cert, $pem);

        Http::fake([config('firebase.certs_url') => Http::response(['kid1' => $pem])]);
    }

    /** En Windows/XAMPP OpenSSL necesita indicarle su archivo de configuracion. */
    private function ssl(): array
    {
        foreach ([getenv('OPENSSL_CONF'), 'C:/xampp/php/extras/ssl/openssl.cnf', 'C:/xampp/apache/conf/openssl.cnf'] as $cfg) {
            if ($cfg && is_file($cfg)) {
                return ['config' => $cfg];
            }
        }

        return [];
    }

    private function token(array $override = []): string
    {
        $payload = array_merge([
            'iss' => 'https://securetoken.google.com/demo-proyecto',
            'aud' => 'demo-proyecto',
            'sub' => 'uid-123',
            'iat' => time() - 10,
            'exp' => time() + 3600,
            'email' => 'nuevo@correo.com',
            'email_verified' => true,
            'name' => 'Nuevo Paciente',
        ], $override);

        openssl_pkey_export($this->privateKey, $pem, null, $this->ssl());

        return JWT::encode($payload, $pem, 'RS256', 'kid1');
    }

    public function test_token_firebase_valido_crea_paciente_y_autentica(): void
    {
        $this->withToken($this->token())->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('data.correo', 'nuevo@correo.com')
            ->assertJsonPath('data.rol', 'paciente');

        $this->assertDatabaseHas('usuarios', ['firebase_uid' => 'uid-123']);
    }

    public function test_vincula_cuenta_existente_por_correo(): void
    {
        Usuario::create(['nombre_completo' => 'Ya Existe', 'correo' => 'nuevo@correo.com', 'contrasena' => 'x12345', 'rol' => 'administrador']);

        $this->withToken($this->token())->getJson('/api/auth/me')
            ->assertOk()->assertJsonPath('data.rol', 'administrador');

        $this->assertDatabaseCount('usuarios', 1);
    }

    public function test_rechaza_proyecto_distinto_y_token_vencido_y_sin_token(): void
    {
        $this->withToken($this->token(['aud' => 'otro', 'iss' => 'https://securetoken.google.com/otro']))
            ->getJson('/api/auth/me')->assertUnauthorized();

        $this->withToken($this->token(['exp' => time() - 100]))
            ->getJson('/api/auth/me')->assertUnauthorized();

        $this->getJson('/api/auth/me')->assertUnauthorized();
    }

    public function test_actualizar_perfil(): void
    {
        $this->withToken($this->token())->putJson('/api/auth/me', ['telefono' => '5551234567'])
            ->assertOk()->assertJsonPath('data.telefono', '5551234567');
    }

    public function test_modo_desarrollo_abre_la_api_y_usa_x_usuario_id(): void
    {
        config(['firebase.require_auth' => false]);
        $admin = Usuario::create(['nombre_completo' => 'Adm', 'correo' => 'a@a.com', 'rol' => 'administrador']);
        Usuario::create(['nombre_completo' => 'Pac', 'correo' => 'p@p.com', 'rol' => 'paciente']);

        $this->getJson('/api/auth/me')->assertOk()->assertJsonPath('data.rol', 'paciente');
        $this->withHeader('X-Usuario-Id', (string) $admin->id_usuario)->getJson('/api/auth/me')
            ->assertOk()->assertJsonPath('data.rol', 'administrador');
    }

    public function test_con_auth_obligatoria_sin_token_da_401(): void
    {
        Usuario::create(['nombre_completo' => 'Pac', 'correo' => 'p@p.com', 'rol' => 'paciente']);

        $this->getJson('/api/medicos')->assertUnauthorized();
    }
}
