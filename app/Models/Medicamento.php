<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Medicamento extends Model
{
    protected $table = 'medicamentos';

    protected $primaryKey = 'id_medicamento';

    protected $fillable = [
        'nombre_medicamento',
        'descripcion_basica',
    ];

    public function detalles(): HasMany
    {
        return $this->hasMany(DetalleReceta::class, 'id_medicamento');
    }
}
