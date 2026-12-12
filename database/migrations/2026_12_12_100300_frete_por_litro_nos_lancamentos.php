<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Frete do 1º percurso cobrado por litro entregue. Vazio = frete lançado como valor fixo.
 * Quando preenchido, a API calcula o frete: litros entregues × valor por litro.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lancamentos', function (Blueprint $table) {
            $table->decimal('frete_por_litro', 12, 4)->nullable();
        });

        DB::statement('ALTER TABLE lancamentos ADD CONSTRAINT lancamentos_frete_por_litro_valido CHECK (frete_por_litro IS NULL OR frete_por_litro >= 0)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE lancamentos DROP CONSTRAINT IF EXISTS lancamentos_frete_por_litro_valido');

        Schema::table('lancamentos', function (Blueprint $table) {
            $table->dropColumn('frete_por_litro');
        });
    }
};
