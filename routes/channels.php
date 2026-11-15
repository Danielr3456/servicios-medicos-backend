<?php

use App\Models\Conversacion;
use Illuminate\Support\Facades\Broadcast;

// Solo el paciente de la conversación o el médico asignado pueden escucharla.
Broadcast::channel('conversacion.{id}', function ($user, $id) {
    $c = Conversacion::find($id);

    return $c && (
        (int) $user->id_usuario === (int) $c->id_usuario
        || ($user->rol === 'medico' && $user->medico && (int) $user->medico->id_medico === (int) $c->id_medico)
    );
});