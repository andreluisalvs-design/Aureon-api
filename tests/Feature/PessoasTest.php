<?php

namespace Tests\Feature;

use App\Models\CategoriaDespesa;
use App\Models\Empresa;
use App\Models\Fornecedor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PessoasTest extends TestCase
{
    use RefreshDatabase;

    public function test_cadastra_pessoas_de_todos_os_tipos_e_filtra_por_tipo(): void
    {
        $empresa = Empresa::factory()->create();
        $this->logarNaEmpresa($empresa);
        $url = "/api/empresas/{$empresa->id}/fornecedores";

        // Sem tipo continua valendo produtor (compatível com o que já existia).
        $this->postJson($url, ['codigo' => 'P1', 'nome' => 'Produtor', 'preco_litro' => 2.5, 'ativo' => true])
            ->assertCreated()->assertJsonPath('tipo', 'produtor');

        foreach (['fornecedor', 'cliente', 'funcionario', 'transportador', 'outro'] as $i => $tipo) {
            // Fora do produtor, o preço do litro é opcional e vira zero.
            $this->postJson($url, ['tipo' => $tipo, 'codigo' => "X{$i}", 'nome' => ucfirst($tipo), 'ativo' => true])
                ->assertCreated()->assertJsonPath('tipo', $tipo)->assertJsonPath('preco_litro', '0.0000');
        }

        $this->postJson($url, ['tipo' => 'socio', 'codigo' => 'Z', 'nome' => 'Inválido', 'ativo' => true])
            ->assertUnprocessable()->assertJsonValidationErrors('tipo');
        $this->postJson($url, ['tipo' => 'produtor', 'codigo' => 'Z', 'nome' => 'Sem preço', 'ativo' => true])
            ->assertUnprocessable()->assertJsonValidationErrors('preco_litro');

        $this->getJson("{$url}?tipo=produtor")->assertOk()->assertJsonCount(1);
        $this->getJson("{$url}?tipo=cliente")->assertOk()->assertJsonCount(1)->assertJsonPath('0.nome', 'Cliente');
        $this->getJson($url)->assertOk()->assertJsonCount(6);
    }

    public function test_lancamento_de_leite_so_aceita_produtor(): void
    {
        $empresa = Empresa::factory()->create();
        $produtor = Fornecedor::factory()->for($empresa)->create();
        $transportador = Fornecedor::factory()->for($empresa)->create(['tipo' => 'transportador']);
        $this->logarNaEmpresa($empresa);
        $url = "/api/empresas/{$empresa->id}/lancamentos";
        $dados = ['periodo_inicio' => '2026-12-01', 'periodo_fim' => '2026-12-07', 'quantidade_litros' => 100, 'preco_litro' => 2.5];

        $this->postJson($url, [...$dados, 'fornecedor_id' => $transportador->id])
            ->assertUnprocessable()->assertJsonValidationErrors('fornecedor_id');
        $this->postJson($url, [...$dados, 'fornecedor_id' => $produtor->id])->assertCreated();
    }

    public function test_despesa_vincula_qualquer_pessoa_como_favorecido_mas_abate_so_de_produtor(): void
    {
        $empresa = Empresa::factory()->create();
        $produtor = Fornecedor::factory()->for($empresa)->create();
        $funcionario = Fornecedor::factory()->for($empresa)->create(['tipo' => 'funcionario']);
        $externa = Fornecedor::factory()->create(['tipo' => 'cliente']);
        $operacional = CategoriaDespesa::factory()->for($empresa)->create();
        $deFornecedor = CategoriaDespesa::factory()->for($empresa)->create(['tipo' => 'fornecedor']);
        $this->logarNaEmpresa($empresa);
        $url = "/api/empresas/{$empresa->id}/despesas";
        $dados = ['descricao' => 'Diária', 'valor' => 80, 'data_competencia' => '2026-12-01', 'status' => 'pendente'];

        $this->postJson($url, [...$dados, 'categoria_id' => $operacional->id, 'pessoa_id' => $funcionario->id])
            ->assertCreated()->assertJsonPath('pessoa_id', $funcionario->id)->assertJsonPath('fornecedor_id', null);
        $this->postJson($url, [...$dados, 'categoria_id' => $operacional->id, 'pessoa_id' => $externa->id])
            ->assertUnprocessable()->assertJsonValidationErrors('pessoa_id');

        // Abatimento no fechamento do leite: só de produtor.
        $this->postJson($url, [...$dados, 'categoria_id' => $deFornecedor->id, 'fornecedor_id' => $funcionario->id])
            ->assertUnprocessable()->assertJsonValidationErrors('fornecedor_id');
        $this->postJson($url, [...$dados, 'categoria_id' => $deFornecedor->id, 'fornecedor_id' => $produtor->id, 'pessoa_id' => $produtor->id])
            ->assertCreated();
    }

    public function test_produtor_com_movimentos_nao_muda_de_tipo(): void
    {
        $empresa = Empresa::factory()->create();
        $produtor = Fornecedor::factory()->for($empresa)->create();
        $novo = Fornecedor::factory()->for($empresa)->create();
        $empresa->lancamentos()->create([
            'fornecedor_id' => $produtor->id, 'periodo_inicio' => '2026-12-01', 'periodo_fim' => '2026-12-07',
            'quantidade_litros' => 100, 'preco_litro' => 2.5,
        ]);
        $this->logarNaEmpresa($empresa);
        $base = "/api/empresas/{$empresa->id}/fornecedores";
        $campos = fn (Fornecedor $f) => ['codigo' => $f->codigo, 'nome' => $f->nome, 'preco_litro' => 2.5, 'ativo' => true];

        $this->putJson("{$base}/{$produtor->id}", [...$campos($produtor), 'tipo' => 'cliente'])->assertUnprocessable();
        $this->assertDatabaseHas('fornecedores', ['id' => $produtor->id, 'tipo' => 'produtor']);

        $this->putJson("{$base}/{$novo->id}", [...$campos($novo), 'tipo' => 'cliente'])->assertOk()->assertJsonPath('tipo', 'cliente');
    }
}
