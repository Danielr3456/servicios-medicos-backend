<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DispositivoPush extends Model
{
    protected $table = 'dispositivos_push';

    protected $primaryKey = 'id_dispositivo';

    protected $fillable = [
        'id_usuario',
        'token',
        'plataforma',
    ];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_usuario');
    }
}