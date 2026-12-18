<?php

use App\Http\Controllers\Api\AbatimentoDespesaController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BancoController;
use App\Http\Controllers\Api\CategoriaDespesaController;
use App\Http\Controllers\Api\CentroCustoController;
use App\Http\Controllers\Api\ChequeController;
use App\Http\Controllers\Api\ContaBancariaController;
use App\Http\Controllers\Api\DespesaController;
use App\Http\Controllers\Api\EmpresaBancoController;
use App\Http\Controllers\Api\EmpresaController;
use App\Http\Controllers\Api\FechamentoController;
use App\Http\Controllers\Api\FormaPagamentoController;
use App\Http\Controllers\Api\FornecedorController;
use App\Http\Controllers\Api\LancamentoController;
use App\Http\Controllers\Api\PagamentoDespesaController;
use App\Http\Controllers\Api\PagamentoLancamentoController;
use App\Http\Controllers\Api\PainelController;
use App\Http\Controllers\Api\PermissaoPerfilController;
use App\Http\Controllers\Api\ProdutoController;
use App\Http\Controllers\Api\ReciboLancamentoController;
use App\Http\Controllers\Api\ReciboVendaController;
use App\Http\Controllers\Api\RelatorioController;
use App\Http\Controllers\Api\TipoPessoaController;
use App\Http\Controllers\Api\UsuarioController;
use App\Http\Controllers\Api\VendaController;
use Illuminate\Support\Facades\Route;

Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');

