<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CatalogoController;
use App\Http\Controllers\Api\CentroMedicoController;
use App\Http\Controllers\Api\ChatController;
use App\Http\Controllers\Api\CitaController;
use App\Http\Controllers\Api\ForoSaludController;
use App\Http\Controllers\Api\HistorialMedicoController;
use App\Http\Controllers\Api\MedicoController;
use App\Http\Controllers\Api\RecetaController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\NotificacionController;
use App\Http\Controllers\Api\EstadisticasController;

// Todas las rutas llevan el prefijo /api (ej: http://localhost:8000/api/medicos)

// Autenticacion con Firebase Auth (ver App\Http\Middleware\AuthenticateApi).
// Header: Authorization: Bearer <ID token de Firebase>. Con FIREBASE_REQUIRE_AUTH=false la API queda abierta (dev).

Route::get('/registro/especialidades', [AuthController::class, 'especialidadesRegistro']);

Route::middleware('auth.api')->group(function () {
    Route::post('/auth/registro', [AuthController::class, 'completarRegistro']);
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::put('/auth/me', [AuthController::class, 'actualizarPerfil']);

    // Catalogos
    Route::get('/especialidades', [CatalogoController::class, 'especialidades']);
    Route::get('/estados-cita', [CatalogoController::class, 'estadosCita']);
    Route::get('/tipos-registro', [CatalogoController::class, 'tiposRegistro']);
    Route::get('/medicamentos', [CatalogoController::class, 'medicamentos']);

    // Medicos y centros medicos
    Route::get('/medicos', [MedicoController::class, 'index']);
    Route::get('/medicos/{medico}', [MedicoController::class, 'show']);
    Route::get('/centros-medicos', [CentroMedicoController::class, 'index']);
    Route::get('/centros-medicos/{centro}', [CentroMedicoController::class, 'show']);

    // Citas
    Route::get('/citas', [CitaController::class, 'index']);
    Route::post('/citas', [CitaController::class, 'store']);
    Route::get('/citas/{cita}', [CitaController::class, 'show']);
    Route::put('/citas/{cita}', [CitaController::class, 'update']);
    Route::patch('/citas/{cita}/estado', [CitaController::class, 'cambiarEstado']);
    Route::delete('/citas/{cita}', [CitaController::class, 'destroy']);
    Route::get('/usuarios/{idUsuario}/citas', [CitaController::class, 'porUsuario'])->whereNumber('idUsuario');

    // Historial medico y recetas
    Route::get('/historial-medico', [HistorialMedicoController::class, 'index']);
    Route::get('/historial-medico/{historial}', [HistorialMedicoController::class, 'show']);
    Route::get('/recetas', [RecetaController::class, 'index']);
    Route::post('/recetas', [RecetaController::class, 'store']);
    Route::get('/recetas/{receta}', [RecetaController::class, 'show']);
    Route::put('/recetas/{receta}', [RecetaController::class, 'update']);
    Route::delete('/recetas/{receta}', [RecetaController::class, 'destroy']);
    Route::get('estadisticas/resumen', [EstadisticasController::class, 'resumen']);
    Route::post('historial-medico', [EstadisticasController::class, 'registrarConsulta']);
    

    // Foro de salud
    Route::get('/foro', [ForoSaludController::class, 'index']);
    Route::post('/foro', [ForoSaludController::class, 'store']);
    Route::delete('/foro/comentarios/{comentario}', [ForoSaludController::class, 'eliminarComentario'])->whereNumber('comentario');
    Route::get('/foro/{publicacion}', [ForoSaludController::class, 'show'])->whereNumber('publicacion');
    Route::put('/foro/{publicacion}', [ForoSaludController::class, 'update'])->whereNumber('publicacion');
    Route::delete('/foro/{publicacion}', [ForoSaludController::class, 'destroy'])->whereNumber('publicacion');
    Route::get('/foro/{publicacion}/comentarios', [ForoSaludController::class, 'comentarios'])->whereNumber('publicacion');
    Route::post('/foro/{publicacion}/comentarios', [ForoSaludController::class, 'comentar'])->whereNumber('publicacion');
    Route::post('/foro/{publicacion}/apoyo', [ForoSaludController::class, 'apoyar'])->whereNumber('publicacion');

    // Notificaciones (bandeja, push y avisos manuales)
    Route::get('/notificaciones', [NotificacionController::class, 'index']);
    Route::get('/notificaciones/no-leidas', [NotificacionController::class, 'contador']);
    Route::get('/notificaciones/destinatarios', [NotificacionController::class, 'destinatarios']);
    Route::post('/notificaciones/enviar', [NotificacionController::class, 'enviar']);
    Route::post('/notificaciones/leer-todas', [NotificacionController::class, 'marcarTodas']);
    Route::post('/notificaciones/dispositivos', [NotificacionController::class, 'registrarDispositivo']);
    Route::post('/notificaciones/dispositivos/eliminar', [NotificacionController::class, 'eliminarDispositivo']);
    Route::patch('/notificaciones/{notificacion}/leida', [NotificacionController::class, 'marcarLeida']);
    Route::delete('/notificaciones/{notificacion}', [NotificacionController::class, 'destroy']);

    // Autoriza los canales privados de WebSocket con el token de Firebase.
    Route::post('/broadcasting/auth', function (Request $request) {
        require_once base_path('routes/channels.php');

        return Broadcast::auth($request);
    });

    // Chat paciente <-> medico
    Route::get('/conversaciones', [ChatController::class, 'conversaciones']);
    Route::post('/conversaciones', [ChatController::class, 'iniciar']);
    Route::get('/conversaciones/{conversacion}/mensajes', [ChatController::class, 'mensajes']);
    Route::post('/conversaciones/{conversacion}/mensajes', [ChatController::class, 'enviar']);
});


// Contrato administrativo adicional: no reemplaza las rutas usadas por la app movil.
Route::middleware(['auth.api', \App\Http\Middleware\RequireAdmin::class])->prefix('admin')->group(function () {
    Route::get('usuarios', [\App\Http\Controllers\Api\Admin\MantenimientoController::class, 'usuarios']);
    Route::get('resumen', [\App\Http\Controllers\Api\Admin\ReporteController::class, 'resumen']);
    Route::get('reportes/citas', [\App\Http\Controllers\Api\Admin\ReporteController::class, 'citas']);
    $controller = \App\Http\Controllers\Api\Admin\MantenimientoController::class;
    $recursos = 'especialidades|medicos|centros-medicos|asignaciones';
    Route::get('{recurso}', [$controller, 'index'])->where('recurso', $recursos);
    Route::post('{recurso}', [$controller, 'store'])->where('recurso', $recursos);
    Route::get('{recurso}/{id}', [$controller, 'show'])->where('recurso', $recursos)->whereNumber('id');
    Route::put('{recurso}/{id}', [$controller, 'update'])->where('recurso', $recursos)->whereNumber('id');
    Route::delete('{recurso}/{id}', [$controller, 'destroy'])->where('recurso', $recursos)->whereNumber('id');
});