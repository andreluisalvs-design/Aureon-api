<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lançamento no formato do demonstrativo de recebimento de leite.
 *
 * Créditos de fornecimento: cota consumo (quantidade_litros × preco_litro),
 * excesso e ácido, cada um com litros e preço próprios, mais outros créditos.
 * Débitos: Funrural, frete do 1º percurso, fornecimentos e outros descontos.
 *
 * Os totais ficam em colunas calculadas pelo banco, para painel, relatórios,
 * fechamento e recibo usarem sempre a mesma conta.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lancamentos', function (Blueprint $table) {
            $table->decimal('litros_excesso', 14, 3)->default(0);
            $table->decimal('preco_excesso', 12, 4)->default(0);
            $table->decimal('litros_acido', 14, 3)->default(0);
            $table->decimal('preco_acido', 12, 4)->default(0);
            $table->decimal('funrural', 14, 2)->default(0);
            $table->decimal('frete', 14, 2)->default(0);
            $table->decimal('fornecimentos', 14, 2)->default(0);
        });

        DB::statement('ALTER TABLE lancamentos ADD CONSTRAINT lancamentos_demonstrativo_valido CHECK (
            litros_excesso >= 0 AND preco_excesso >= 0 AND litros_acido >= 0 AND preco_acido >= 0
            AND funrural >= 0 AND frete >= 0 AND fornecimentos >= 0
        )');

        Schema::table('lancamentos', function (Blueprint $table) {
            $table->decimal('total_litros', 16, 3)
                ->storedAs('quantidade_litros + litros_excesso + litros_acido');
            $table->decimal('valor_bruto', 16, 2)
                ->storedAs('ROUND(quantidade_litros * preco_litro, 2) + ROUND(litros_excesso * preco_excesso, 2) + ROUND(litros_acido * preco_acido, 2)');
            $table->decimal('total_descontos', 16, 2)
                ->storedAs('funrural + frete + fornecimentos + descontos');
        });
    }

    public function down(): void
    {
        Schema::table('lancamentos', function (Blueprint $table) {
            $table->dropColumn(['total_litros', 'valor_bruto', 'total_descontos']);
        });

        DB::statement('ALTER TABLE lancamentos DROP CONSTRAINT IF EXISTS lancamentos_demonstrativo_valido');

        Schema::table('lancamentos', function (Blueprint $table) {
            $table->dropColumn([
                'litros_excesso', 'preco_excesso', 'litros_acido', 'preco_acido',
                'funrural', 'frete', 'fornecimentos',
            ]);
        });
    }
};
