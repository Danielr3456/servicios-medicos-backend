<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Cita extends Model
{
    protected $table = 'citas';

    protected $primaryKey = 'id_cita';

    protected $fillable = [
        'id_usuario',
        'id_medico',
        'id_estado',
        'fecha_hora',
        'motivo_consulta',
    ];

    protected function casts(): array
    {
        return [
            'fecha_hora' => 'datetime',
        ];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_usuario');
    }

    public function medico(): BelongsTo
    {
        return $this->belongsTo(Medico::class, 'id_medico');
    }

    public function estado(): BelongsTo
    {
        return $this->belongsTo(EstadoCita::class, 'id_estado');
    }

    public function historial(): HasMany
    {
        return $this->hasMany(HistorialMedico::class, 'id_cita');
    }

    public function receta(): HasOne
    {
        return $this->hasOne(Receta::class, 'id_cita');
    }
}
