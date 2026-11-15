<?php

namespace App\Http\Controllers\Api;

use App\Models\ForoApoyo;
use App\Models\ForoComentario;
use App\Models\ForoSalud;
use App\Services\NotificacionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ForoSaludController extends ApiController
{
    // Se incluye el rol para que la app pueda marcar las respuestas de medicos.
    private const AUTOR = 'usuario:id_usuario,nombre_completo,rol';

    public function __construct(private NotificacionService $notificaciones) {}

    public function index(Request $request): JsonResponse
    {
        $idUsuario = $request->user()->id_usuario;

        $publicaciones = ForoSalud::with(self::AUTOR)
            ->withCount(['comentarios', 'apoyos'])
            ->withExists(['apoyos as apoyado_por_mi' => fn ($q) => $q->where('id_usuario', $idUsuario)])
            ->when($request->q, fn ($q, $v) => $q->where(
                fn ($w) => $w->where('titulo', 'like', "%{$v}%")->orWhere('contenido', 'like', "%{$v}%")
            ))
            ->when($request->boolean('mias'), fn ($q) => $q->where('id_usuario', $idUsuario))
            ->orderByDesc('fecha_publicacion')
            ->orderByDesc('id_publicacion')
            ->paginate($this->porPagina($request, 15));

        return $this->ok($publicaciones);
    }

    public function show(Request $request, ForoSalud $publicacion): JsonResponse
    {
        return $this->ok($this->presentar($publicacion, $request));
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

        return $this->created($this->presentar($publicacion, $request), 'Publicacion creada');
    }

    public function update(Request $request, ForoSalud $publicacion): JsonResponse
    {
        if (! $this->esDuenoOAdmin($request, $publicacion->id_usuario)) {
            return $this->fail('No autorizado', 403);
        }

        $publicacion->update($request->validate([
            'titulo' => 'sometimes|string|max:200',
            'contenido' => 'sometimes|string|max:5000',
        ]));

        return $this->ok($this->presentar($publicacion, $request), 'Publicacion actualizada');
    }

    public function destroy(Request $request, ForoSalud $publicacion): JsonResponse
    {
        if (! $this->esDuenoOAdmin($request, $publicacion->id_usuario)) {
            return $this->fail('No autorizado', 403);
        }

        $publicacion->delete();

        return $this->ok(null, 'Publicacion eliminada');
    }

    // ---- Comentarios (respuestas de la comunidad) ----

    public function comentarios(Request $request, ForoSalud $publicacion): JsonResponse
    {
        $comentarios = $publicacion->comentarios()
            ->with(self::AUTOR)
            ->orderBy('created_at')
            ->orderBy('id_comentario')
            ->paginate($this->porPagina($request, 30));

        return $this->ok($comentarios);
    }

    public function comentar(Request $request, ForoSalud $publicacion): JsonResponse
    {
        $data = $request->validate([
            'contenido' => 'required|string|max:1000',
        ]);

        $autor = $request->user();

        $comentario = $publicacion->comentarios()->create($data + [
            'id_usuario' => $autor->id_usuario,
        ]);

        // Avisa al autor de la publicacion (no a si mismo).
        if ($publicacion->id_usuario !== $autor->id_usuario) {
            $this->notificaciones->enviar(
                $publicacion->id_usuario,
                'foro',
                $autor->nombre_completo.' comentó tu publicación',
                Str::limit($comentario->contenido, 120),
                ['id_publicacion' => $publicacion->id_publicacion],
            );
        }

        return $this->created($comentario->load(self::AUTOR), 'Comentario publicado');
    }

    public function eliminarComentario(Request $request, ForoComentario $comentario): JsonResponse
    {
        if (! $this->esDuenoOAdmin($request, $comentario->id_usuario)) {
            return $this->fail('No autorizado', 403);
        }

        $comentario->delete();

        return $this->ok(null, 'Comentario eliminado');
    }

    // ---- Apoyo ("Me apoya") ----

    /** Alterna el apoyo del usuario a una publicacion: lo da si no lo tenia y lo quita si ya lo habia dado. */
    public function apoyar(Request $request, ForoSalud $publicacion): JsonResponse
    {
        $idUsuario = $request->user()->id_usuario;

        $apoyo = ForoApoyo::firstOrCreate([
            'id_publicacion' => $publicacion->id_publicacion,
            'id_usuario' => $idUsuario,
        ]);

        $apoyado = $apoyo->wasRecentlyCreated;

        if (! $apoyado) {
            $apoyo->delete();
        }

        return $this->ok([
            'apoyado_por_mi' => $apoyado,
            'apoyos_count' => $publicacion->apoyos()->count(),
        ], $apoyado ? 'Apoyo agregado' : 'Apoyo retirado');
    }

    private function presentar(ForoSalud $publicacion, Request $request): ForoSalud
    {
        $idUsuario = $request->user()->id_usuario;

        return $publicacion
            ->load(self::AUTOR)
            ->loadCount(['comentarios', 'apoyos'])
            ->loadExists(['apoyos as apoyado_por_mi' => fn ($q) => $q->where('id_usuario', $idUsuario)]);
    }

    private function porPagina(Request $request, int $porDefecto): int
    {
        return min(100, max(1, $request->integer('per_page', $porDefecto)));
    }

    private function esDuenoOAdmin(Request $request, int $idAutor): bool
    {
        return $request->user()->rol === 'administrador'
            || $request->user()->id_usuario === $idAutor;
    }
}
