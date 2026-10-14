<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('historial_medico', function (Blueprint $table) {
            $table->id('id_registro');
            $table->foreignId('id_usuario')
                ->constrained('usuarios', 'id_usuario')->cascadeOnDelete();
            $table->foreignId('id_tipo_registro')
                ->constrained('tipos_registro', 'id_tipo_registro')->restrictOnDelete();
            $table->foreignId('id_cita')->nullable()
                ->constrained('citas', 'id_cita')->nullOnDelete();
            $table->text('diagnostico')->nullable();
            $table->text('observaciones')->nullable();
            $table->dateTime('fecha_registro');
            $table->string('archivo_adjunto', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('historial_medico');
    }
};
