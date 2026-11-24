<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dados_criminais', function (Blueprint $table) {
            $table->json('valores_originais')->nullable();
        });

        Schema::table('celulares_subtraidos', function (Blueprint $table) {
            $table->json('valores_originais')->nullable();
        });

        Schema::table('veiculos_subtraidos', function (Blueprint $table) {
            $table->json('valores_originais')->nullable();
        });

        Schema::table('objetos_subtraidos', function (Blueprint $table) {
            $table->json('valores_originais')->nullable();
        });

        Schema::table('obitos_iml', function (Blueprint $table) {
            $table->json('valores_originais')->nullable();
        });

        Schema::table('produtividades_policiais', function (Blueprint $table) {
            $table->json('valores_originais')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('produtividades_policiais', function (Blueprint $table) {
            $table->dropColumn('valores_originais');
        });

        Schema::table('obitos_iml', function (Blueprint $table) {
            $table->dropColumn('valores_originais');
        });

        Schema::table('objetos_subtraidos', function (Blueprint $table) {
            $table->dropColumn('valores_originais');
        });

        Schema::table('veiculos_subtraidos', function (Blueprint $table) {
            $table->dropColumn('valores_originais');
        });

        Schema::table('celulares_subtraidos', function (Blueprint $table) {
            $table->dropColumn('valores_originais');
        });

        Schema::table('dados_criminais', function (Blueprint $table) {
            $table->dropColumn('valores_originais');
        });
    }
};
