<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class CentroMedico extends Model
{
    protected $table = 'centros_medicos';

    protected $primaryKey = 'id_centro';

    protected $fillable = [
        'nombre_centro',
        'direccion',
        'latitud',
        'longitud',
        'telefono_contacto',
    ];

    protected function casts(): array
    {
        return [
            'latitud' => 'float',
            'longitud' => 'float',
        ];
    }

    public function medicos(): BelongsToMany
    {
        return $this->belongsToMany(Medico::class, 'medico_centro', 'id_centro', 'id_medico')
            ->withPivot('id_asignacion', 'horario_atencion')
            ->withTimestamps();
    }
}
