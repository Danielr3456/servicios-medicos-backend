<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notificaciones', function (Blueprint $table) {
            $table->id('id_notificacion');
            $table->foreignId('id_usuario')
                ->constrained('usuarios', 'id_usuario')->cascadeOnDelete();
            $table->string('tipo', 40);
            $table->string('titulo', 150);
            $table->text('mensaje');
            $table->json('datos')->nullable();
            $table->string('clave', 100)->nullable();
            $table->boolean('leida')->default(false);
            $table->timestamps();

            $table->index(['id_usuario', 'leida']);
            $table->index('clave');
        });

        Schema::create('dispositivos_push', function (Blueprint $table) {
            $table->id('id_dispositivo');
            $table->foreignId('id_usuario')
                ->constrained('usuarios', 'id_usuario')->cascadeOnDelete();
            $table->string('token', 255)->unique();
            $table->string('plataforma', 20)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dispositivos_push');
        Schema::dropIfExists('notificaciones');
    }
};