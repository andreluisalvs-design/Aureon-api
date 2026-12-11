<?php

namespace Tests\Feature;

use App\Enums\Permissao;
use App\Models\Empresa;
use App\Models\Fornecedor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

class DadosBancariosFornecedoresTest extends TestCase
{
    use RefreshDatabase;

    private const MARCADOR = 'PIX-BANCARIO-FICTICIO-731';

    public function test_visualizacao_depende_da_concessao_na_empresa_correta(): void
    {
        $empresa = Empresa::factory()->create();
        $outra = Empresa::factory()->create();
        $fornecedor = Fornecedor::factory()->for($empresa)->create(['dados_bancarios' => self::MARCADOR]);
        $externo = Fornecedor::factory()->for($outra)->create(['dados_bancarios' => self::MARCADOR]);
        $url = "/api/empresas/{$empresa->id}/fornecedores";
        $permissao = Permissao::VisualizarDadosBancariosFornecedores;

        foreach (['operador', 'consulta'] as $perfil) {
            $usuario = $this->logarNaEmpresa($empresa, $perfil);
            $usuario->empresas()->attach($outra, ['perfil' => $perfil]);

            $this->getJson($url)->assertOk()->assertJsonPath('0.nome', $fornecedor->nome)
                ->assertJsonMissingPath('0.dados_bancarios');
            $this->getJson("{$url}/{$fornecedor->id}")->assertOk()->assertJsonMissingPath('dados_bancarios');

            $empresa->definirPermissoes($perfil, [$permissao]);
            $this->getJson($url)->assertOk()->assertJsonPath('0.dados_bancarios', self::MARCADOR);
            $this->getJson("{$url}/{$fornecedor->id}")->assertOk()->assertJsonPath('dados_bancarios', self::MARCADOR);
            $this->getJson("{$url}/{$externo->id}")->assertNotFound();
            $this->getJson("/api/empresas/{$outra->id}/fornecedores/{$externo->id}")
                ->assertOk()->assertJsonMissingPath('dados_bancarios');

            $empresa->definirPermissoes($perfil, []);
            $this->getJson($url)->assertOk()->assertJsonMissingPath('0.dados_bancarios');
        }
    }

    public function test_visualizar_nao_autoriza_gravar_ou_limpar_dados_bancarios(): void
    {
        $empresa = Empresa::factory()->create();
        $fornecedor = Fornecedor::factory()->for($empresa)->create(['dados_bancarios' => self::MARCADOR]);
        $url = "/api/empresas/{$empresa->id}/fornecedores";
        $dados = ['codigo' => 'NOVO', 'nome' => 'Fornecedor atualizado', 'preco_litro' => 2.5, 'ativo' => true];
        $this->logarNaEmpresa($empresa, 'operador');

        $this->postJson($url, [...$dados, 'dados_bancarios' => self::MARCADOR])->assertForbidden();
        $this->postJson($url, $dados)->assertCreated()->assertJsonMissingPath('dados_bancarios');
        $this->putJson("{$url}/{$fornecedor->id}", [...$dados, 'codigo' => $fornecedor->codigo])
            ->assertOk()->assertJsonMissingPath('dados_bancarios');

        $this->logarNaEmpresa($empresa, 'operador', [Permissao::VisualizarDadosBancariosFornecedores]);
        $dados['codigo'] = $fornecedor->codigo;
        $this->putJson("{$url}/{$fornecedor->id}", [...$dados, 'dados_bancarios' => 'Dados substitutos'])->assertForbidden();
        $this->putJson("{$url}/{$fornecedor->id}", [...$dados, 'dados_bancarios' => null])->assertForbidden();
        $this->putJson("{$url}/{$fornecedor->id}", $dados)->assertOk()->assertJsonPath('dados_bancarios', self::MARCADOR);
        $this->assertDatabaseHas('fornecedores', ['id' => $fornecedor->id, 'nome' => $dados['nome'], 'dados_bancarios' => self::MARCADOR]);
    }

    public function test_master_e_administrador_mantem_seus_escopos_de_leitura_e_escrita(): void
    {
        $empresa = Empresa::factory()->create();
        $url = "/api/empresas/{$empresa->id}/fornecedores";
        $dados = ['codigo' => 'EXEMPLO', 'nome' => 'Fornecedor de teste', 'preco_litro' => 2.5, 'ativo' => true];
        $this->logarNaEmpresa($empresa);
        $id = $this->postJson($url, [...$dados, 'dados_bancarios' => self::MARCADOR])
            ->assertCreated()->assertJsonPath('dados_bancarios', self::MARCADOR)->json('id');

        $this->logarComoMaster();
        $this->putJson("{$url}/{$id}", [...$dados, 'dados_bancarios' => null])
            ->assertOk()->assertJsonPath('dados_bancarios', null);
        $this->putJson("{$url}/{$id}", [...$dados, 'dados_bancarios' => self::MARCADOR])
            ->assertOk()->assertJsonPath('dados_bancarios', self::MARCADOR);

        $empresa->update(['ativa' => false]);
        $this->getJson("{$url}/{$id}")->assertOk()->assertJsonPath('dados_bancarios', self::MARCADOR);
        $this->putJson("{$url}/{$id}", [...$dados, 'dados_bancarios' => null])->assertForbidden();
        $this->logarNaEmpresa($empresa);
        $this->getJson("{$url}/{$id}")->assertForbidden();
    }

    public function test_relatorio_e_serializacao_padrao_excluem_dados_bancarios(): void
    {
        $empresa = Empresa::factory()->create();
        $fornecedor = Fornecedor::factory()->for($empresa)->create(['dados_bancarios' => self::MARCADOR]);
        $this->assertArrayNotHasKey('dados_bancarios', $fornecedor->toArray());
        $this->logarNaEmpresa($empresa);
        $url = "/api/empresas/{$empresa->id}/relatorios/fornecedores";

        $this->getJson($url)->assertOk()->assertJsonPath('linhas.0.fornecedor', $fornecedor->nome)
            ->assertDontSee(self::MARCADOR);
        $pdf = $this->get("{$url}?formato=pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringNotContainsString(self::MARCADOR, $pdf->getContent());

        $xlsx = $this->get("{$url}?formato=xlsx")->assertOk();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($xlsx->getFile()->getPathname()));
        $planilha = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        $this->assertStringNotContainsString(self::MARCADOR, $planilha);
    }
}
