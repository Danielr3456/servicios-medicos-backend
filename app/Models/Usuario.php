<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;

class Usuario extends Authenticatable
{
    protected $hidden = ['contrasena'];

    protected $table = 'usuarios';

    protected $primaryKey = 'id_usuario';

    protected $fillable = [
        'nombre_completo',
        'correo',
        'contrasena',
        'telefono',
        'fecha_nacimiento',
        'rol',
        'firebase_uid',
        'registro_completo',
    ];

    protected function casts(): array
    {
        return [
            'fecha_nacimiento' => 'date',
            'contrasena' => 'hashed',
            'registro_completo' => 'boolean'
        ];
    }

    public function getAuthPasswordName(): string
    {
        return 'contrasena';
    }

    public function medico(): HasOne
    {
        return $this->hasOne(Medico::class, 'id_usuario');
    }

    public function citas(): HasMany
    {
        return $this->hasMany(Cita::class, 'id_usuario');
    }

    public function historial(): HasMany
    {
        return $this->hasMany(HistorialMedico::class, 'id_usuario');
    }

    public function recetas(): HasMany
    {
        return $this->hasMany(Receta::class, 'id_usuario');
    }

    public function conversaciones(): HasMany
    {
        return $this->hasMany(Conversacion::class, 'id_usuario');
    }

    public function publicaciones(): HasMany
    {
        return $this->hasMany(ForoSalud::class, 'id_usuario');
    }
}
