<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MensajeChat extends Model
{
    protected $table = 'mensajes_chat';

    protected $primaryKey = 'id_mensaje';

    protected $fillable = [
        'id_conversacion',
        'enviado_por',
        'contenido',
        'fecha_envio',
        'leido',
    ];

    protected function casts(): array
    {
        return [
            'fecha_envio' => 'datetime',
            'leido' => 'boolean',
        ];
    }

    public function conversacion(): BelongsTo
    {
        return $this->belongsTo(Conversacion::class, 'id_conversacion');
    }
}
