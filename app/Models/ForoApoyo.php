<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ForoApoyo extends Model
{
    protected $table = 'foro_apoyos';

    protected $primaryKey = 'id_apoyo';

    protected $fillable = [
        'id_publicacion',
        'id_usuario',
    ];

    public function publicacion(): BelongsTo
    {
        return $this->belongsTo(ForoSalud::class, 'id_publicacion');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_usuario');
    }
}
