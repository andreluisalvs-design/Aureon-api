<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('empresas_bancos', fn (Blueprint $table) => $table->unique(['empresa_id', 'id']));

        Schema::create('contas_bancarias', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('empresa_id');
            $table->uuid('empresa_banco_id');
            $table->string('identificacao', 120);
            $table->string('agencia', 20);
            $table->string('numero', 30);
            $table->string('digito', 5)->nullable();
            $table->string('tipo', 20);
            $table->string('titular', 255);
            $table->string('cpf_cnpj', 14);
            $table->text('observacoes')->nullable();
            $table->boolean('ativo')->default(true);
            $table->timestampsTz();
            $table->unique(['empresa_id', 'id']);
            $table->index(['empresa_id', 'empresa_banco_id', 'ativo']);
            $table->foreign(['empresa_id', 'empresa_banco_id'])->references(['empresa_id', 'id'])->on('empresas_bancos')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE contas_bancarias ADD CHECK (tipo IN ('corrente', 'poupanca', 'pagamento', 'outra')), ADD CHECK (cpf_cnpj ~ '^([0-9]{11}|[0-9]{14})$')");
    }

    public function down(): void
    {
        Schema::dropIfExists('contas_bancarias');
        Schema::table('empresas_bancos', fn (Blueprint $table) => $table->dropUnique(['empresa_id', 'id']));
    }
};
