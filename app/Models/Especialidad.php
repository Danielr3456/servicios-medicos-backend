<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Especialidad extends Model
{
    protected $table = 'especialidades';

    protected $primaryKey = 'id_especialidad';

    protected $fillable = [
        'nombre_especialidad',
    ];

    public function medicos(): HasMany
    {
        return $this->hasMany(Medico::class, 'id_especialidad');
    }
}
