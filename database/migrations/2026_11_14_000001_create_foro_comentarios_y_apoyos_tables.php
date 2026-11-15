<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('foro_comentarios', function (Blueprint $table) {
            $table->id('id_comentario');
            $table->foreignId('id_publicacion')
                ->constrained('foro_salud', 'id_publicacion')->cascadeOnDelete();
            $table->foreignId('id_usuario')
                ->constrained('usuarios', 'id_usuario')->cascadeOnDelete();
            $table->text('contenido');
            $table->timestamps();

            $table->index(['id_publicacion', 'created_at']);
        });

        // "Me apoya": un usuario solo puede apoyar una vez cada publicacion.
        Schema::create('foro_apoyos', function (Blueprint $table) {
            $table->id('id_apoyo');
            $table->foreignId('id_publicacion')
                ->constrained('foro_salud', 'id_publicacion')->cascadeOnDelete();
            $table->foreignId('id_usuario')
                ->constrained('usuarios', 'id_usuario')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['id_publicacion', 'id_usuario']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('foro_apoyos');
        Schema::dropIfExists('foro_comentarios');
    }
};
