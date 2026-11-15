<?php

namespace App\Services;

use App\Models\Cita;
use App\Models\DispositivoPush;
use App\Models\EstadoCita;
use App\Models\Notificacion;
use App\Models\Receta;
use App\Models\Usuario;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class NotificacionService
{
    private const EXPO_URL = 'https://exp.host/--/api/v2/push/send';

    private const LOTE_EXPO = 100;

    public function enviar(
        Usuario|int|null $destino,
        string $tipo,
        string $titulo,
        string $mensaje,
        array $datos = [],
        ?string $clave = null,
    ): ?Notificacion {
        $id = $destino instanceof Usuario ? $destino->id_usuario : $destino;

        if (! $id) {
            return null;
        }

        return $this->enviarAVarios([$id], $tipo, $titulo, $mensaje, $datos, $clave)[0] ?? null;
    }

    /**
     *
     * @param  iterable<int>  $ids
     * @return array<int, Notificacion>
     */
    public function enviarAVarios(
        iterable $ids,
        string $tipo,
        string $titulo,
        string $mensaje,
        array $datos = [],
        ?string $clave = null,
    ): array {
        $creadas = [];

        try {
            foreach (collect($ids)->filter()->unique() as $idUsuario) {
                $creadas[] = Notificacion::create([
                    'id_usuario' => $idUsuario,
                    'tipo' => $tipo,
                    'titulo' => $titulo,
                    'mensaje' => $mensaje,
                    'datos' => $datos ?: null,
                    'clave' => $clave,
                    'leida' => false,
                ]);
            }

            $this->empujar($creadas);
        } catch (Throwable $e) {
            logger()->warning('No se pudo enviar la notificación.', ['motivo' => $e->getMessage()]);
        }

        return $creadas;
    }

    /** Avisa a paciente y médico de un cambio en una cita, sin avisar a quien hizo el cambio. */
    public function avisarCita(Cita $cita, ?Usuario $actor, string $evento): void
    {
        try {
            $cita->loadMissing(['usuario', 'medico.usuario', 'estado']);

            $paciente = $cita->usuario;
            $medico = $cita->medico;
            $fecha = $cita->fecha_hora->format('d/m/Y h:i A');
            $estado = $cita->estado?->nombre_estado ?? 'Actualizada';
            $datos = ['id_cita' => $cita->id_cita];

            [$tipo, $titulo, $paraPaciente, $paraMedico] = match ($evento) {
                'creada' => [
                    'cita_creada',
                    'Cita agendada',
                    "Tu cita con {$medico?->nombre_completo} quedó para el {$fecha}.",
                    "{$paciente?->nombre_completo} agendó una cita para el {$fecha}.",
                ],
                'reprogramada' => [
                    'cita_reprogramada',
                    'Cita reprogramada',
                    "Tu cita con {$medico?->nombre_completo} ahora es el {$fecha}.",
                    "La cita de {$paciente?->nombre_completo} ahora es el {$fecha}.",
                ],
                default => [
                    'cita_estado',
                    'Cita '.Str::lower($estado),
                    "Tu cita con {$medico?->nombre_completo} del {$fecha} cambió a: {$estado}.",
                    "La cita de {$paciente?->nombre_completo} del {$fecha} cambió a: {$estado}.",
                ],
            };

            if ($paciente && (int) $paciente->id_usuario !== (int) $actor?->id_usuario) {
                $this->enviar($paciente, $tipo, $titulo, $paraPaciente, $datos);
            }

            $usuarioMedico = $medico?->usuario;

            if ($usuarioMedico && (int) $usuarioMedico->id_usuario !== (int) $actor?->id_usuario) {
                $this->enviar($usuarioMedico, $tipo, $titulo, $paraMedico, $datos);
            }
        } catch (Throwable $e) {
            logger()->warning('No se pudo avisar de la cita.', ['motivo' => $e->getMessage()]);
        }
    }

    /** Avisa al paciente de que su médico emitió una receta. */
    public function avisarReceta(Receta $receta, ?Usuario $actor): void
    {
        try {
            $receta->loadMissing('cita.medico');

            if ((int) $receta->id_usuario === (int) $actor?->id_usuario) {
                return;
            }

            $this->enviar(
                $receta->id_usuario,
                'receta',
                'Nueva receta',
                "{$receta->cita?->medico?->nombre_completo} emitió una receta para tu cita.",
                ['id_receta' => $receta->id_receta, 'id_cita' => $receta->id_cita],
            );
        } catch (Throwable $e) {
            logger()->warning('No se pudo avisar de la receta.', ['motivo' => $e->getMessage()]);
        }
    }

    public function enviarRecordatorios(): int
    {
        $canceladas = EstadoCita::whereIn('nombre_estado', ['Cancelada', 'Completada'])->pluck('id_estado');

        $citas = Cita::with(['usuario', 'medico.usuario'])
            ->whereNotIn('id_estado', $canceladas)
            ->whereBetween('fecha_hora', [now(), now()->addDay()])

            ->where('created_at', '<=', now()->subHour())
            ->get();

        $enviados = 0;

        foreach ($citas as $cita) {
            $fecha = $cita->fecha_hora->format('d/m/Y h:i A');
            $datos = ['id_cita' => $cita->id_cita];

            $destinos = [
                [$cita->usuario, "Tienes una cita con {$cita->medico?->nombre_completo} el {$fecha}."],
                [$cita->medico?->usuario, "Tienes una cita con {$cita->usuario?->nombre_completo} el {$fecha}."],
            ];

            foreach ($destinos as [$usuario, $mensaje]) {
                if (! $usuario) {
                    continue;
                }

                $clave = "recordatorio:{$cita->id_cita}:{$usuario->id_usuario}";

                if (Notificacion::where('clave', $clave)->exists()) {
                    continue;
                }

                if ($this->enviar($usuario, 'recordatorio_cita', 'Recordatorio de cita', $mensaje, $datos, $clave)) {
                    $enviados++;
                }
            }
        }

        return $enviados;
    }

    /**
     *
     * @param  array<int, Notificacion>  $notificaciones
     */
    private function empujar(array $notificaciones): void
    {
        if (! $notificaciones) {
            return;
        }

        $tokens = DispositivoPush::whereIn('id_usuario', collect($notificaciones)->pluck('id_usuario'))
            ->get()
            ->groupBy('id_usuario');

        $mensajes = [];

        foreach ($notificaciones as $notificacion) {
            foreach ($tokens->get($notificacion->id_usuario, []) as $dispositivo) {
                $mensajes[] = [
                    'to' => $dispositivo->token,
                    'title' => $notificacion->titulo,
                    'body' => $notificacion->mensaje,
                    'sound' => 'default',
                    'channelId' => 'default',
                    'data' => ($notificacion->datos ?? []) + [
                        'id_notificacion' => $notificacion->id_notificacion,
                        'tipo' => $notificacion->tipo,
                    ],
                ];
            }
        }

        foreach (array_chunk($mensajes, self::LOTE_EXPO) as $lote) {
            $this->enviarLote($lote);
        }
    }

    private function enviarLote(array $lote): void
    {
        // Ejecuta el envío a Expo DESPUÉS de que Laravel haya respondido 201 Created al teléfono
        dispatch(function () use ($lote) {
            try {
                $peticion = Http::timeout(4)->acceptJson()->asJson();

                if ($token = config('services.expo.access_token')) {
                    $peticion = $peticion->withToken($token);
                }

                $respuesta = $peticion->post(self::EXPO_URL, $lote);

                if (! $respuesta->successful()) {
                    logger()->warning('Expo rechazó el envío de push.', ['estado' => $respuesta->status()]);
                    return;
                }

                foreach ((array) $respuesta->json('data') as $i => $ticket) {
                    if (($ticket['status'] ?? '') === 'error' && ($ticket['details']['error'] ?? '') === 'DeviceNotRegistered') {
                        DispositivoPush::where('token', $lote[$i]['to'] ?? '')->delete();
                    }
                }
            } catch (Throwable $e) {
                logger()->warning('Error en envío push diferido.', ['motivo' => $e->getMessage()]);
            }
        })->afterResponse();
    }
}