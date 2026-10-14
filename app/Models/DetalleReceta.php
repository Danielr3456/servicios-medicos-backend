<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DetalleReceta extends Model
{
    protected $table = 'detalle_receta';

    protected $primaryKey = 'id_detalle';

    protected $fillable = [
        'id_receta',
        'id_medicamento',
        'dosis',
        'frecuencia',
        'duracion',
    ];

    public function receta(): BelongsTo
    {
        return $this->belongsTo(Receta::class, 'id_receta');
    }

    public function medicamento(): BelongsTo
    {
        return $this->belongsTo(Medicamento::class, 'id_medicamento');
    }
}
