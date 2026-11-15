<?php

namespace App\Http\Controllers\Api;

use App\Models\Conversacion;
use App\Models\MensajeChat;
use App\Services\NotificacionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ChatController extends ApiController
{
    public function __construct(private NotificacionService $notificaciones) {}

    public function conversaciones(Request $request): JsonResponse
    {
        $user = $request->user();

        $remitente = $this->remitente($request);

        $conversaciones = Conversacion::with(['medico.especialidad', 'usuario:id_usuario,nombre_completo', 'ultimoMensaje'])
            ->withCount(['mensajes as no_leidos' => fn ($q) => $q->where('leido', false)->where('enviado_por', '!=', $remitente)])
            ->when($user->rol === 'medico', fn ($q) => $q->where('id_medico', $user->medico?->id_medico))
            ->when($user->rol !== 'medico', fn ($q) => $q->where('id_usuario', $user->id_usuario))
            ->get()
            ->sortByDesc(fn ($c) => $c->ultimoMensaje?->fecha_envio ?? $c->fecha_creacion)
            ->values();

        return $this->ok($conversaciones);
    }

    public function iniciar(Request $request): JsonResponse
    {
        if ($request->user()->rol === 'medico') {
            return $this->fail('Los médicos responden desde sus conversaciones.', 403);
        }

        $data = $request->validate(['id_medico' => 'required|integer|exists:medicos,id_medico']);

        $conversacion = Conversacion::firstOrCreate(
            ['id_usuario' => $request->user()->id_usuario, 'id_medico' => $data['id_medico']],
            ['fecha_creacion' => now(), 'activa' => true]
        );

        return $this->created($conversacion->load('medico'), 'Conversacion lista');
    }

    public function mensajes(Request $request, Conversacion $conversacion): JsonResponse
    {
        if (! $this->participa($request, $conversacion)) {
            return $this->fail('No autorizado', 403);
        }

        // Marca como leidos los mensajes enviados por la otra parte.
        $conversacion->mensajes()
            ->where('enviado_por', '!=', $this->remitente($request))
            ->where('leido', false)
            ->update(['leido' => true]);

        // ?despues=<id_mensaje> devuelve solo los mensajes nuevos (para consultar en tiempo real).
        return $this->ok($conversacion->mensajes()
            ->when($request->integer('despues'), fn ($q, $v) => $q->where('id_mensaje', '>', $v))
            ->orderBy('id_mensaje')
            ->get());
    }

    public function enviar(Request $request, Conversacion $conversacion): JsonResponse
    {
        if (! $this->participa($request, $conversacion)) {
            return $this->fail('No autorizado', 403);
        }

        if (! $conversacion->activa) {
            return $this->fail('La conversacion esta cerrada', 409);
        }

        $data = $request->validate(['contenido' => 'required|string|max:2000']);

        $mensaje = MensajeChat::create([
            'id_conversacion' => $conversacion->id_conversacion,
            'enviado_por' => $this->remitente($request),
            'contenido' => $data['contenido'],
            'fecha_envio' => now(),
            'leido' => false,
        ]);

        // Tiempo real: Reverb lo envía por WebSocket a quienes tengan abierta la conversación.
        try {
            broadcast(new \App\Events\MensajeEnviado($mensaje));
        } catch (\Throwable $e) {
            logger()->warning('No se pudo emitir el mensaje por WebSocket.', ['motivo' => $e->getMessage()]);
        }

        $this->avisarMensaje($request, $conversacion, $mensaje);

        return $this->created($mensaje, 'Mensaje enviado');
    }

    /** Avisa a la otra parte de la conversación de que tiene un mensaje nuevo. */
    private function avisarMensaje(Request $request, Conversacion $conversacion, MensajeChat $mensaje): void
    {
        $user = $request->user();
        $conversacion->loadMissing('medico');

        // Si escribe el médico, avisa al paciente; si escribe el paciente, avisa al usuario del médico.
        $destino = $user->rol === 'medico'
            ? $conversacion->id_usuario
            : $conversacion->medico?->id_usuario;

        $this->notificaciones->enviar(
            $destino,
            'chat',
            'Mensaje de '.$user->nombre_completo,
            Str::limit($mensaje->contenido, 120),
            ['id_conversacion' => $conversacion->id_conversacion],
        );
    }

    private function remitente(Request $request): string
    {
        return $request->user()->rol === 'medico' ? 'medico' : 'usuario';
    }

    private function participa(Request $request, Conversacion $conversacion): bool
    {
        $user = $request->user();

        return (int) $user->id_usuario === (int) $conversacion->id_usuario
            || ($user->rol === 'medico' && $user->medico && (int) $user->medico->id_medico === (int) $conversacion->id_medico);
    }
}