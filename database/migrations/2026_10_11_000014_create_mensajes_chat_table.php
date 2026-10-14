<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mensajes_chat', function (Blueprint $table) {
            $table->id('id_mensaje');
            $table->foreignId('id_conversacion')
                ->constrained('conversaciones', 'id_conversacion')->cascadeOnDelete();
            $table->enum('enviado_por', ['usuario', 'medico']);
            $table->text('contenido');
            $table->dateTime('fecha_envio');
            $table->boolean('leido')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mensajes_chat');
    }
};
