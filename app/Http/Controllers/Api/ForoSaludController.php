<?php

namespace App\Http\Controllers\Api;

use App\Models\ForoSalud;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ForoSaludController extends ApiController
{
    private const AUTOR = 'usuario:id_usuario,nombre_completo';

    public function index(Request $request): JsonResponse
    {
        $publicaciones = ForoSalud::with(self::AUTOR)
            ->when($request->q, fn ($q, $v) => $q->where(
                fn ($w) => $w->where('titulo', 'like', "%{$v}%")->orWhere('contenido', 'like', "%{$v}%")
            ))
            ->orderByDesc('fecha_publicacion')
            ->paginate($request->integer('per_page', 15));

        return $this->ok($publicaciones);
    }

    public function show(ForoSalud $publicacion): JsonResponse
    {
        return $this->ok($publicacion->load(self::AUTOR));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'titulo' => 'required|string|max:200',
            'contenido' => 'required|string|max:5000',
        ]);

        $publicacion = ForoSalud::create($data + [
            'id_usuario' => $request->user()->id_usuario,
            'fecha_publicacion' => now(),
        ]);

        return $this->created($publicacion->load(self::AUTOR), 'Publicacion creada');
    }

    public function update(Request $request, ForoSalud $publicacion): JsonResponse
    {
        if (! $this->esDuenoOAdmin($request, $publicacion)) {
            return $this->fail('No autorizado', 403);
        }

        $publicacion->update($request->validate([
            'titulo' => 'sometimes|string|max:200',
            'contenido' => 'sometimes|string|max:5000',
        ]));

        return $this->ok($publicacion->load(self::AUTOR), 'Publicacion actualizada');
    }

    public function destroy(Request $request, ForoSalud $publicacion): JsonResponse
    {
        if (! $this->esDuenoOAdmin($request, $publicacion)) {
            return $this->fail('No autorizado', 403);
        }

        $publicacion->delete();

        return $this->ok(null, 'Publicacion eliminada');
    }

    private function esDuenoOAdmin(Request $request, ForoSalud $publicacion): bool
    {
        return $request->user()->rol === 'administrador'
            || $request->user()->id_usuario === $publicacion->id_usuario;
    }
}
