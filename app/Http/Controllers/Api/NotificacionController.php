<?php

namespace App\Http\Controllers\Api;

use App\Models\Cita;
use App\Models\DispositivoPush;
use App\Models\Notificacion;
use App\Models\Usuario;
use App\Services\NotificacionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class NotificacionController extends ApiController
{
    public function __construct(private NotificacionService $notificaciones) {}

    /** Bandeja del usuario, la más reciente primero. Filtro opcional: no_leidas=1. */
    public function index(Request $request): JsonResponse
    {
        $request->validate(['per_page' => 'nullable|integer|min:1|max:100']);

        $lista = Notificacion::where('id_usuario', $request->user()->id_usuario)
            ->when($request->boolean('no_leidas'), fn ($q) => $q->where('leida', false))
            ->orderByDesc('id_notificacion')
            ->paginate($request->integer('per_page', 20));

        return $this->ok($lista);
    }

    /** Cantidad de notificaciones sin leer (para el globo de la pestaña). */
    public function contador(Request $request): JsonResponse
    {
        $total = Notificacion::where('id_usuario', $request->user()->id_usuario)
            ->where('leida', false)
            ->count();

        return $this->ok(['total' => $total]);
    }

    public function marcarLeida(Request $request, Notificacion $notificacion): JsonResponse
    {
        if ((int) $notificacion->id_usuario !== (int) $request->user()->id_usuario) {
            return $this->fail('No autorizado', 403);
        }

        $notificacion->update(['leida' => true]);

        return $this->ok($notificacion, 'Notificación leída');
    }

    public function marcarTodas(Request $request): JsonResponse
    {
        $total = Notificacion::where('id_usuario', $request->user()->id_usuario)
            ->where('leida', false)
            ->update(['leida' => true]);

        return $this->ok(['marcadas' => $total], 'Notificaciones leídas');
    }

    public function destroy(Request $request, Notificacion $notificacion): JsonResponse
    {
        if ((int) $notificacion->id_usuario !== (int) $request->user()->id_usuario) {
            return $this->fail('No autorizado', 403);
        }

        $notificacion->delete();

        return $this->ok(null, 'Notificación eliminada');
    }

    public function registrarDispositivo(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:255', 'regex:/^Expo(nent)?PushToken\[.+\]$/'],
            'plataforma' => 'nullable|string|in:ios,android,web',
        ]);

        DispositivoPush::updateOrCreate(
            ['token' => $data['token']],
            ['id_usuario' => $request->user()->id_usuario, 'plataforma' => $data['plataforma'] ?? null],
        );

        return $this->ok(null, 'Dispositivo registrado');
    }

    /** Se llama al cerrar sesión para que el teléfono deje de recibir avisos de esa cuenta. */
    public function eliminarDispositivo(Request $request): JsonResponse
    {
        $data = $request->validate(['token' => 'required|string|max:255']);

        DispositivoPush::where('token', $data['token'])
            ->where('id_usuario', $request->user()->id_usuario)
            ->delete();

        return $this->ok(null, 'Dispositivo eliminado');
    }

    
    public function destinatarios(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! in_array($user->rol, ['medico', 'administrador'], true)) {
            return $this->fail('Solo el personal médico y administrativo puede enviar avisos', 403);
        }

        $usuarios = Usuario::select('id_usuario', 'nombre_completo', 'rol')
            ->where('id_usuario', '!=', $user->id_usuario)
            ->when($user->rol === 'medico', fn ($q) => $q->whereIn(
                'id_usuario',
                Cita::where('id_medico', $user->medico?->id_medico)->select('id_usuario'),
            ))
            ->orderBy('nombre_completo')
            ->limit(500)
            ->get();

        return $this->ok($usuarios);
    }

    
    public function enviar(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! in_array($user->rol, ['medico', 'administrador'], true)) {
            return $this->fail('Solo el personal médico y administrativo puede enviar avisos', 403);
        }

        $data = $request->validate([
            'titulo' => 'required|string|max:150',
            'mensaje' => 'required|string|max:1000',
            'id_usuario' => 'nullable|integer|exists:usuarios,id_usuario',
            'grupo' => ['nullable', Rule::in(['pacientes', 'medicos', 'todos'])],
        ]);

        $idUsuario = $data['id_usuario'] ?? null;
        $grupo = $data['grupo'] ?? null;

        if (! $idUsuario && ! $grupo) {
            return $this->fail('Elige a quién enviar el aviso', 422);
        }

        if ($user->rol === 'medico') {
            if ($grupo || ! $idUsuario) {
                return $this->fail('Solo puedes enviar avisos a tus pacientes', 403);
            }

            $esPaciente = Cita::where('id_medico', $user->medico?->id_medico)
                ->where('id_usuario', $idUsuario)
                ->exists();

            if (! $esPaciente) {
                return $this->fail('Solo puedes enviar avisos a pacientes con citas contigo', 403);
            }
        }

        $ids = $idUsuario
            ? [$idUsuario]
            : Usuario::where('id_usuario', '!=', $user->id_usuario)
                ->when($grupo === 'pacientes', fn ($q) => $q->where('rol', 'paciente'))
                ->when($grupo === 'medicos', fn ($q) => $q->where('rol', 'medico'))
                ->pluck('id_usuario');

        $enviadas = $this->notificaciones->enviarAVarios(
            $ids,
            'aviso',
            $data['titulo'],
            $data['mensaje'],
            ['remitente' => $user->nombre_completo],
        );

        return $this->ok(['enviadas' => count($enviadas)], 'Aviso enviado');
    }
}