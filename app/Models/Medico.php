<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Medico extends Model
{
    protected $table = 'medicos';

    protected $primaryKey = 'id_medico';

    protected $fillable = [
        'id_usuario',
        'nombre_completo',
        'id_especialidad',
        'idioma',
        'disponibilidad',
    ];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_usuario');
    }

    public function especialidad(): BelongsTo
    {
        return $this->belongsTo(Especialidad::class, 'id_especialidad');
    }

    public function centros(): BelongsToMany
    {
        return $this->belongsToMany(CentroMedico::class, 'medico_centro', 'id_medico', 'id_centro')
            ->withPivot('id_asignacion', 'horario_atencion')
            ->withTimestamps();
    }

    public function citas(): HasMany
    {
        return $this->hasMany(Cita::class, 'id_medico');
    }

    public function conversaciones(): HasMany
    {
        return $this->hasMany(Conversacion::class, 'id_medico');
    }
}
