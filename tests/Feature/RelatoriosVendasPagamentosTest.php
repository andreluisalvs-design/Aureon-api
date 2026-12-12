<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\FormaPagamento;
use App\Models\Fornecedor;
use App\Models\Lancamento;
use App\Models\Produto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Relatórios de vendas e de pagamentos de leite, e o pagamento nos relatórios de produção. */
class RelatoriosVendasPagamentosTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;

    private Fornecedor $produtor;

    private FormaPagamento $pix;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-12 10:00:00');

        $this->empresa = Empresa::factory()->create();
        $this->produtor = Fornecedor::factory()->for($this->empresa)->create(['codigo' => 'P01', 'nome' => 'Ana Leite']);
        $this->pix = FormaPagamento::factory()->for($this->empresa)->create(['nome' => 'PIX']);
        $this->logarNaEmpresa($this->empresa, 'administrador');
    }

    private function url(string $caminho): string
    {
        return "/api/empresas/{$this->empresa->id}/{$caminho}";
    }

    private function produto(string $codigo): Produto
    {
        return $this->empresa->produtos()->where('codigo', $codigo)->firstOrFail();
    }

    private function vender(string $data, string $status, array $itens, array $extra = []): string
    {
        return $this->postJson($this->url('vendas'), [
            'data_venda' => $data, 'status' => $status, 'itens' => $itens, ...$extra,
        ])->assertCreated()->json('id');
    }

    public function test_relatorios_de_vendas_somam_por_venda_e_por_produto(): void
    {
        $qtr = $this->produto('QTR')->id;
        $crm = $this->produto('CRM')->id;
        // 2 x 40 + 1,5 x 20 = 110,00 (paga)
        $this->vender('2026-12-01', 'recebido', [
            ['produto_id' => $qtr, 'quantidade' => 2, 'preco_unitario' => 40],
            ['produto_id' => $crm, 'quantidade' => 1.5, 'preco_unitario' => 20],
        ], ['data_recebimento' => '2026-12-02', 'forma_pagamento_id' => $this->pix->id]);
        // 3 x 40 = 120,00 (a receber, vencida em 05/12)
        $this->vender('2026-12-03', 'a_receber', [['produto_id' => $qtr, 'quantidade' => 3, 'preco_unitario' => 40]], ['data_vencimento' => '2026-12-05']);
        // Cancelada: aparece em "todas", fora dos totais.
        $cancelada = $this->vender('2026-12-04', 'a_receber', [['produto_id' => $crm, 'quantidade' => 10, 'preco_unitario' => 20]]);
        $this->postJson($this->url("vendas/{$cancelada}/cancelar"))->assertOk();

        $this->getJson($this->url('relatorios/vendas?inicio=2026-11-26&fim=2026-12-25'))
            ->assertOk()
            ->assertJsonCount(2, 'linhas')
            ->assertJsonPath('totais.total', 230)
            ->assertJsonPath('totais.quilos', 6.5)
            ->assertJsonPath('resumo.2.rotulo', 'A receber (1 vencidas)')
            ->assertJsonPath('resumo.2.valor', 120)
            ->assertJsonPath('resumo.3.valor', 110)
            ->assertJsonPath('linhas.0.pagamento', '02/12/2026 · PIX');

        $this->getJson($this->url('relatorios/vendas?inicio=2026-11-26&fim=2026-12-25&situacao=vencidas'))
            ->assertOk()->assertJsonCount(1, 'linhas')->assertJsonPath('linhas.0.situacao', 'Vencida');

        $this->getJson($this->url('relatorios/vendas?inicio=2026-11-26&fim=2026-12-25&situacao=todas'))
            ->assertOk()->assertJsonCount(3, 'linhas')->assertJsonPath('totais.total', 230);

        // Filtro de produto: só o valor do creme.
        $this->getJson($this->url("relatorios/vendas?inicio=2026-11-26&fim=2026-12-25&produto_id={$crm}"))
            ->assertOk()->assertJsonCount(1, 'linhas')->assertJsonPath('linhas.0.total', 30);

        $this->getJson($this->url('relatorios/vendas-produtos?inicio=2026-11-26&fim=2026-12-25'))
            ->assertOk()
            ->assertJsonCount(2, 'linhas')
            ->assertJsonPath('linhas.0.produto', 'QTR - Queijo Trança')
            ->assertJsonPath('linhas.0.quantidade', 5)
            ->assertJsonPath('linhas.0.vendas', 2)
            ->assertJsonPath('linhas.0.total', 200)
            ->assertJsonPath('linhas.0.participacao', 0.8696)
            ->assertJsonPath('totais.total', 230);

        $this->get($this->url('relatorios/vendas?inicio=2026-11-26&fim=2026-12-25&formato=pdf'))->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_pagamentos_de_leite_e_situacao_nos_relatorios_de_producao(): void
    {
        // Líquido 2.500,00 (pago) e 500,00 (em aberto).
        $pago = Lancamento::factory()->for($this->empresa)->for($this->produtor)->periodo('2026-11-26', '2026-12-05')
            ->create(['quantidade_litros' => 1000, 'preco_litro' => 2.5]);
        Lancamento::factory()->for($this->empresa)->for($this->produtor)->periodo('2026-12-06', '2026-12-10')
            ->create(['quantidade_litros' => 200, 'preco_litro' => 2.5]);

        $this->putJson($this->url("lancamentos/{$pago->id}/pagamento"), [
            'data_pagamento' => '2026-12-11', 'forma_pagamento_id' => $this->pix->id, 'numero_documento' => 'E123',
        ])->assertOk();

        $this->getJson($this->url('relatorios/pagamentos-leite?inicio=2026-12-01&fim=2026-12-12'))
            ->assertOk()
            ->assertJsonCount(1, 'linhas')
            ->assertJsonPath('linhas.0.forma', 'PIX nº E123')
            ->assertJsonPath('linhas.0.pago', 2500)
            ->assertJsonPath('linhas.0.assinado', 'Não')
            ->assertJsonPath('resumo.3.valor', 1);

        $this->getJson($this->url('relatorios/lancamentos?inicio=2026-11-26&fim=2026-12-25&pagamento=aberto'))
            ->assertOk()->assertJsonCount(1, 'linhas')->assertJsonPath('linhas.0.pagamento', 'Em aberto');
        $this->getJson($this->url('relatorios/lancamentos?inicio=2026-11-26&fim=2026-12-25'))
            ->assertOk()->assertJsonCount(2, 'linhas')->assertJsonPath('totais.pago', 2500);

        $this->getJson($this->url('relatorios/producao-fornecedores?inicio=2026-11-26&fim=2026-12-25'))
            ->assertOk()
            ->assertJsonPath('linhas.0.liquido', 3000)
            ->assertJsonPath('linhas.0.pago', 2500)
            ->assertJsonPath('linhas.0.aberto', 500);
    }
}
