<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('empresas', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('nome');
            $table->string('razao_social')->nullable();
            $table->string('cnpj', 14)->nullable()->unique();
            $table->boolean('ativa')->default(true);
            $table->timestampsTz();
        });

        DB::statement("ALTER TABLE empresas ADD CONSTRAINT empresas_nome_valido CHECK (btrim(nome) <> '')");
        DB::statement("ALTER TABLE empresas ADD CONSTRAINT empresas_cnpj_valido CHECK (cnpj IS NULL OR cnpj ~ '^[0-9]{14}$')");

        // Vínculo usuário x empresa, com perfil e permissões finas de fechamento.
        Schema::create('usuarios_empresas', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->string('perfil', 20)->default('operador');
            $table->boolean('ativo')->default(true);
            $table->boolean('consultar_fechamentos')->default(false);
            $table->boolean('efetivar_fechamentos')->default(false);
            $table->boolean('reabrir_fechamentos')->default(false);
            $table->boolean('autorizar_abatimentos')->default(false);
            $table->timestampsTz();

            $table->unique(['user_id', 'empresa_id']);
            $table->index('empresa_id');
        });

        DB::statement("ALTER TABLE usuarios_empresas ADD CONSTRAINT usuarios_empresas_perfil_valido CHECK (perfil IN ('administrador', 'operador', 'consulta'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('usuarios_empresas');
        Schema::dropIfExists('empresas');
    }
};
