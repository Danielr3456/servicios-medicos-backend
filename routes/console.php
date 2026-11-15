<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('usuarios:administrador {correo}', function () {
    $user = \App\Models\Usuario::where('correo', $this->argument('correo'))->first();
    if (! $user || ! $user->firebase_uid) {
        $this->error('Primero registra esta cuenta e inicia sesión con Firebase contra esta API.');
        return 1;
    }
    $user->update(['rol' => 'administrador']);
    $this->info('Rol administrador asignado a '.$user->correo);
    return 0;
})->purpose('Asignar acceso web a una cuenta ya registrada con Firebase');

Artisan::command('usuarios:crear-admin', function () {
    $correo = trim((string) $this->ask('Correo electrónico'));
    $nombre = trim((string) $this->ask('Nombre completo'));
    $password = $this->secret('Contraseña de Firebase (no se muestra al escribir)');
    if (! filter_var($correo, FILTER_VALIDATE_EMAIL) || $nombre === '' || mb_strlen($nombre) > 150 || ! is_string($password) || strlen($password) < 6) {
        $this->error('Revisa correo, nombre y contraseña (mínimo 6 caracteres).');
        return 1;
    }
    $key = config('firebase.web_api_key');
    if (! $key) {
        $this->error('Falta FIREBASE_WEB_API_KEY en backend/.env.');
        return 1;
    }
    $firebaseCreated = false;
    try {
        $client = \Illuminate\Support\Facades\Http::connectTimeout(5)->timeout(15);
        $body = ['email' => $correo, 'password' => $password, 'returnSecureToken' => true];
        $response = $client->post('https://identitytoolkit.googleapis.com/v1/accounts:signUp?key='.$key, $body);
        $firebaseCreated = $response->successful();
        if ($response->json('error.message') === 'EMAIL_EXISTS') {
            $response = $client->post('https://identitytoolkit.googleapis.com/v1/accounts:signInWithPassword?key='.$key, $body);
        }
        unset($password, $body);
        if (! $response->successful() || ! $response->json('idToken')) {
            $this->error('Firebase no aceptó la cuenta. Si ya existe, usa su contraseña actual; revisa también los requisitos de contraseña de Firebase.');
            return 1;
        }
        $claims = app(\App\Services\FirebaseTokenVerifier::class)->verify($response->json('idToken'));
        if (($claims['email'] ?? null) !== $correo) {
            throw new \RuntimeException('La identidad no coincide.');
        }
        $uid = $claims['sub'];
        \Illuminate\Support\Facades\DB::transaction(function () use ($uid, $correo, $nombre) {
            $user = \App\Models\Usuario::where('firebase_uid', $uid)->first();
            if (! $user) {
                $user = \App\Models\Usuario::where('correo', $correo)->first();
                if ($user && $user->firebase_uid && $user->firebase_uid !== $uid) {
                    throw new \RuntimeException('Ese correo ya está vinculado a otra identidad.');
                }
            }
            $user ??= new \App\Models\Usuario;
            $user->fill(['firebase_uid' => $uid, 'correo' => $correo, 'nombre_completo' => $nombre, 'rol' => 'administrador'])->save();
        });
        $this->info('Cuenta administrativa lista. Ya puedes ingresar a Salud Cerca y Postman con ese correo y contraseña.');
        return 0;
    } catch (\Throwable) {
        $this->error($firebaseCreated
            ? 'La cuenta se creó en Firebase, pero no se pudo preparar MySQL. Revisa la conexión y repite el comando con el mismo correo y contraseña.'
            : 'No se pudo completar. Revisa Firebase, MySQL y la conexión; puedes repetir el comando con las mismas credenciales.');
        return 1;
    }
})->purpose('Crear o vincular una cuenta Firebase y habilitarla para la administración web');

Artisan::command('citas:semilla {correo?}', function () {
    $seeder = app(\Database\Seeders\HistorialCitasSeeder::class);
    try {
        if ($correo = $this->argument('correo')) {
            $user = \App\Models\Usuario::where('correo', $correo)->first();
            if (! $user) {
                $this->error('Primero inicia sesión en la app para crear tu perfil local.');
                return 1;
            }
            $count = $seeder->seedForUser($user);
            $this->info($count.' citas de semilla listas para '.$user->nombre_completo.'.');
        } else {
            $seeder->run();
            $this->info('Perfiles de ejemplo de Omar, Enrique, Cristina y Helen con 12 citas cada uno. No se crearon cuentas en Firebase.');
        }
        return 0;
    } catch (\RuntimeException $error) {
        $this->error($error->getMessage());
        return 1;
    }
})->purpose('Cargar citas de semilla del equipo o de una cuenta registrada sin borrar datos');

Artisan::command('citas:recordatorios', function () {
    $enviados = app(\App\Services\NotificacionService::class)->enviarRecordatorios();
    $this->info($enviados.' recordatorios de cita enviados.');
})->purpose('Avisa a pacientes y médicos de las citas de las próximas 24 horas');

Schedule::command('citas:recordatorios')->everyFifteenMinutes()->withoutOverlapping();
