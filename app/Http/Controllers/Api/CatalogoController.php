<?php

namespace App\Http\Controllers\Api;

use App\Models\Especialidad;
use App\Models\EstadoCita;
use App\Models\Medicamento;
use App\Models\TipoRegistro;
use Illuminate\Http\JsonResponse;

/** Catalogos de solo lectura para llenar selects/filtros en la app. */
class CatalogoController extends ApiController
{
    public function especialidades(): JsonResponse
    {
        return $this->ok(Especialidad::orderBy('nombre_especialidad')->get());
    }

    public function estadosCita(): JsonResponse
    {
        return $this->ok(EstadoCita::orderBy('id_estado')->get());
    }

    public function tiposRegistro(): JsonResponse
    {
        return $this->ok(TipoRegistro::orderBy('nombre_tipo')->get());
    }

    public function medicamentos(): JsonResponse
    {
        return $this->ok(Medicamento::orderBy('nombre_medicamento')->get());
    }
}
