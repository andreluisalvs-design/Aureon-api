<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Corrige despesas criadas já pagas: o serviço não gravava a trava de centro
 * de custos nesses casos, e desfazer o pagamento liberava a reclassificação.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('despesas')
            ->where('status', 'pago')
            ->where('centro_custo_bloqueado', false)
            ->update(['centro_custo_bloqueado' => true]);
    }

    public function down(): void
    {
        // Sem volta: não há como saber quais despesas estavam destravadas pelo erro.
    }
};
