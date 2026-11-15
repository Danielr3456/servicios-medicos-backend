<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Api\ApiController;
use App\Models\CentroMedico;
use App\Models\Especialidad;
use App\Models\Medico;
use App\Models\MedicoCentro;
use App\Models\Usuario;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class MantenimientoController extends ApiController
{
    private function modelo(string $recurso): string
    {
        return match ($recurso) {
            'especialidades' => Especialidad::class,
            'medicos' => Medico::class,
            'centros-medicos' => CentroMedico::class,
            'asignaciones' => MedicoCentro::class,
        };
    }

    private function relaciones(string $recurso): array
    {
        return match ($recurso) {
            'medicos' => ['especialidad', 'centros'],
            'centros-medicos' => ['medicos.especialidad'],
            'asignaciones' => ['medico.especialidad', 'centro'],
            default => [],
        };
    }

    private function reglas(Request $request, string $recurso, $modelo = null): array
    {
        $req = $modelo ? 'sometimes' : 'required';

        return match ($recurso) {
            'especialidades' => [
                'nombre_especialidad' => [
                    $req,
                    'string',
                    'max:100',
                    Rule::unique('especialidades')->ignore($modelo?->getKey(), 'id_especialidad'),
                ],
            ],
            'medicos' => [
                'centros' => ['sometimes', 'array', 'max:100'],
                'centros.*' => ['required', 'integer', 'distinct', 'exists:centros_medicos,id_centro'],
                'nombre_completo' => [$req, 'string', 'max:150'],
                'id_especialidad' => [$req, 'integer', 'exists:especialidades,id_especialidad'],
                'idioma' => [$req, 'string', 'max:100'],
                'disponibilidad' => ['nullable', 'string', 'max:255'],
                'id_usuario' => [
                    'nullable',
                    'integer',
                    Rule::exists('usuarios', 'id_usuario')->where('rol', 'medico'),
                    Rule::unique('medicos')->ignore($modelo?->getKey(), 'id_medico'),
                ],
            ],
            'centros-medicos' => [
                'nombre_centro' => [$req, 'string', 'max:150'],
                'direccion' => [$req, 'string', 'max:255'],
                'latitud' => ['nullable', 'numeric', 'between:-90,90'],
                'longitud' => ['nullable', 'numeric', 'between:-180,180'],
                'telefono_contacto' => ['nullable', 'string', 'max:20'],
            ],
            'asignaciones' => [
                'id_medico' => [
                    $req,
                    'integer',
                    'exists:medicos,id_medico',
                    Rule::unique('medico_centro')
                        ->where('id_centro', $request->input('id_centro', $modelo?->id_centro))
                        ->ignore($modelo?->getKey(), 'id_asignacion'),
                ],
                'id_centro' => [
                    $req,
                    'integer',
                    'exists:centros_medicos,id_centro',
                    Rule::unique('medico_centro')
                        ->where('id_medico', $request->input('id_medico', $modelo?->id_medico))
                        ->ignore($modelo?->getKey(), 'id_asignacion'),
                ],
                'horario_atencion' => ['nullable', 'string', 'max:255'],
            ],
        };
    }

    public function index(Request $request, string $recurso)
    {
        $rules = [
            'per_page' => 'nullable|integer|min:1|max:100',
            'page' => 'nullable|integer|min:1',
        ];
        if ($recurso === 'medicos') {
            $rules += [
                'nombre' => 'nullable|string|max:150',
                'id_especialidad' => 'nullable|integer|exists:especialidades,id_especialidad',
            ];
        }
        $data = $request->validate($rules);
        $class = $this->modelo($recurso);
        $query = $class::with($this->relaciones($recurso))
            ->when(
                $recurso === 'medicos' && !empty($data['nombre']),
                fn($q) => $q->where('nombre_completo', 'like', '%' . $data['nombre'] . '%'),
            )
            ->when(
                $recurso === 'medicos' && !empty($data['id_especialidad']),
                fn($q) => $q->where('id_especialidad', $data['id_especialidad']),
            )
            ->orderBy((new $class())->getKeyName());

        return $this->ok(
            $query->paginate($data['per_page'] ?? 15),
        );
    }

    public function show(Request $request, string $recurso, int $id)
    {
        $class = $this->modelo($recurso);

        return $this->ok($class::with($this->relaciones($recurso))->findOrFail($id));
    }

    public function store(Request $request, string $recurso)
    {
        $class = $this->modelo($recurso);
        $data = $request->validate($this->reglas($request, $recurso));
        $item = DB::transaction(function () use ($class, $data, $recurso) {
            $centros = $data['centros'] ?? null;
            unset($data['centros']);
            $item = $class::create($data);
            if ($recurso === 'medicos' && $centros !== null) {
                $item->centros()->sync($centros);
            }
            return $item;
        });

        return $this->created($item->load($this->relaciones($recurso)));
    }

    public function update(Request $request, string $recurso, int $id)
    {
        $class = $this->modelo($recurso);
        $item = $class::findOrFail($id);
        $data = $request->validate($this->reglas($request, $recurso, $item));
        DB::transaction(function () use ($item, $data, $recurso) {
            $centros = $data['centros'] ?? null;
            unset($data['centros']);
            $item->update($data);
            // Si el cliente omite centros, conservar las asignaciones existentes.
            // sync conserva el horario de las asignaciones que siguen seleccionadas.
            if ($recurso === 'medicos' && $centros !== null) {
                $item->centros()->sync($centros);
            }
        });

        return $this->ok($item->load($this->relaciones($recurso)), 'Actualizado correctamente');
    }

    public function destroy(Request $request, string $recurso, int $id)
    {
        $class = $this->modelo($recurso);
        $item = $class::findOrFail($id);
        $tieneDependencias = match ($recurso) {
            'especialidades' => $item->medicos()->exists(),
            'medicos' => $item->citas()->exists() ||
                $item->conversaciones()->exists() ||
                $item->centros()->exists(),
            'centros-medicos' => $item->medicos()->exists(),
            default => false,
        };
        if ($tieneDependencias) {
            return $this->fail(
                'Tiene registros relacionados; retire las asignaciones o conserve el registro.',
                409,
            );
        }
        try {
            $item->delete();
        } catch (QueryException $e) {
            if (in_array((string) $e->getCode(), ['23000', '23503'])) {
                return $this->fail('Tiene registros relacionados.', 409);
            }
            throw $e;
        }

        return $this->ok(null, 'Eliminado correctamente');
    }

    public function usuarios(Request $request)
    {
        $data = $request->validate([
            'rol' => ['nullable', Rule::in(['paciente', 'medico', 'administrador'])],
            'q' => 'nullable|string|max:150',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        return $this->ok(
            Usuario::select('id_usuario', 'nombre_completo', 'correo', 'rol')
                ->when($data['rol'] ?? null, fn($q, $v) => $q->where('rol', $v))
                ->when(
                    $data['q'] ?? null,
                    fn($q, $v) => $q->where(
                        fn($q) => $q
                            ->where('nombre_completo', 'like', "%$v%")
                            ->orWhere('correo', 'like', "%$v%"),
                    ),
                )
                ->orderBy('nombre_completo')
                ->paginate($data['per_page'] ?? 15),
        );
    }
}
