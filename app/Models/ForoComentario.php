<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ForoComentario extends Model
{
    protected $table = 'foro_comentarios';

    protected $primaryKey = 'id_comentario';

    protected $fillable = [
        'id_publicacion',
        'id_usuario',
        'contenido',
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
