<?php

use App\Enums\Permissao;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Permissões por perfil e por empresa: o administrador decide o que operador e
 * consulta podem fazer. Substitui as flags individuais de cada vínculo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('perfis_permissoes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->string('perfil', 20);
            $table->string('permissao', 40);
            $table->timestampsTz();

            $table->unique(['empresa_id', 'perfil', 'permissao']);
        });

        $permissoes = collect(Permissao::valores())->map(fn (string $p) => "'{$p}'")->join(', ');
        DB::statement("ALTER TABLE perfis_permissoes ADD CONSTRAINT perfis_permissoes_perfil_valido CHECK (perfil IN ('operador', 'consulta'))");
        DB::statement("ALTER TABLE perfis_permissoes ADD CONSTRAINT perfis_permissoes_permissao_valida CHECK (permissao IN ({$permissoes}))");

        // Empresas que já existem recebem as permissões padrão.
        $agora = now();
        foreach (DB::table('empresas')->pluck('id') as $empresaId) {
            foreach (Permissao::padroes() as $perfil => $lista) {
                foreach ($lista as $permissao) {
                    DB::table('perfis_permissoes')->insert([
                        'id' => (string) Str::uuid7(),
                        'empresa_id' => $empresaId,
                        'perfil' => $perfil,
                        'permissao' => $permissao->value,
                        'created_at' => $agora,
                        'updated_at' => $agora,
                    ]);
                }
            }
        }

        Schema::table('usuarios_empresas', function (Blueprint $table) {
            $table->dropColumn(['consultar_fechamentos', 'efetivar_fechamentos', 'reabrir_fechamentos', 'autorizar_abatimentos']);
        });
    }

    public function down(): void
    {
        Schema::table('usuarios_empresas', function (Blueprint $table) {
            $table->boolean('consultar_fechamentos')->default(false);
            $table->boolean('efetivar_fechamentos')->default(false);
            $table->boolean('reabrir_fechamentos')->default(false);
            $table->boolean('autorizar_abatimentos')->default(false);
        });

        Schema::dropIfExists('perfis_permissoes');
    }
};
