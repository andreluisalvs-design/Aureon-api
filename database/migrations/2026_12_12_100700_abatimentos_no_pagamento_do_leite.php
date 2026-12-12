<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * O pagamento do leite passa a descontar as despesas do produtor que o
 * fechamento abate (valor pago = líquido do demonstrativo - abatimentos).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pagamentos_lancamentos', function (Blueprint $table) {
            $table->decimal('valor_abatimentos', 14, 2)->default(0)->after('valor');
        });

        DB::statement('ALTER TABLE pagamentos_lancamentos ADD CONSTRAINT pagamentos_lancamentos_abatimentos_validos CHECK (valor_abatimentos >= 0)');
    }

    public function down(): void
    {
        Schema::table('pagamentos_lancamentos', function (Blueprint $table) {
            $table->dropColumn('valor_abatimentos');
        });
    }
};
