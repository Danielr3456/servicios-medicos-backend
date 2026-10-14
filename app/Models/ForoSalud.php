<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ForoSalud extends Model
{
    protected $table = 'foro_salud';

    protected $primaryKey = 'id_publicacion';

    protected $fillable = [
        'id_usuario',
        'titulo',
        'contenido',
        'fecha_publicacion',
    ];

    protected function casts(): array
    {
        return [
            'fecha_publicacion' => 'datetime',
        ];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_usuario');
    }
}
