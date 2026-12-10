<?php

namespace Database\Seeders;

use App\Enums\Permissao;
use App\Models\Empresa;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** Senha de todos os usuários de desenvolvimento. */
    public const SENHA = 'aureon123';

    public function run(): void
    {
        $this->call(BancoSeeder::class);

        $usuarios = collect([
            'master' => ['Master Aureon', true],
            'admin' => ['Administrador Floresta', false],
            'serra' => ['Administrador Serra Azul', false],
            'operador' => ['Operador', false],
            'consulta' => ['Consulta', false],
        ])->map(fn (array $dados, string $login) => User::factory()->create([
            'name' => $dados[0],
            'email' => "{$login}@aureon.test",
            'password' => self::SENHA,
            'master' => $dados[1],
        ]));

        $floresta = Empresa::factory()->create([
            'nome' => 'Laticínio Floresta',
            'razao_social' => 'Laticínio Floresta Ltda',
        ]);

        $serra = Empresa::factory()->create([
            'nome' => 'Laticínio Serra Azul',
            'razao_social' => 'Serra Azul Alimentos Ltda',
        ]);

        // O master não precisa de vínculo: enxerga todas as empresas.
        $floresta->usuarios()->attach($usuarios['admin'], ['perfil' => 'administrador']);
        $serra->usuarios()->attach($usuarios['serra'], ['perfil' => 'administrador']);

        $floresta->usuarios()->attach($usuarios['operador'], ['perfil' => 'operador']);
        $floresta->usuarios()->attach($usuarios['consulta'], ['perfil' => 'consulta']);

        // No Floresta, o administrador ampliou os perfis além do padrão.
        $floresta->definirPermissoes('operador', [
            ...Permissao::padroes()['operador'],
            Permissao::AutorizarAbatimentos,
            Permissao::EfetivarFechamentos,
        ]);


        $this->callWith(EmpresaDemonstracaoSeeder::class, [
            'empresa' => $floresta,
            'responsavel' => $usuarios['admin'],
            'fornecedores' => 8,
        ]);

        $this->callWith(EmpresaDemonstracaoSeeder::class, [
            'empresa' => $serra,
            'responsavel' => $usuarios['serra'],
            'fornecedores' => 5,
            'efetivarFechamento' => false,
        ]);
    }
}
