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
        Schema::table('veiculos_subtraidos', function (Blueprint $table) {
            $table->text('cidade_bo')->nullable();
            $table->text('descr_especie')->nullable();
            $table->text('descr_subespecie')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('veiculos_subtraidos', function (Blueprint $table) {
            $table->dropColumn(['cidade_bo', 'descr_especie', 'descr_subespecie']);
        });
    }
};
