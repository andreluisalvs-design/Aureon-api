<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['despesas', 'lancamentos'] as $nome) {
            Schema::table($nome, function (Blueprint $table) {
                $table->uuid('centro_custo_id')->nullable();
                $table->index(['empresa_id', 'centro_custo_id']);
                $table->foreign(['empresa_id', 'centro_custo_id'])
                    ->references(['empresa_id', 'id'])->on('centros_custos')->restrictOnDelete();
            });
        }

        Schema::table('despesas', fn (Blueprint $table) => $table->boolean('centro_custo_bloqueado')->default(false));
    }

    public function down(): void
    {
        Schema::table('despesas', fn (Blueprint $table) => $table->dropColumn('centro_custo_bloqueado'));

        foreach (['despesas', 'lancamentos'] as $nome) {
            Schema::table($nome, function (Blueprint $table) {
                $table->dropForeign(['empresa_id', 'centro_custo_id']);
                $table->dropIndex(['empresa_id', 'centro_custo_id']);
                $table->dropColumn('centro_custo_id');
            });
        }
    }
};
