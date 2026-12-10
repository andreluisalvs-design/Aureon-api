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

/** Competência 2026-10-01 = ciclo de 26/09/2026 a 25/10/2026. */
class FechamentoTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;

    private Fornecedor $fornecedor;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-09 12:00:00');

        $this->empresa = Empresa::factory()->create();
        $this->fornecedor = Fornecedor::factory()->for($this->empresa)->create(['nome' => 'Ana']);
    }

    private function lancar(string $inicio, string $fim, array $valores = []): Lancamento
    {
        return Lancamento::factory()->for($this->empresa)->for($this->fornecedor)
            ->periodo($inicio, $fim)
            ->create(['quantidade_litros' => 1000, 'preco_litro' => 2.5, ...$valores]);
    }

    private function adiantamento(float $valor, string $pagamento = '2026-10-10', string $regra = 'quando_pago'): Despesa
    {
        $categoria = CategoriaDespesa::factory()->for($this->empresa)->fornecedor($regra)->create();

        return Despesa::factory()->for($this->empresa)->pago($pagamento)->create([
            'categoria_id' => $categoria->id,
            'fornecedor_id' => $this->fornecedor->id,
            'data_competencia' => '2026-10-05',
            'valor' => $valor,
        ]);
    }

    public function test_previa_calcula_valores_e_abatimentos(): void
    {
        $this->lancar('2026-09-26', '2026-10-10', ['creditos' => 100, 'descontos' => 30]);
        $this->lancar('2026-10-11', '2026-10-25');
        $this->lancar('2026-10-26', '2026-11-10'); // próximo ciclo: fora
        $this->adiantamento(500);
        $this->adiantamento(999, pagamento: '2026-10-30'); // pago depois do ciclo: fora
        $this->logarNaEmpresa($this->empresa, 'administrador');

        $this->getJson("/api/empresas/{$this->empresa->id}/fechamentos/previa?competencia=2026-10-01")
            ->assertOk()
            ->assertJsonPath('periodo_inicio', '2026-09-26')
            ->assertJsonPath('periodo_fim', '2026-10-25')
            ->assertJsonCount(1, 'fornecedores')
            ->assertJsonPath('fornecedores.0.quantidade_lancamentos', 2)
            ->assertJsonPath('fornecedores.0.valor_bruto', '5000.00')
            ->assertJsonPath('fornecedores.0.descontos_despesas', '500.00')
            ->assertJsonPath('fornecedores.0.valor_liquido', '4570.00')
            ->assertJsonPath('pendencias', []);
    }

    public function test_efetivar_grava_fotografia_e_bloqueia_alteracoes(): void
    {
        $lancamento = $this->lancar('2026-09-26', '2026-10-10');
        $despesa = $this->adiantamento(300);
        $responsavel = $this->logarNaEmpresa($this->empresa, 'administrador');
        $base = "/api/empresas/{$this->empresa->id}";

        $id = $this->postJson("{$base}/fechamentos", ['competencia' => '2026-10-01'])
            ->assertCreated()
            ->assertJsonPath('status', 'fechado')
            ->json('id');

        $this->getJson("{$base}/fechamentos/{$id}")
            ->assertOk()
            ->assertJsonPath('responsavel.name', $responsavel->name)
            ->assertJsonPath('fornecedores.0.valor_liquido', '2200.00')
            ->assertJsonCount(1, 'fornecedores.0.lancamentos')
            ->assertJsonCount(1, 'fornecedores.0.despesas');

        $this->getJson("{$base}/fechamentos")
            ->assertOk()
            ->assertJsonPath('0.competencia', '2026-10-01')
            ->assertJsonPath('0.responsavel.name', $responsavel->name);

        // Competência fechada não aceita novo fechamento nem mudanças nos lançamentos.
        $this->postJson("{$base}/fechamentos", ['competencia' => '2026-10-01'])
            ->assertUnprocessable()
            ->assertJsonPath('detalhes.0.codigo', 'JA_FECHADO');

        $this->putJson("{$base}/lancamentos/{$lancamento->id}", [
            ...$lancamento->only(['fornecedor_id', 'preco_litro']),
            'periodo_inicio' => '2026-09-26',
            'periodo_fim' => '2026-10-10',
            'quantidade_litros' => 5,
        ])->assertUnprocessable()->assertJsonPath('message', 'Recebimento pertence a uma competência fechada.');

        $this->deleteJson("{$base}/lancamentos/{$lancamento->id}")->assertUnprocessable();

        $this->postJson("{$base}/lancamentos", [
            'fornecedor_id' => $this->fornecedor->id,
            'periodo_inicio' => '2026-10-11',
            'periodo_fim' => '2026-10-25',
            'quantidade_litros' => 10,
            'preco_litro' => 2,
        ])->assertUnprocessable();

        $this->putJson("{$base}/despesas/{$despesa->id}", [
            ...$despesa->only(['categoria_id', 'fornecedor_id', 'descricao', 'status']),
            'data_competencia' => '2026-10-05',
            'data_pagamento' => '2026-10-10',
            'valor' => 1,
        ])->assertUnprocessable();
    }

    public function test_nao_efetiva_ciclo_em_andamento(): void
    {
        $this->lancar('2026-11-26', '2026-12-05');
        $this->logarNaEmpresa($this->empresa, 'administrador');

        $this->postJson("/api/empresas/{$this->empresa->id}/fechamentos", ['competencia' => '2026-12-01'])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'O período de recebimento ainda não terminou.');
    }

    public function test_pendencias_impedem_o_fechamento(): void
    {
        $this->lancar('2026-09-20', '2026-10-05'); // cruza o início do ciclo
        $this->lancar('2026-10-06', '2026-10-20');
        $this->adiantamento(10000); // deixa o saldo negativo
        $this->logarNaEmpresa($this->empresa, 'administrador');

        $resposta = $this->postJson("/api/empresas/{$this->empresa->id}/fechamentos", ['competencia' => '2026-10-01'])
            ->assertUnprocessable();

        $this->assertEqualsCanonicalizing(
            ['PERIODO_INVALIDO', 'SALDO_NEGATIVO'],
            array_column($resposta->json('detalhes'), 'codigo'),
        );
        $this->assertDatabaseCount('fechamentos', 0);
    }

    public function test_competencia_deve_ser_primeiro_dia_do_mes(): void
    {
        $this->logarNaEmpresa($this->empresa, 'administrador');

        $this->getJson("/api/empresas/{$this->empresa->id}/fechamentos/previa?competencia=2026-10-15")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['competencia' => 'primeiro dia do mês']);
    }

    public function test_permissoes_de_fechamento(): void
    {
        $this->lancar('2026-09-26', '2026-10-10');
        $base = "/api/empresas/{$this->empresa->id}/fechamentos";

        $this->logarNaEmpresa($this->empresa, 'operador');
        $this->getJson("{$base}/previa?competencia=2026-10-01")->assertForbidden();

        $this->logarNaEmpresa($this->empresa, 'consulta');
        $this->getJson("{$base}/previa?competencia=2026-10-01")->assertOk();
        $this->postJson($base, ['competencia' => '2026-10-01'])->assertForbidden();

        $this->logarNaEmpresa($this->empresa, 'operador', [Permissao::EfetivarFechamentos]);
        $this->postJson($base, ['competencia' => '2026-10-01'])->assertCreated();
    }

    public function test_fechamento_feito_pelo_master_nao_revela_o_master_ao_administrador(): void
    {
        $this->lancar('2026-09-26', '2026-10-10');
        $master = $this->logarComoMaster();
        $base = "/api/empresas/{$this->empresa->id}";
        $id = $this->postJson("{$base}/fechamentos", ['competencia' => '2026-10-01'])->assertCreated()->json('id');

        $this->getJson("{$base}/fechamentos/{$id}")
            ->assertOk()
            ->assertJsonPath('responsavel.name', $master->name)
            ->assertJsonMissingPath('responsavel.master');

        $this->logarNaEmpresa($this->empresa, 'administrador');
        $this->getJson("{$base}/fechamentos/{$id}")
            ->assertOk()
            ->assertJsonPath('responsavel', null)
            ->assertJsonMissingPath('fechado_por')
            ->assertJsonMissingPath('criado_por');
        $this->getJson("{$base}/fechamentos")->assertOk()->assertJsonPath('0.responsavel', null);
    }
}
