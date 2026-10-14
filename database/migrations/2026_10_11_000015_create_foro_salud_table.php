<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('foro_salud', function (Blueprint $table) {
            $table->id('id_publicacion');
            $table->foreignId('id_usuario')
                ->constrained('usuarios', 'id_usuario')->cascadeOnDelete();
            $table->string('titulo', 200);
            $table->text('contenido');
            $table->dateTime('fecha_publicacion');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('foro_salud');
    }
};
