<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AutenticacaoTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_devolve_token_e_empresas_com_permissoes(): void
    {
        $usuario = User::factory()->create(['email' => 'ana@aureon.test', 'password' => 'segredo123']);
        $empresa = Empresa::factory()->create(['nome' => 'Laticínio Teste']);
        Empresa::factory()->create(); // empresa sem vínculo não aparece
        $empresa->usuarios()->attach($usuario, ['perfil' => 'operador']);

        $resposta = $this->postJson('/api/login', ['email' => 'ana@aureon.test', 'password' => 'segredo123']);

        $resposta->assertOk()
            ->assertJsonStructure(['token', 'usuario' => ['id', 'name', 'email'], 'master', 'empresas'])
            ->assertJsonPath('master', false)
            ->assertJsonCount(1, 'empresas')
            ->assertJsonPath('empresas.0.empresa_nome', 'Laticínio Teste')
            ->assertJsonPath('empresas.0.perfil', 'operador')
            ->assertJsonPath('empresas.0.permissoes', [
                'incluir_fornecedores',
                'editar_fornecedores',
                'incluir_lancamentos',
                'incluir_despesas',
                'registrar_pagamentos',
            ]);

        $this->withToken($resposta->json('token'))->getJson('/api/me')->assertOk();
    }

    public function test_login_recusa_senha_errada_e_usuario_inativo(): void
    {
        User::factory()->create(['email' => 'ana@aureon.test', 'password' => 'segredo123']);
        User::factory()->inativo()->create(['email' => 'bia@aureon.test', 'password' => 'segredo123']);

        $this->postJson('/api/login', ['email' => 'ana@aureon.test', 'password' => 'errada'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => 'Verifique suas credenciais']);

        $this->postJson('/api/login', ['email' => 'bia@aureon.test', 'password' => 'segredo123'])
            ->assertUnprocessable();
    }

    public function test_master_enxerga_todas_as_empresas_ativas_como_administrador(): void
    {
        Empresa::factory()->count(2)->create();
        Empresa::factory()->inativa()->create();
        $this->logarComoMaster();

        $this->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('master', true)
            ->assertJsonCount(2, 'empresas')
            ->assertJsonPath('empresas.0.perfil', 'administrador');
    }

    public function test_logout_revoga_o_token(): void
    {
        User::factory()->create(['email' => 'ana@aureon.test', 'password' => 'segredo123']);
        $token = $this->postJson('/api/login', ['email' => 'ana@aureon.test', 'password' => 'segredo123'])->json('token');

        $this->withToken($token)->postJson('/api/logout')->assertOk();

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/me')->assertUnauthorized();
    }

    public function test_rotas_exigem_autenticacao(): void
    {
        $this->getJson('/api/me')->assertUnauthorized();
    }
}
