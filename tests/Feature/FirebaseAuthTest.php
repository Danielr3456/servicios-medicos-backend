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
            'auth_time' => time() - 20,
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

    public function test_tolera_desfase_pequeno_sin_aceptar_fechas_lejanas(): void
    {
        $this->withToken($this->token(['iat' => time() + 5, 'auth_time' => time() + 5]))
            ->getJson('/api/auth/me')->assertOk();
        $this->withToken($this->token(['iat' => time() + 120]))
            ->getJson('/api/auth/me')->assertUnauthorized();
        $this->withToken($this->token(['exp' => time() - 1]))
            ->getJson('/api/auth/me')->assertUnauthorized();
        $this->assertSame(0, JWT::$leeway);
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

    public function test_rechaza_tokens_sin_fechas_validas_o_uid_valido(): void
    {
        foreach ([
            ['exp' => null],
            ['iat' => null],
            ['iat' => time() + 3600],
            ['auth_time' => null],
            ['auth_time' => time() + 3600],
            ['sub' => ''],
            ['sub' => 123],
            ['sub' => str_repeat('x', 129)],
        ] as $claims) {
            $this->withToken($this->token($claims))->getJson('/api/auth/me')->assertUnauthorized();
        }

        $this->assertDatabaseCount('usuarios', 0);
    }

    public function test_correo_sin_verificar_no_vincula_cuenta_existente(): void
    {
        $user = Usuario::create(['nombre_completo' => 'Administrador', 'correo' => 'nuevo@correo.com', 'rol' => 'administrador']);

        $this->withToken($this->token(['email_verified' => false]))
            ->getJson('/api/auth/me')->assertUnauthorized();

        $this->assertNull($user->fresh()->firebase_uid);
        $this->assertDatabaseCount('usuarios', 1);
    }

    public function test_no_vincula_correo_que_ya_tiene_otro_uid(): void
    {
        $user = Usuario::create(['nombre_completo' => 'Existente', 'correo' => 'nuevo@correo.com', 'rol' => 'paciente', 'firebase_uid' => 'otro-uid']);

        $this->withToken($this->token())->getJson('/api/auth/me')->assertUnauthorized();

        $this->assertSame('otro-uid', $user->fresh()->firebase_uid);
        $this->assertDatabaseCount('usuarios', 1);
    }
}
