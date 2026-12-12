<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Data de vencimento das vendas a receber (a data de pagamento é data_recebimento). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendas', function (Blueprint $table) {
            $table->date('data_vencimento')->nullable()->after('data_venda');
            $table->index(['empresa_id', 'status', 'data_vencimento']);
        });

        DB::statement('ALTER TABLE vendas ADD CONSTRAINT vendas_vencimento_valido CHECK (data_vencimento IS NULL OR data_vencimento >= data_venda)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE vendas DROP CONSTRAINT IF EXISTS vendas_vencimento_valido');
        Schema::table('vendas', function (Blueprint $table) {
            $table->dropIndex(['empresa_id', 'status', 'data_vencimento']);
            $table->dropColumn('data_vencimento');
        });
    }
};
