<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Conversacion extends Model
{
    protected $table = 'conversaciones';

    protected $primaryKey = 'id_conversacion';

    protected $fillable = [
        'id_usuario',
        'id_medico',
        'fecha_creacion',
        'activa',
    ];

    protected function casts(): array
    {
        return [
            'fecha_creacion' => 'datetime',
            'activa' => 'boolean',
        ];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_usuario');
    }

    public function medico(): BelongsTo
    {
        return $this->belongsTo(Medico::class, 'id_medico');
    }

    public function mensajes(): HasMany
    {
        return $this->hasMany(MensajeChat::class, 'id_conversacion');
    }

    public function ultimoMensaje(): HasOne
    {
        return $this->hasOne(MensajeChat::class, 'id_conversacion')->latestOfMany('id_mensaje');
    }
}