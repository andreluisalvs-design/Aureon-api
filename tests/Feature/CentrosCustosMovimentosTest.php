<?php

namespace Tests\Feature;

use App\Enums\Permissao;
use App\Models\Banco;
use App\Models\CategoriaDespesa;
use App\Models\CentroCusto;
use App\Models\Empresa;
use App\Models\Fornecedor;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CentrosCustosMovimentosTest extends TestCase
{
    use RefreshDatabase;

    public function test_categoria_e_centro_sao_independentes_e_centro_e_opcional(): void
    {
        $empresa = Empresa::factory()->create();
        $centro = $this->centro($empresa, 'C1');
        $categoria = CategoriaDespesa::factory()->for($empresa)->create();
        $this->logarNaEmpresa($empresa);
        $url = "/api/empresas/{$empresa->id}/despesas";
        $dados = ['categoria_id' => $categoria->id, 'descricao' => 'Energia', 'valor' => 50, 'data_competencia' => '2026-12-01', 'status' => 'pendente'];

        $this->postJson($url, $dados)->assertCreated()->assertJsonPath('centro_custo', null);
        $id = $this->postJson($url, [...$dados, 'centro_custo_id' => $centro->id])
            ->assertCreated()->assertJsonPath('categoria_id', $categoria->id)
            ->assertJsonPath('centro_custo.codigo', 'C1')->assertJsonMissingPath('centro_custo.conta_bancaria_id')->json('id');

        $centro->update(['ativo' => false]);
        $this->putJson("{$url}/{$id}", [...$dados, 'descricao' => 'Energia corrigida'])
            ->assertOk()->assertJsonPath('centro_custo_id', $centro->id);
        $this->postJson($url, [...$dados, 'centro_custo_id' => $centro->id])->assertUnprocessable();

        $outra = $this->centro(Empresa::factory()->create(), 'C1');
        $this->postJson($url, [...$dados, 'centro_custo_id' => $outra->id])->assertUnprocessable();
    }

    public function test_pagamento_bloqueia_reclassificacao_inclusive_depois_de_desfazer_o_pagamento(): void
    {
        $empresa = Empresa::factory()->create();
        $centro = $this->centro($empresa, 'C1');
        $outro = $this->centro($empresa, 'C2');
        $categoria = CategoriaDespesa::factory()->for($empresa)->create();
        $this->logarComoMaster();
        $base = "/api/empresas/{$empresa->id}/despesas";
        $dados = ['categoria_id' => $categoria->id, 'descricao' => 'Energia', 'valor' => 50, 'data_competencia' => '2026-12-01', 'status' => 'pendente'];
        $id = $this->postJson($base, [...$dados, 'centro_custo_id' => $centro->id])->assertCreated()->json('id');

        $this->putJson("{$base}/{$id}/pagamento", ['data_pagamento' => '2026-12-03'])->assertOk();
        $this->putJson("{$base}/{$id}", [...$dados, 'status' => 'pago', 'data_pagamento' => '2026-12-03', 'centro_custo_id' => $outro->id])
            ->assertUnprocessable();
        $this->putJson("{$base}/{$id}", $dados)->assertOk()->assertJsonPath('centro_custo_bloqueado', true);
        $this->putJson("{$base}/{$id}", [...$dados, 'centro_custo_id' => null])->assertUnprocessable();
        $this->assertDatabaseHas('despesas', ['id' => $id, 'centro_custo_id' => $centro->id]);
    }

    public function test_despesa_criada_ja_paga_tambem_fica_com_centro_travado(): void
    {
        $empresa = Empresa::factory()->create();
        $centro = $this->centro($empresa, 'C1');
        $outro = $this->centro($empresa, 'C2');
        $categoria = CategoriaDespesa::factory()->for($empresa)->create();
        $this->logarComoMaster();
        $base = "/api/empresas/{$empresa->id}/despesas";
        $dados = ['categoria_id' => $categoria->id, 'descricao' => 'Energia', 'valor' => 50, 'data_competencia' => '2026-12-01'];

        $id = $this->postJson($base, [...$dados, 'status' => 'pago', 'data_pagamento' => '2026-12-02', 'centro_custo_id' => $centro->id])
            ->assertCreated()->assertJsonPath('centro_custo_bloqueado', true)->json('id');
        $this->assertDatabaseHas('despesas', ['id' => $id, 'centro_custo_bloqueado' => true]);

        // Desfazer o pagamento não pode liberar a troca de centro.
        $this->putJson("{$base}/{$id}", [...$dados, 'status' => 'pendente'])->assertOk()->assertJsonPath('centro_custo_bloqueado', true);
        $this->putJson("{$base}/{$id}", [...$dados, 'status' => 'pendente', 'centro_custo_id' => $outro->id])->assertUnprocessable();
        $this->assertDatabaseHas('despesas', ['id' => $id, 'centro_custo_id' => $centro->id]);
    }

    public function test_lancamento_respeita_permissao_isolamento_e_fechamento(): void
    {
        $empresa = Empresa::factory()->create();
        $centro = $this->centro($empresa, 'C1');
        $externo = $this->centro(Empresa::factory()->create(), 'C1');
        $fornecedor = Fornecedor::factory()->for($empresa)->create();
        $url = "/api/empresas/{$empresa->id}/lancamentos";
        $dados = [
            'fornecedor_id' => $fornecedor->id, 'periodo_inicio' => '2026-11-28', 'periodo_fim' => '2026-12-02',
            'quantidade_litros' => 100, 'preco_litro' => 2.5,
        ];

        $this->logarNaEmpresa($empresa, 'operador');
        $this->postJson($url, [...$dados, 'centro_custo_id' => $centro->id])->assertForbidden();
        $this->logarNaEmpresa($empresa, 'administrador');
        $this->postJson($url, [...$dados, 'centro_custo_id' => $externo->id])->assertUnprocessable();
        $id = $this->postJson($url, [...$dados, 'centro_custo_id' => $centro->id])
            ->assertCreated()->assertJsonPath('centro_custo.id', $centro->id)->json('id');

        $this->logarNaEmpresa($empresa, 'operador', [Permissao::AlterarLancamentos]);
        $this->getJson("{$url}/{$id}")->assertOk()->assertJsonMissingPath('centro_custo_id')->assertJsonMissingPath('centro_custo');
        $this->putJson("{$url}/{$id}", [...$dados, 'centro_custo_id' => null])->assertForbidden();
        $this->putJson("{$url}/{$id}", [...$dados, 'observacoes' => 'Conferido'])->assertOk();
        $this->assertDatabaseHas('lancamentos', ['id' => $id, 'centro_custo_id' => $centro->id]);

        $empresa->fechamentos()->create([
            'competencia' => '2026-12-01', 'periodo_inicio' => '2026-11-26', 'periodo_fim' => '2026-12-25', 'status' => 'fechado',
        ]);
        $this->logarComoMaster();
        $this->putJson("{$url}/{$id}", [...$dados, 'centro_custo_id' => null])->assertUnprocessable();
    }

    public function test_operador_sem_consulta_editando_despesa_preserva_o_centro(): void
    {
        $empresa = Empresa::factory()->create();
        $centro = $this->centro($empresa, 'C1');
        $categoria = CategoriaDespesa::factory()->for($empresa)->create();
        $dados = ['categoria_id' => $categoria->id, 'descricao' => 'Energia', 'valor' => 50, 'data_competencia' => '2026-12-01', 'status' => 'pendente'];
        $despesa = $empresa->despesas()->create([...$dados, 'centro_custo_id' => $centro->id]);
        $this->logarNaEmpresa($empresa, 'operador', [Permissao::AlterarDespesas]);
        $url = "/api/empresas/{$empresa->id}/despesas/{$despesa->id}";

        $this->putJson($url, [...$dados, 'centro_custo_id' => null])->assertForbidden();
        $this->putJson($url, [...$dados, 'observacoes' => 'Conferida'])
            ->assertOk()->assertJsonMissingPath('centro_custo_id')->assertJsonMissingPath('centro_custo');
        $this->assertDatabaseHas('despesas', ['id' => $despesa->id, 'centro_custo_id' => $centro->id]);
    }

    public function test_banco_impede_vinculo_da_despesa_com_centro_de_outra_empresa(): void
    {
        $empresa = Empresa::factory()->create();
        $categoria = CategoriaDespesa::factory()->for($empresa)->create();
        $externo = $this->centro(Empresa::factory()->create(), 'C1');

        $this->expectException(QueryException::class);
        $this->expectExceptionCode('23503');
        $empresa->despesas()->create([
            'categoria_id' => $categoria->id, 'centro_custo_id' => $externo->id,
            'descricao' => 'Energia', 'valor' => 50, 'data_competencia' => '2026-12-01', 'status' => 'pendente',
        ]);
    }

    private function centro(Empresa $empresa, string $codigo): CentroCusto
    {
        $vinculo = $empresa->bancos()->create(['banco_id' => Banco::factory()->create()->id, 'ativo' => true]);
        $conta = $empresa->contasBancarias()->create([
            'empresa_banco_id' => $vinculo->id, 'identificacao' => 'Conta de teste', 'agencia' => '01',
            'numero' => '02', 'tipo' => 'corrente', 'titular' => 'Titular fictício', 'cpf_cnpj' => '52998224725', 'ativo' => true,
        ]);

        return $empresa->centrosCustos()->create(['conta_bancaria_id' => $conta->id, 'codigo' => $codigo, 'nome' => 'Centro '.$codigo, 'ativo' => true]);
    }
}
