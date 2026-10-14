<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MedicoCentro extends Model
{
    protected $table = 'medico_centro';

    protected $primaryKey = 'id_asignacion';

    protected $fillable = [
        'id_medico',
        'id_centro',
        'horario_atencion',
    ];

    public function medico(): BelongsTo
    {
        return $this->belongsTo(Medico::class, 'id_medico');
    }

    public function centro(): BelongsTo
    {
        return $this->belongsTo(CentroMedico::class, 'id_centro');
    }
}
