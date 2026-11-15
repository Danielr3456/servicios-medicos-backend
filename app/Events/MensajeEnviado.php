<?php

namespace App\Events;

use App\Models\MensajeChat;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

class MensajeEnviado implements ShouldBroadcastNow
{
    public function __construct(public MensajeChat $mensaje) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('conversacion.'.$this->mensaje->id_conversacion)];
    }

    public function broadcastAs(): string
    {
        return 'mensaje';
    }

    public function broadcastWith(): array
    {
        return ['mensaje' => $this->mensaje->toArray()];
    }
}