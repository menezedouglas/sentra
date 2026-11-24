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
        Schema::table('mortes_intervencao_policial', function (Blueprint $table) {
            $table->json('valores_originais')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('mortes_intervencao_policial', function (Blueprint $table) {
            $table->dropColumn('valores_originais');
        });
    }
};
