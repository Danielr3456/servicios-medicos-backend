<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TipoRegistro extends Model
{
    protected $table = 'tipos_registro';

    protected $primaryKey = 'id_tipo_registro';

    protected $fillable = [
        'nombre_tipo',
    ];

    public function registros(): HasMany
    {
        return $this->hasMany(HistorialMedico::class, 'id_tipo_registro');
    }
}
