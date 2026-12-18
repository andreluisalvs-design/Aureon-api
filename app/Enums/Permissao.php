<?php

namespace App\Enums;

/**
 * Catálogo das permissões que o administrador concede, por empresa, aos perfis
 * operador e consulta. Administrador e master sempre têm todas.
 */
enum Permissao: string
{
    case IncluirFornecedores = 'incluir_fornecedores';
    case EditarFornecedores = 'editar_fornecedores';
    case IncluirLancamentos = 'incluir_lancamentos';
    case AlterarLancamentos = 'alterar_lancamentos';
    case PagarLancamentos = 'pagar_lancamentos';
    case IncluirDespesas = 'incluir_despesas';
    case AlterarDespesas = 'alterar_despesas';
    case RegistrarPagamentos = 'registrar_pagamentos';
    case RegistrarVendas = 'registrar_vendas';
    case CadastrarProdutos = 'cadastrar_produtos';
    case AutorizarAbatimentos = 'autorizar_abatimentos';
    case ConsultarFechamentos = 'consultar_fechamentos';
    case EfetivarFechamentos = 'efetivar_fechamentos';
    case VisualizarDadosBancariosFornecedores = 'visualizar_dados_bancarios_fornecedores';
    case VisualizarContasBancarias = 'visualizar_contas_bancarias';
    case VisualizarCentrosCustos = 'visualizar_centros_custos';
    case ConferirCheques = 'conferir_cheques';
    case VisualizarDocumentosCheques = 'visualizar_documentos_cheques';

    /** Perfis cujas permissões o administrador configura. */
    public const PERFIS_CONFIGURAVEIS = ['operador', 'consulta'];

    public function nome(): string
    {
        return match ($this) {
            self::IncluirFornecedores => 'Incluir pessoas',
            self::EditarFornecedores => 'Editar pessoas',
            self::VisualizarDadosBancariosFornecedores => 'Visualizar dados bancários de pessoas',
            self::VisualizarContasBancarias => 'Visualizar contas bancárias',
            self::VisualizarCentrosCustos => 'Visualizar centros de custos',
            self::IncluirLancamentos => 'Incluir lançamentos',
            self::AlterarLancamentos => 'Alterar e excluir lançamentos salvos',
            self::PagarLancamentos => 'Registrar pagamento de lançamentos',
            self::IncluirDespesas => 'Incluir despesas',
            self::AlterarDespesas => 'Alterar despesas salvas',
            self::RegistrarPagamentos => 'Registrar pagamento de despesas',
            self::RegistrarVendas => 'Registrar vendas',
            self::CadastrarProdutos => 'Cadastrar produtos',
            self::ConferirCheques => 'Conferir cheques',
            self::VisualizarDocumentosCheques => 'Ver CPF/CNPJ completo nos cheques',
            self::AutorizarAbatimentos => 'Autorizar abatimentos manuais',
            self::ConsultarFechamentos => 'Consultar fechamentos',
            self::EfetivarFechamentos => 'Efetivar fechamentos',
        };
    }

    public function descricao(): string
    {
        return match ($this) {
            self::IncluirFornecedores => 'Cadastrar produtores, fornecedores, clientes e demais pessoas.',
            self::EditarFornecedores => 'Mudar dados, tipo, preço por litro e situação dos cadastros.',
            self::VisualizarDadosBancariosFornecedores => 'Consultar PIX e dados bancários no cadastro de pessoas.',
            self::VisualizarContasBancarias => 'Consultar as contas da empresa com os dados bancários mascarados.',
            self::VisualizarCentrosCustos => 'Consultar os centros de custos da empresa.',
            self::IncluirLancamentos => 'Registrar os litros entregues por período.',
            self::AlterarLancamentos => 'Corrigir ou excluir lançamentos já registrados.',
            self::PagarLancamentos => 'Informar o pagamento ao produtor (data, forma, banco, cidade e assinatura) e desfazê-lo.',
            self::IncluirDespesas => 'Registrar novas despesas.',
            self::AlterarDespesas => 'Corrigir ou cancelar despesas já registradas. Mudanças no pagamento exigem permissão adicional.',
            self::RegistrarPagamentos => 'Registrar e corrigir pagamentos. Desfazer um pagamento também exige permissão para alterar a despesa.',
            self::RegistrarVendas => 'Incluir, corrigir, receber e cancelar vendas de produtos.',
            self::CadastrarProdutos => 'Incluir produtos, mudar nome, preço sugerido e situação.',
            self::ConferirCheques => 'Cadastrar e corrigir cheques, marcar como compensados ou devolvidos e excluí-los.',
            self::VisualizarDocumentosCheques => 'Sem esta permissão o CPF/CNPJ do dono do cheque aparece mascarado.',
            self::AutorizarAbatimentos => 'Autorizar ou revogar o abatimento de despesas de confirmação manual.',
            self::ConsultarFechamentos => 'Ver prévias, histórico e valores pagos nos fechamentos.',
            self::EfetivarFechamentos => 'Efetivar o fechamento mensal. Exige consultar fechamentos.',
        };
    }

    public function grupo(): string
    {
        return match ($this) {
            self::IncluirFornecedores, self::EditarFornecedores, self::VisualizarDadosBancariosFornecedores => 'Pessoas',
            self::IncluirLancamentos, self::AlterarLancamentos, self::PagarLancamentos => 'Lançamentos',
            self::IncluirDespesas, self::AlterarDespesas, self::RegistrarPagamentos, self::AutorizarAbatimentos => 'Despesas',
            self::RegistrarVendas, self::CadastrarProdutos => 'Vendas',
            self::ConferirCheques, self::VisualizarDocumentosCheques => 'Cheques',
            self::ConsultarFechamentos, self::EfetivarFechamentos => 'Fechamento mensal',
            self::VisualizarContasBancarias, self::VisualizarCentrosCustos => 'Financeiro',
        };
    }

    /** Permissão que precisa estar concedida junto com esta. */
    public function exige(): ?self
    {
        return match ($this) {
            self::EfetivarFechamentos => self::ConsultarFechamentos,
            default => null,
        };
    }

    /**
     * Permissões com que cada perfil configurável começa numa empresa nova.
     *
     * @return array<string, list<self>>
     */
    public static function padroes(): array
    {
        return [
            'operador' => [
                self::IncluirFornecedores,
                self::EditarFornecedores,
                self::IncluirLancamentos,
                self::IncluirDespesas,
                self::RegistrarPagamentos,
            ],
            'consulta' => [
                self::ConsultarFechamentos,
            ],
        ];
    }

    /** @return list<string> */
    public static function valores(): array
    {
        return array_column(self::cases(), 'value');
    }
}
