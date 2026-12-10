<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UsuariosTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->empresa = Empresa::factory()->create(['nome' => 'Floresta']);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function dados(array $extra = []): array
    {
        return [
            'name' => 'Ana Souza',
            'email' => 'Ana@Exemplo.test',
            'password' => 'senha-forte-1',
            'master' => false,
            'ativo' => true,
            'vinculos' => [['empresa_id' => $this->empresa->id, 'perfil' => 'operador', 'ativo' => true]],
            ...$extra,
        ];
    }

    public function test_master_lista_todos_os_usuarios_com_vinculos(): void
    {
        $operador = User::factory()->create(['name' => 'Bruno']);
        $this->empresa->usuarios()->attach($operador, ['perfil' => 'consulta']);
        User::factory()->inativo()->create(['name' => 'Carla']);
        $this->logarComoMaster();

        $resposta = $this->getJson('/api/usuarios')->assertOk()->assertJsonCount(3);

        $bruno = collect($resposta->json())->firstWhere('name', 'Bruno');
        $this->assertSame([['empresa_id' => $this->empresa->id, 'empresa_nome' => 'Floresta', 'perfil' => 'consulta', 'ativo' => true]], $bruno['vinculos']);
        $this->assertFalse(collect($resposta->json())->firstWhere('name', 'Carla')['ativo']);
        $this->assertArrayNotHasKey('password', $bruno);
    }

    public function test_somente_o_master_gerencia_usuarios_403(): void
    {
        $this->logarNaEmpresa($this->empresa, 'administrador');

        $this->getJson('/api/usuarios')->assertForbidden();
        $this->postJson('/api/usuarios', $this->dados())->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => 'ana@exemplo.test']);
    }

    public function test_master_cria_usuario_com_vinculo_e_ele_consegue_entrar(): void
    {
        $this->logarComoMaster();

        $this->postJson('/api/usuarios', $this->dados())
            ->assertCreated()
            ->assertJsonPath('email', 'ana@exemplo.test')
            ->assertJsonPath('vinculos.0.perfil', 'operador');

        $this->postJson('/api/login', ['email' => 'ana@exemplo.test', 'password' => 'senha-forte-1'])
            ->assertOk()
            ->assertJsonPath('empresas.0.empresa_nome', 'Floresta')
            ->assertJsonPath('empresas.0.perfil', 'operador');
    }

    public function test_validacoes_do_cadastro_422(): void
    {
        User::factory()->create(['email' => 'ana@exemplo.test']);
        $this->logarComoMaster();

        $this->postJson('/api/usuarios', $this->dados())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => 'Já existe um usuário com este e-mail.']);

        $this->postJson('/api/usuarios', $this->dados(['email' => 'novo@exemplo.test', 'password' => '']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['password' => 'Informe a senha inicial do usuário.']);

        $this->postJson('/api/usuarios', $this->dados([
            'email' => 'novo@exemplo.test',
            'vinculos' => [['empresa_id' => $this->empresa->id, 'perfil' => 'dono', 'ativo' => true]],
        ]))->assertUnprocessable()->assertJsonValidationErrors(['vinculos.0.perfil' => 'Perfil inválido.']);
    }

    public function test_editar_sem_senha_mantem_a_senha_e_troca_os_vinculos(): void
    {
        $outra = Empresa::factory()->create(['nome' => 'Serra']);
        $usuario = User::factory()->create(['email' => 'ana@exemplo.test']);
        $this->empresa->usuarios()->attach($usuario, ['perfil' => 'operador']);
        $senhaAntes = $usuario->password;
        $this->logarComoMaster();

        $this->putJson("/api/usuarios/{$usuario->id}", $this->dados([
            'name' => 'Ana Lima',
            'password' => null,
            'vinculos' => [['empresa_id' => $outra->id, 'perfil' => 'administrador', 'ativo' => true]],
        ]))
            ->assertOk()
            ->assertJsonPath('name', 'Ana Lima')
            ->assertJsonCount(1, 'vinculos')
            ->assertJsonPath('vinculos.0.empresa_nome', 'Serra');

        $this->assertSame($senhaAntes, $usuario->fresh()->password);
        $this->assertDatabaseMissing('usuarios_empresas', ['user_id' => $usuario->id, 'empresa_id' => $this->empresa->id]);
    }

    public function test_inativar_encerra_as_sessoes_e_bloqueia_o_login(): void
    {
        $usuario = User::factory()->create(['email' => 'ana@exemplo.test', 'password' => Hash::make('senha-forte-1')]);
        $usuario->createToken('aureon-web');
        $this->logarComoMaster();

        $this->putJson("/api/usuarios/{$usuario->id}", $this->dados(['ativo' => false, 'password' => null]))
            ->assertOk()
            ->assertJsonPath('ativo', false);

        $this->assertSame(0, $usuario->tokens()->count());
        $this->postJson('/api/login', ['email' => 'ana@exemplo.test', 'password' => 'senha-forte-1'])->assertUnprocessable();
    }

    public function test_redefinir_a_senha_encerra_as_sessoes_do_usuario(): void
    {
        $usuario = User::factory()->create(['email' => 'ana@exemplo.test']);
        $usuario->createToken('aureon-web');
        $this->logarComoMaster();

        $this->putJson("/api/usuarios/{$usuario->id}", $this->dados(['password' => 'outra-senha-9']))->assertOk();

        $this->assertSame(0, $usuario->tokens()->count());
        $this->assertTrue(Hash::check('outra-senha-9', $usuario->fresh()->password));
    }

    public function test_master_nao_inativa_nem_rebaixa_a_si_mesmo_422(): void
    {
        $master = $this->logarComoMaster();
        $dados = ['name' => $master->name, 'email' => $master->email, 'password' => null, 'vinculos' => []];

        $this->putJson("/api/usuarios/{$master->id}", [...$dados, 'master' => true, 'ativo' => false])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Você não pode inativar o próprio usuário nem remover o próprio acesso master.');
        $this->putJson("/api/usuarios/{$master->id}", [...$dados, 'master' => false, 'ativo' => true])->assertUnprocessable();

        $this->assertTrue($master->fresh()->ehMaster());
    }
}
