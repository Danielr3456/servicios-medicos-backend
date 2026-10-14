<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Receta extends Model
{
    protected $table = 'recetas';

    protected $primaryKey = 'id_receta';

    protected $fillable = [
        'id_cita',
        'id_usuario',
        'indicaciones_generales',
        'fecha_emision',
    ];

    protected function casts(): array
    {
        return [
            'fecha_emision' => 'date',
        ];
    }

    public function cita(): BelongsTo
    {
        return $this->belongsTo(Cita::class, 'id_cita');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_usuario');
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(DetalleReceta::class, 'id_receta');
    }

    public function medicamentos(): BelongsToMany
    {
        return $this->belongsToMany(Medicamento::class, 'detalle_receta', 'id_receta', 'id_medicamento')
            ->withPivot('id_detalle', 'dosis', 'frecuencia', 'duracion')
            ->withTimestamps();
    }
}
