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
        Schema::table('capf_participantes', function (Blueprint $table) {
            $table->boolean('rejeitado')->default(false)->after('participante_id');
            $table->timestamp('rejeitado_em')->nullable()->after('rejeitado');
            $table->foreignId('rejeitado_por_user_id')
                ->nullable()
                ->after('rejeitado_em')
                ->constrained('users')
                ->nullOnDelete();

            $table->index('rejeitado');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('capf_participantes', function (Blueprint $table) {
            $table->dropIndex(['rejeitado']);
            $table->dropConstrainedForeignId('rejeitado_por_user_id');
            $table->dropColumn(['rejeitado', 'rejeitado_em']);
        });
    }
};
