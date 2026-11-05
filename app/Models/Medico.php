<?php

namespace App\Models;

use Carbon\Carbon;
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

    // Incluye el accessor en la serialización JSON automáticamente
    protected $appends = ['horario_parsed'];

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

    /**
     * Accessor para interpretar la cadena 'disponibilidad'
     * Ejemplo: "Lunes a Jueves 12:00-19:00" -> 
     * ['hora_inicio' => '12:00:00', 'hora_fin' => '19:00:00', 'dias_permitidos' => [1,2,3,4]]
     */
    public function getHorarioParsedAttribute(): array
    {
        $string = mb_strtolower($this->disponibilidad ?? '');

        // 1. Extraer horas con expresión regular
        $horaInicio = '08:00:00';
        $horaFin = '17:00:00';

        if (preg_match('/(\d{1,2}:\d{2})\s*-\s*(\d{1,2}:\d{2})/', $string, $matches)) {
            $horaInicio = sprintf('%05s:00', $matches[1]);
            $horaFin = sprintf('%05s:00', $matches[2]);
        }

        // 2. Extraer días de la semana (1 = Lunes, ..., 7 = Domingo)
        $diasPermitidos = [];

        if (str_contains($string, 'lunes a jueves')) {
            $diasPermitidos = [1, 2, 3, 4];
        } elseif (str_contains($string, 'lunes a viernes')) {
            $diasPermitidos = [1, 2, 3, 4, 5];
        } elseif (str_contains($string, 'lunes a sabado') || str_contains($string, 'lunes a sábado')) {
            $diasPermitidos = [1, 2, 3, 4, 5, 6];
        } else {
            if (str_contains($string, 'lunes')) $diasPermitidos[] = 1;
            if (str_contains($string, 'martes')) $diasPermitidos[] = 2;
            if (str_contains($string, 'miércoles') || str_contains($string, 'miercoles')) $diasPermitidos[] = 3;
            if (str_contains($string, 'jueves')) $diasPermitidos[] = 4;
            if (str_contains($string, 'viernes')) $diasPermitidos[] = 5;
            if (str_contains($string, 'sábado') || str_contains($string, 'sabado')) $diasPermitidos[] = 6;
            if (str_contains($string, 'domingo')) $diasPermitidos[] = 7;
        }

        // Si no se identificó ningún día en el texto, se asigna Lunes a Viernes por defecto
        if (empty($diasPermitidos)) {
            $diasPermitidos = [1, 2, 3, 4, 5];
        }

        // Retornamos las tres propiedades integradas en un solo array
        return [
            'hora_inicio' => $horaInicio,
            'hora_fin' => $horaFin,
            'dias_permitidos' => $diasPermitidos,
        ];
    }
}
