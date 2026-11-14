<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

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
