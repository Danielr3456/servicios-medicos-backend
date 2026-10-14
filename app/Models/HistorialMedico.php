<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HistorialMedico extends Model
{
    protected $table = 'historial_medico';

    protected $primaryKey = 'id_registro';

    protected $fillable = [
        'id_usuario',
        'id_tipo_registro',
        'id_cita',
        'diagnostico',
        'observaciones',
        'fecha_registro',
        'archivo_adjunto',
    ];

    protected function casts(): array
    {
        return [
            'fecha_registro' => 'datetime',
        ];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_usuario');
    }

    public function tipo(): BelongsTo
    {
        return $this->belongsTo(TipoRegistro::class, 'id_tipo_registro');
    }

    public function cita(): BelongsTo
    {
        return $this->belongsTo(Cita::class, 'id_cita');
    }
}
