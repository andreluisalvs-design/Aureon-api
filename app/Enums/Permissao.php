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
    case IncluirDespesas = 'incluir_despesas';
    case AlterarDespesas = 'alterar_despesas';
    case RegistrarPagamentos = 'registrar_pagamentos';
    case AutorizarAbatimentos = 'autorizar_abatimentos';
    case ConsultarFechamentos = 'consultar_fechamentos';
    case EfetivarFechamentos = 'efetivar_fechamentos';

    /** Perfis cujas permissões o administrador configura. */
    public const PERFIS_CONFIGURAVEIS = ['operador', 'consulta'];

    public function nome(): string
    {
        return match ($this) {
            self::IncluirFornecedores => 'Incluir fornecedores',
            self::EditarFornecedores => 'Editar fornecedores',
            self::IncluirLancamentos => 'Incluir lançamentos',
            self::AlterarLancamentos => 'Alterar e excluir lançamentos salvos',
            self::IncluirDespesas => 'Incluir despesas',
            self::AlterarDespesas => 'Alterar despesas salvas',
            self::RegistrarPagamentos => 'Registrar pagamento de despesas',
            self::AutorizarAbatimentos => 'Autorizar abatimentos manuais',
            self::ConsultarFechamentos => 'Consultar fechamentos',
            self::EfetivarFechamentos => 'Efetivar fechamentos',
        };
    }

    public function descricao(): string
    {
        return match ($this) {
            self::IncluirFornecedores => 'Cadastrar novos produtores.',
            self::EditarFornecedores => 'Mudar dados, preço por litro e situação de fornecedores.',
            self::IncluirLancamentos => 'Registrar os litros entregues por período.',
            self::AlterarLancamentos => 'Corrigir ou excluir lançamentos já registrados.',
            self::IncluirDespesas => 'Registrar novas despesas.',
            self::AlterarDespesas => 'Corrigir despesas já registradas, inclusive desfazer pagamento e cancelar.',
            self::RegistrarPagamentos => 'Informar ou corrigir data e forma de pagamento, sem desfazer o pagamento.',
            self::AutorizarAbatimentos => 'Autorizar ou revogar o abatimento de despesas de confirmação manual.',
            self::ConsultarFechamentos => 'Ver prévias, histórico e valores pagos nos fechamentos.',
            self::EfetivarFechamentos => 'Efetivar o fechamento mensal. Exige consultar fechamentos.',
        };
    }

    public function grupo(): string
    {
        return match ($this) {
            self::IncluirFornecedores, self::EditarFornecedores => 'Fornecedores',
            self::IncluirLancamentos, self::AlterarLancamentos => 'Lançamentos',
            self::IncluirDespesas, self::AlterarDespesas, self::RegistrarPagamentos, self::AutorizarAbatimentos => 'Despesas',
            self::ConsultarFechamentos, self::EfetivarFechamentos => 'Fechamento mensal',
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
