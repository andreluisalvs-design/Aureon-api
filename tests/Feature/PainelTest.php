<?php

namespace Tests\Feature;

use App\Enums\Permissao;
use App\Models\CategoriaDespesa;
use App\Models\Despesa;
use App\Models\Empresa;
use App\Models\Fornecedor;
use App\Models\Lancamento;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Hoje = 09/12/2026: ciclo atual 26/11 a 25/12 (competência 2026-12-01). */
class PainelTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;

    private Fornecedor $fornecedor;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-09 12:00:00');

        $this->empresa = Empresa::factory()->create();
        $this->fornecedor = Fornecedor::factory()->for($this->empresa)->create();
    }

    private function lancar(string $inicio, string $fim, float $litros): void
    {
        Lancamento::factory()->for($this->empresa)->for($this->fornecedor)
            ->periodo($inicio, $fim)
            ->create(['quantidade_litros' => $litros, 'preco_litro' => 2]);
    }

    private function url(string $consulta = ''): string
    {
        return "/api/empresas/{$this->empresa->id}/painel{$consulta}";
    }

    public function test_agrupa_recebimentos_pelo_ciclo_que_vira_no_dia_26(): void
    {
        $this->lancar('2026-10-26', '2026-11-09', 1000); // ciclo de novembro
        $this->lancar('2026-11-10', '2026-11-25', 500);  // ciclo de novembro
        $this->lancar('2026-11-26', '2026-12-08', 300);  // dia 26: já é o ciclo de dezembro
        $this->logarNaEmpresa($this->empresa, 'consulta');

        $this->getJson($this->url('?ciclos=3'))
            ->assertOk()
            ->assertJsonPath('periodo.competencia_atual', '2026-12-01')
            ->assertJsonCount(3, 'serie')
            ->assertJsonPath('serie.0.competencia', '2026-10-01')
            ->assertJsonPath('serie.0.litros', '0')
            ->assertJsonPath('serie.1.litros', '1500.000')
            ->assertJsonPath('serie.1.valor_bruto', '3000.00')
            ->assertJsonPath('serie.2.litros', '300.000')
            ->assertJsonPath('serie.2.parcial', true)
            ->assertJsonPath('indicadores.litros_ciclo_anterior', '1500.000')
            ->assertJsonPath('indicadores.dias_decorridos', 14)
            ->assertJsonPath('indicadores.dias_ciclo', 30);
    }

    public function test_conta_despesas_vencidas_e_a_vencer(): void
    {
        $categoria = CategoriaDespesa::factory()->for($this->empresa)->create();
        $despesa = fn (array $dados) => Despesa::factory()->for($this->empresa)
            ->create(['categoria_id' => $categoria->id, 'data_competencia' => '2026-12-01', ...$dados]);
        $despesa(['valor' => 100, 'data_vencimento' => '2026-12-08']);
        $despesa(['valor' => 40, 'data_vencimento' => '2026-12-20']);
        $despesa(['valor' => 999, 'status' => 'cancelado', 'data_vencimento' => '2026-12-01']);
        $this->logarNaEmpresa($this->empresa, 'operador');

        $this->getJson($this->url())
            ->assertOk()
            ->assertJsonPath('indicadores.despesas_pendentes', ['quantidade' => 2, 'valor' => '140.00'])
            ->assertJsonPath('indicadores.despesas_vencidas', ['quantidade' => 1, 'valor' => '100.00'])
            ->assertJsonPath('proximos_vencimentos.0.vencida', true)
            ->assertJsonPath('despesas_por_categoria.0.valor', '140.00');
    }

    public function test_dados_de_fechamento_so_para_quem_pode_consultar(): void
    {
        $this->logarNaEmpresa($this->empresa, 'operador');
        $this->getJson($this->url())
            ->assertOk()
            ->assertJsonPath('fechamentos', null)
            ->assertJsonMissingPath('serie.0.valor_pago');

        $this->logarNaEmpresa($this->empresa, 'operador', [Permissao::ConsultarFechamentos]);
        $this->getJson($this->url())->assertOk()->assertJsonPath('fechamentos.competencia_anterior.fechada', false);

        $this->logarNaEmpresa($this->empresa, 'consulta');
        $this->getJson($this->url())
            ->assertOk()
            ->assertJsonPath('fechamentos.competencia_anterior.competencia', '2026-11-01')
            ->assertJsonPath('fechamentos.competencia_anterior.fechada', false)
            ->assertJsonPath('fechamentos.competencia_anterior.ciclo_encerrado', true);
    }

    public function test_quantidade_de_ciclos_invalida_422(): void
    {
        $this->logarNaEmpresa($this->empresa, 'consulta');

        $this->getJson($this->url('?ciclos=5'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ciclos');
    }

    public function test_painel_de_outra_empresa_403(): void
    {
        $this->logarNaEmpresa(Empresa::factory()->create(), 'administrador');

        $this->getJson($this->url())->assertForbidden();
    }

    public function test_comparativo_de_empresas_somente_para_master(): void
    {
        $this->lancar('2026-10-26', '2026-11-09', 1000);
        Empresa::factory()->inativa()->create();

        $this->logarNaEmpresa($this->empresa, 'administrador');
        $this->getJson('/api/painel/empresas')->assertForbidden();

        $this->logarComoMaster();
        $this->getJson('/api/painel/empresas')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.empresa_id', $this->empresa->id)
            ->assertJsonPath('0.litros', '1000.000')
            ->assertJsonPath('0.competencia_fechada', false);
    }

    public function test_janela_soma_os_ultimos_ciclos_completos_e_compara_com_os_anteriores(): void
    {
        $this->lancar('2026-11-26', '2026-12-08', 999);  // ciclo atual: fica de fora
        $this->lancar('2026-10-26', '2026-11-10', 1000); // novembro
        $this->lancar('2026-09-26', '2026-10-10', 800);  // outubro
        $this->lancar('2026-08-26', '2026-09-10', 600);  // setembro
        $this->lancar('2026-07-26', '2026-08-10', 500);  // agosto: só entra na comparação de 3 ciclos
        $this->lancar('2025-12-26', '2026-01-10', 100);  // janeiro
        $categoria = CategoriaDespesa::factory()->for($this->empresa)->create();
        Despesa::factory()->for($this->empresa)->for($categoria, 'categoria')->create(['data_competencia' => '2026-10-05', 'valor' => 250, 'status' => 'pendente']);
        Despesa::factory()->for($this->empresa)->for($categoria, 'categoria')->create(['data_competencia' => '2026-10-06', 'valor' => 90, 'status' => 'cancelado']);
        Despesa::factory()->for($this->empresa)->for($categoria, 'categoria')->create(['data_competencia' => '2026-07-01', 'valor' => 40, 'status' => 'pago', 'data_pagamento' => '2026-07-02']);
        $this->logarNaEmpresa($this->empresa, 'consulta');

        $this->getJson($this->url('?ciclos=3'))
            ->assertOk()
            ->assertJsonPath('janela.competencia_inicial', '2026-09-01')
            ->assertJsonPath('janela.competencia_final', '2026-11-01')
            ->assertJsonPath('janela.litros', '2400.000')
            ->assertJsonPath('janela.valor_bruto', '4800.00')
            ->assertJsonPath('janela.litros_antes', '500.000')
            ->assertJsonPath('janela.ciclos_com_entrega', 3)
            ->assertJsonPath('janela.fornecedores_com_entrega', 1)
            ->assertJsonPath('janela.despesas', '250.00');

        $this->getJson($this->url('?ciclos=12'))
            ->assertJsonPath('janela.competencia_inicial', '2025-12-01')
            ->assertJsonPath('janela.litros', '3000.000')
            ->assertJsonPath('janela.litros_antes', '0.000')
            ->assertJsonPath('janela.ciclos_com_entrega', 5)
            ->assertJsonPath('janela.despesas', '290.00');
    }
}
