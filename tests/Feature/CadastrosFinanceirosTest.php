<?php

namespace Tests\Feature;

use App\Enums\Permissao;
use App\Models\Banco;
use App\Models\Empresa;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CadastrosFinanceirosTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;

    private string $base;

    protected function setUp(): void
    {
        parent::setUp();
        $this->empresa = Empresa::factory()->create();
        $this->base = "/api/empresas/{$this->empresa->id}";
    }

    public function test_cadastra_multiplas_contas_e_valida_cpf_e_cnpj(): void
    {
        $vinculo = $this->vinculo($this->empresa);
        $this->logarComoMaster();

        $dados = $this->dadosConta($vinculo);
        $this->postJson("{$this->base}/contas-bancarias", $dados)
            ->assertCreated()->assertJsonPath('cpf_cnpj', '52998224725')->assertJsonPath('agencia', '0012');

        $this->postJson("{$this->base}/contas-bancarias", [
            ...$dados, 'numero' => '00004321', 'cpf_cnpj' => '11.222.333/0001-81',
        ])->assertCreated()->assertJsonPath('cpf_cnpj', '11222333000181');

        foreach (['529.982.247-26', '11.222.333/0001-82', '111.111.111-11'] as $invalido) {
            $this->postJson("{$this->base}/contas-bancarias", [...$dados, 'cpf_cnpj' => $invalido])
                ->assertUnprocessable()->assertJsonValidationErrors('cpf_cnpj');
        }

        $this->assertDatabaseCount('contas_bancarias', 2);
    }

    public function test_leitura_delegada_mascarada_e_isolada_da_outra_empresa(): void
    {
        $outra = Empresa::factory()->create();
        $this->logarComoMaster();
        $dados = $this->dadosConta($this->vinculo($this->empresa));
        $id = $this->postJson("{$this->base}/contas-bancarias", $dados)->assertCreated()->json('id');
        $externa = $this->postJson("/api/empresas/{$outra->id}/contas-bancarias", $this->dadosConta($this->vinculo($outra)))
            ->assertCreated()->json('id');
        $centro = $this->postJson("{$this->base}/centros-custos", $this->dadosCentro($id))->assertCreated()->json('id');

        $usuario = $this->logarNaEmpresa($this->empresa, 'consulta');
        $usuario->empresas()->attach($outra, ['perfil' => 'consulta', 'ativo' => true]);
        $this->getJson("{$this->base}/contas-bancarias")->assertForbidden();
        $this->getJson("{$this->base}/centros-custos")->assertForbidden();

        $this->empresa->definirPermissoes('consulta', [Permissao::VisualizarCentrosCustos]);
        $this->getJson("{$this->base}/centros-custos/{$centro}")->assertOk()->assertJsonPath('conta', $dados['identificacao'])
            ->assertJsonMissingPath('cpf_cnpj')->assertJsonMissingPath('numero');
        $this->getJson("{$this->base}/contas-bancarias")->assertForbidden();

        $this->empresa->definirPermissoes('consulta', [Permissao::VisualizarContasBancarias, Permissao::VisualizarCentrosCustos]);
        $this->getJson("{$this->base}/contas-bancarias/{$id}")->assertOk()
            ->assertJsonPath('numero', '••••34')->assertJsonPath('cpf_cnpj', '••••25')
            ->assertJsonMissingPath('observacoes')->assertJsonMissingPath('titular')->assertJsonMissingPath('digito');
        $this->getJson("{$this->base}/contas-bancarias")->assertOk()->assertJsonPath('0.agencia', '••••')
            ->assertJsonMissingPath('0.observacoes');
        $this->putJson("{$this->base}/contas-bancarias/{$id}", $dados)->assertForbidden();
        $this->putJson("{$this->base}/centros-custos/{$centro}", $this->dadosCentro($id))->assertForbidden();
        $this->getJson("{$this->base}/contas-bancarias/{$externa}")->assertNotFound();
        $this->getJson("/api/empresas/{$outra->id}/contas-bancarias/{$externa}")->assertForbidden();
    }

    public function test_bloqueia_vinculos_imutaveis_e_inativacao_com_dependencias_ativas(): void
    {
        $vinculo = $this->vinculo($this->empresa);
        $outroVinculo = $this->vinculo($this->empresa);
        $this->logarNaEmpresa($this->empresa);
        $dados = $this->dadosConta($vinculo);
        $id = $this->postJson("{$this->base}/contas-bancarias", $dados)->assertCreated()->json('id');
        $outraConta = $this->postJson("{$this->base}/contas-bancarias", $this->dadosConta($outroVinculo))->assertCreated()->json('id');
        $centro = $this->dadosCentro($id);
        $centroId = $this->postJson("{$this->base}/centros-custos", $centro)->assertCreated()->assertJsonPath('codigo', 'ADM')->json('id');
        $banco = $this->empresa->bancos()->findOrFail($vinculo)->banco_id;

        $this->putJson("{$this->base}/contas-bancarias/{$id}", [...$dados, 'empresa_banco_id' => $outroVinculo])->assertUnprocessable();
        $this->putJson("{$this->base}/contas-bancarias/{$id}", [...$dados, 'numero' => '999'])->assertUnprocessable();
        $this->putJson("{$this->base}/centros-custos/{$centroId}", [...$centro, 'conta_bancaria_id' => $outraConta])->assertUnprocessable();
        $this->postJson("{$this->base}/centros-custos", [...$centro, 'codigo' => ' ADM '])->assertUnprocessable()->assertJsonValidationErrors('codigo');
        $this->putJson("{$this->base}/bancos/{$banco}", ['ativo' => false])->assertUnprocessable();
        $this->putJson("{$this->base}/contas-bancarias/{$id}", [...$dados, 'ativo' => false])->assertUnprocessable();

        $this->putJson("{$this->base}/centros-custos/{$centroId}", [...$centro, 'ativo' => false])->assertOk();
        $this->putJson("{$this->base}/contas-bancarias/{$id}", [...$dados, 'ativo' => false])->assertOk();
        $this->putJson("{$this->base}/bancos/{$banco}", ['ativo' => false])->assertOk();
        $this->putJson("{$this->base}/contas-bancarias/{$id}", $dados)->assertUnprocessable();
        $this->putJson("{$this->base}/centros-custos/{$centroId}", $centro)->assertUnprocessable();
        $this->getJson("{$this->base}/centros-custos/{$centroId}")->assertOk()->assertJsonPath('conta_bancaria_id', $id);
    }

    public function test_rejeita_banco_inativo_ou_nao_habilitado_e_vinculos_de_outra_empresa(): void
    {
        $outra = Empresa::factory()->create();
        $externo = $this->vinculo($outra);
        $inativo = $this->vinculo($this->empresa, bancoAtivo: false);
        $desabilitado = $this->vinculo($this->empresa, habilitado: false);
        $this->logarComoMaster();
        foreach ([$externo, $inativo, $desabilitado] as $vinculo) {
            $this->postJson("{$this->base}/contas-bancarias", $this->dadosConta($vinculo))->assertUnprocessable();
        }

        $conta = $this->postJson("/api/empresas/{$outra->id}/contas-bancarias", $this->dadosConta($externo))
            ->assertCreated()->json('id');
        $this->postJson("{$this->base}/centros-custos", $this->dadosCentro($conta))->assertUnprocessable();

        $this->expectException(QueryException::class);
        $this->expectExceptionCode('23503');
        $this->empresa->centrosCustos()->create($this->dadosCentro($conta));
    }

    private function vinculo(Empresa $empresa, bool $bancoAtivo = true, bool $habilitado = true): string
    {
        $banco = Banco::factory()->create(['ativo' => $bancoAtivo]);

        return $empresa->bancos()->create(['banco_id' => $banco->id, 'ativo' => $habilitado])->id;
    }

    private function dadosConta(string $vinculo): array
    {
        return [
            'empresa_banco_id' => $vinculo, 'identificacao' => 'Conta principal', 'agencia' => '0012',
            'numero' => '00001234', 'digito' => 'X', 'tipo' => 'corrente', 'titular' => 'Titular fictício',
            'cpf_cnpj' => '529.982.247-25', 'observacoes' => 'Observação privada', 'ativo' => true,
        ];
    }

    private function dadosCentro(string $conta): array
    {
        return ['conta_bancaria_id' => $conta, 'codigo' => 'adm', 'nome' => 'Administração', 'ativo' => true];
    }
}
