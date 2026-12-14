<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('capf_participantes', function (Blueprint $table) {
            $table->id();
            $table->string('nome_completo');
            $table->string('cpf', 11)->unique();
            $table->date('data_nascimento');
            $table->string('email')->unique();
            $table->string('whatsapp', 20);
            $table->foreignId('estado_id')->constrained('estados');
            $table->foreignId('municipio_id')->constrained('municipios');
            $table->string('tipo_organizacao');
            $table->string('organizacao');
            $table->string('modalidade', 50);
            $table->boolean('aceite_termos')->default(true);
            $table->timestamp('aceite_termos_em')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();

            $table->index('modalidade');
            $table->index('estado_id');
            $table->index('municipio_id');
            $table->index('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('capf_participantes');
    }
};
