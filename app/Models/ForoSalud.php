<?php

namespace App\Models;

use App\Models\ForoApoyo;
use App\Models\ForoComentario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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
            // Lo calcula withExists()/loadExists() en el controlador.
            'apoyado_por_mi' => 'boolean',
        ];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_usuario');
    }

    public function comentarios(): HasMany
    {
        return $this->hasMany(ForoComentario::class, 'id_publicacion');
    }

    public function apoyos(): HasMany
    {
        return $this->hasMany(ForoApoyo::class, 'id_publicacion');
    }
}
