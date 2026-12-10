<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\Lancamento;
use App\Models\CategoriaDespesa;
use App\Models\Despesa;
use App\Models\Fornecedor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PermissoesEmpresaTest extends TestCase
{
    use RefreshDatabase;

    public function test_usuario_nao_acessa_empresa_sem_vinculo(): void
    {
        $minha = Empresa::factory()->create();
        $outra = Empresa::factory()->create();
        $this->logarNaEmpresa($minha, 'administrador');

        $this->getJson("/api/empresas/{$outra->id}/fornecedores")->assertForbidden();
    }

    public function test_registro_de_outra_empresa_responde_404(): void
    {
        $minha = Empresa::factory()->create();
        $alheio = Fornecedor::factory()->create();
        $this->logarNaEmpresa($minha, 'administrador');

        $this->getJson("/api/empresas/{$minha->id}/fornecedores/{$alheio->id}")->assertNotFound();
    }

    public function test_nao_vincula_fornecedor_de_outra_empresa_em_lancamento(): void
    {
        $minha = Empresa::factory()->create();
        $alheio = Fornecedor::factory()->create();
        $this->logarNaEmpresa($minha, 'operador');

        $this->postJson("/api/empresas/{$minha->id}/lancamentos", [
            'fornecedor_id' => $alheio->id,
            'periodo_inicio' => '2026-11-26',
            'periodo_fim' => '2026-12-10',
            'quantidade_litros' => 1000,
            'preco_litro' => 2.5,
        ])->assertUnprocessable()->assertJsonValidationErrors('fornecedor_id');
    }

    public function test_perfil_consulta_so_le(): void
    {
        $empresa = Empresa::factory()->create();
        $this->logarNaEmpresa($empresa, 'consulta');

        $this->getJson("/api/empresas/{$empresa->id}/fornecedores")->assertOk();
        $this->postJson("/api/empresas/{$empresa->id}/fornecedores", [
            'codigo' => '1', 'nome' => 'Fulano', 'preco_litro' => 2, 'ativo' => true,
        ])->assertForbidden();
    }

    public function test_operador_nao_altera_configuracoes(): void
    {
        $empresa = Empresa::factory()->create();
        $this->logarNaEmpresa($empresa, 'operador');

        $this->postJson("/api/empresas/{$empresa->id}/formas-pagamento", ['nome' => 'PIX', 'ativo' => true])
            ->assertForbidden();
    }

    public function test_operador_nao_altera_nem_exclui_lancamento_ou_despesa_salvos_403(): void
    {
        $empresa = Empresa::factory()->create();
        $fornecedor = Fornecedor::factory()->for($empresa)->create();
        $lancamento = Lancamento::factory()->for($empresa)->for($fornecedor)->create(['quantidade_litros' => 1000]);
        $despesa = Despesa::factory()->for($empresa)
            ->create(['categoria_id' => CategoriaDespesa::factory()->for($empresa), 'valor' => 100]);
        $this->logarNaEmpresa($empresa, 'operador');
        $base = "/api/empresas/{$empresa->id}";

        $this->putJson("{$base}/lancamentos/{$lancamento->id}", [
            ...$lancamento->only(['fornecedor_id', 'preco_litro']),
            'periodo_inicio' => $lancamento->periodo_inicio->toDateString(),
            'periodo_fim' => $lancamento->periodo_fim->toDateString(),
            'quantidade_litros' => 2000,
        ])->assertForbidden();
        $this->deleteJson("{$base}/lancamentos/{$lancamento->id}")->assertForbidden();
        $this->putJson("{$base}/despesas/{$despesa->id}", [
            ...$despesa->only(['categoria_id', 'descricao', 'status']),
            'data_competencia' => $despesa->data_competencia->toDateString(),
            'valor' => 999,
        ])->assertForbidden();

        $this->assertDatabaseHas('lancamentos', ['id' => $lancamento->id, 'quantidade_litros' => 1000]);
        $this->assertDatabaseHas('despesas', ['id' => $despesa->id, 'valor' => 100]);
    }

    public function test_empresa_inativa_bloqueia_usuario_comum_e_escrita_do_master(): void
    {
        $empresa = Empresa::factory()->inativa()->create();
        $this->logarNaEmpresa($empresa, 'administrador');
        $this->getJson("/api/empresas/{$empresa->id}/fornecedores")->assertForbidden();

        $this->logarComoMaster();
        $this->getJson("/api/empresas/{$empresa->id}/fornecedores")->assertOk();
        $this->postJson("/api/empresas/{$empresa->id}/fornecedores", [
            'codigo' => '1', 'nome' => 'Fulano', 'preco_litro' => 2, 'ativo' => true,
        ])->assertForbidden();
    }

    public function test_id_invalido_responde_404(): void
    {
        $this->logarComoMaster();

        $this->getJson('/api/empresas/nao-e-uuid/fornecedores')->assertNotFound();
    }
}