Route::middleware(['auth:sanctum'])->group(function () {
    Route::post('logout', [AuthController::class, 'logout']);
    Route::get('me', [AuthController::class, 'me']);

    // Catálogo global de bancos
    Route::get('bancos', [BancoController::class, 'index']);
    Route::middleware('can:master')->group(function () {
        Route::post('bancos', [BancoController::class, 'store']);
        Route::put('bancos/{banco}', [BancoController::class, 'update']);

        // Cadastro global de empresas
        Route::apiResource('empresas', EmpresaController::class);

        // Cadastro global de usuários (sem exclusão: inativa-se)
        Route::apiResource('usuarios', UsuarioController::class)->except('destroy');
        Route::get('painel/empresas', [PainelController::class, 'empresas']);
    });

    /** Middleware que exige uma permissão do catálogo (o literal vai entre aspas para o `can`). */
    $permissao = fn (string $chave): string => "can:executar,empresa,'{$chave}'";

    // Tudo abaixo é isolado por empresa
    Route::prefix('empresas/{empresa}')
        ->middleware('can:acessar,empresa')
        ->group(function () use ($permissao) {
            // Leitura: qualquer usuário com acesso à empresa
            Route::get('painel', [PainelController::class, 'show']);

            // Relatórios: abertos a quem acessa a empresa (alguns exigem permissão própria)
            Route::get('relatorios', [RelatorioController::class, 'index']);
            Route::get('relatorios/{relatorio}', [RelatorioController::class, 'show']);
            Route::get('tipos-pessoa', [TipoPessoaController::class, 'index']);
            Route::get('fornecedores', [FornecedorController::class, 'index']);
            Route::get('fornecedores/{fornecedor}', [FornecedorController::class, 'show']);
            Route::get('lancamentos', [LancamentoController::class, 'index']);
            Route::get('lancamentos/{lancamento}', [LancamentoController::class, 'show']);
            Route::get('lancamentos/{lancamento}/recibo', [ReciboLancamentoController::class, 'show'])->whereUuid('lancamento');
            Route::get('lancamentos/{lancamento}/pagamento', [PagamentoLancamentoController::class, 'show'])->whereUuid('lancamento');
            Route::get('lancamentos/{lancamento}/pagamento/calculo', [PagamentoLancamentoController::class, 'calculo'])->whereUuid('lancamento');
            Route::get('despesas', [DespesaController::class, 'index']);
            Route::get('despesas/{despesa}', [DespesaController::class, 'show']);
            Route::get('categorias-despesas', [CategoriaDespesaController::class, 'index']);
            Route::get('produtos', [ProdutoController::class, 'index']);
            Route::get('vendas', [VendaController::class, 'index']);
            Route::get('vendas/{venda}', [VendaController::class, 'show'])->whereUuid('venda');
            Route::get('vendas/{venda}/recibo', [ReciboVendaController::class, 'show'])->whereUuid('venda');
            Route::get('formas-pagamento', [FormaPagamentoController::class, 'index']);
            Route::get('cheques', [ChequeController::class, 'index']);
            Route::get('cheques/{cheque}', [ChequeController::class, 'show'])->whereUuid('cheque');
            Route::get('bancos', [EmpresaBancoController::class, 'index']);
            Route::middleware($permissao('visualizar_contas_bancarias'))->group(function () {
                Route::get('contas-bancarias', [ContaBancariaController::class, 'index']);
                Route::get('contas-bancarias/{conta}', [ContaBancariaController::class, 'show'])->whereUuid('conta');
            });
            Route::middleware($permissao('visualizar_centros_custos'))->group(function () {
                Route::get('centros-custos', [CentroCustoController::class, 'index']);
                Route::get('centros-custos/{centro}', [CentroCustoController::class, 'show'])->whereUuid('centro');
            });

            // Ações liberadas por permissão: administrador e master sempre; operador e
            // consulta conforme o que o administrador concedeu ao perfil na empresa.
            Route::post('fornecedores', [FornecedorController::class, 'store'])
                ->middleware($permissao('incluir_fornecedores'));
            Route::put('fornecedores/{fornecedor}', [FornecedorController::class, 'update'])
                ->middleware($permissao('editar_fornecedores'));
            Route::delete('fornecedores/{fornecedor}/precos/{preco}', [FornecedorController::class, 'excluirPreco'])
                ->whereUuid(['fornecedor', 'preco'])
                ->middleware($permissao('editar_fornecedores'));
            Route::post('lancamentos', [LancamentoController::class, 'store'])
                ->middleware($permissao('incluir_lancamentos'));
            Route::put('lancamentos/{lancamento}', [LancamentoController::class, 'update'])
                ->middleware($permissao('alterar_lancamentos'));
            Route::delete('lancamentos/{lancamento}', [LancamentoController::class, 'destroy'])
                ->middleware($permissao('alterar_lancamentos'));
            Route::put('lancamentos/{lancamento}/pagamento', [PagamentoLancamentoController::class, 'update'])
                ->whereUuid('lancamento')->middleware($permissao('pagar_lancamentos'));
            Route::delete('lancamentos/{lancamento}/pagamento', [PagamentoLancamentoController::class, 'destroy'])
                ->whereUuid('lancamento')->middleware($permissao('pagar_lancamentos'));
            Route::post('despesas', [DespesaController::class, 'store'])
                ->middleware($permissao('incluir_despesas'));
            Route::put('despesas/{despesa}', [DespesaController::class, 'update'])
                ->middleware($permissao('alterar_despesas'));
            Route::put('despesas/{despesa}/pagamento', [PagamentoDespesaController::class, 'update'])
                ->middleware($permissao('registrar_pagamentos'));
            Route::put('despesas/{despesa}/abatimento', [AbatimentoDespesaController::class, 'update'])
                ->middleware($permissao('autorizar_abatimentos'));
            Route::middleware($permissao('registrar_vendas'))->group(function () {
                Route::post('vendas', [VendaController::class, 'store']);
                Route::put('vendas/{venda}', [VendaController::class, 'update'])->whereUuid('venda');
                Route::post('vendas/{venda}/cancelar', [VendaController::class, 'cancelar'])->whereUuid('venda');
                Route::put('vendas/{venda}/recebimento', [VendaController::class, 'receber'])->whereUuid('venda');
            });
            Route::middleware($permissao('conferir_cheques'))->group(function () {
                Route::post('cheques', [ChequeController::class, 'store']);
                Route::put('cheques/{cheque}', [ChequeController::class, 'update'])->whereUuid('cheque');
                Route::put('cheques/{cheque}/compensacao', [ChequeController::class, 'compensacao'])->whereUuid('cheque');
                Route::put('cheques/{cheque}/devolucao', [ChequeController::class, 'devolucao'])->whereUuid('cheque');
                Route::delete('cheques/{cheque}', [ChequeController::class, 'destroy'])->whereUuid('cheque');
            });
            Route::middleware($permissao('cadastrar_produtos'))->group(function () {
                Route::post('produtos', [ProdutoController::class, 'store']);
                Route::put('produtos/{produto}', [ProdutoController::class, 'update'])->whereUuid('produto');
            });

            // Configurações e permissões dos perfis: administrador (ou master)
            Route::middleware('can:administrar,empresa')->group(function () {
                Route::post('categorias-despesas', [CategoriaDespesaController::class, 'store']);
                Route::post('tipos-pessoa', [TipoPessoaController::class, 'store']);
                Route::put('tipos-pessoa/{tipo}', [TipoPessoaController::class, 'update'])->whereUuid('tipo');
                Route::delete('tipos-pessoa/{tipo}', [TipoPessoaController::class, 'destroy'])->whereUuid('tipo');
                Route::put('categorias-despesas/{categoria}', [CategoriaDespesaController::class, 'update']);
                Route::post('formas-pagamento', [FormaPagamentoController::class, 'store']);
                Route::put('formas-pagamento/{forma}', [FormaPagamentoController::class, 'update']);
                Route::put('bancos/{banco}', [EmpresaBancoController::class, 'update']);
                Route::post('contas-bancarias', [ContaBancariaController::class, 'store']);
                Route::put('contas-bancarias/{conta}', [ContaBancariaController::class, 'update'])->whereUuid('conta');
                Route::post('centros-custos', [CentroCustoController::class, 'store']);
                Route::put('centros-custos/{centro}', [CentroCustoController::class, 'update'])->whereUuid('centro');
                Route::get('permissoes', [PermissaoPerfilController::class, 'index']);
                Route::put('permissoes', [PermissaoPerfilController::class, 'update']);
            });

            // Fechamento mensal
            Route::middleware($permissao('consultar_fechamentos'))->group(function () {
                Route::get('fechamentos', [FechamentoController::class, 'index']);
                Route::get('fechamentos/previa', [FechamentoController::class, 'previa']);
                Route::get('fechamentos/{fechamento}', [FechamentoController::class, 'show']);
            });
            Route::post('fechamentos', [FechamentoController::class, 'store'])
                ->middleware($permissao('efetivar_fechamentos'));
        });
});
