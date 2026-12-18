<?php

namespace App\Relatorios;

use App\Enums\Permissao;
use App\Models\CategoriaDespesa;
use App\Models\CentroCusto;
use App\Models\Empresa;
use App\Models\FormaPagamento;
use App\Models\Fornecedor;
use App\Models\Produto;
use App\Services\FechamentoService;
use App\Services\PainelService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Base dos relatórios. Cada relatório declara seus filtros (o front monta o
 * formulário a partir deles), as regras de validação e como gera o resultado.
 */
abstract class Relatorio
{
    /** Identificador usado na URL (ex.: producao-fornecedores). */
    abstract public function chave(): string;

    abstract public function titulo(): string;

    abstract public function descricao(): string;

    /** Agrupamento no menu: Produção, Financeiro, Fechamento ou Cadastros. */
    abstract public function grupo(): string;

    /**
     * Filtros do formulário. Tipos: data, select (com opcoes), produtor, pessoa,
     * categoria e centro (as opções destes quatro o front busca na API).
     *
     * @return list<array<string, mixed>>
     */
    abstract public function filtros(Empresa $empresa): array;

    /**
     * @return array<string, mixed>
     */
    abstract public function regras(Empresa $empresa): array;

    /**
     * @param  array<string, mixed>  $filtros  Filtros já validados.
     */
    abstract public function gerar(Empresa $empresa, array $filtros): Resultado;

    /** Permissão exigida além do acesso à empresa (null: todos os perfis). */
    public function permissao(): ?Permissao
    {
        return null;
    }

    /**
     * @return array<string, mixed>
     */
    public function paraCatalogo(Empresa $empresa): array
    {
        return [
            'chave' => $this->chave(),
            'titulo' => $this->titulo(),
            'descricao' => $this->descricao(),
            'grupo' => $this->grupo(),
            'filtros' => $this->filtros($empresa),
        ];
    }

    // ----- Auxiliares comuns -----

    /**
     * Início e fim do ciclo atual (dia 26 do mês anterior ao dia 25).
     *
     * @return array{0: string, 1: string}
     */
    protected function cicloAtual(): array
    {
        $competencia = app(PainelService::class)->competenciaDe(CarbonImmutable::now(FechamentoService::FUSO));

        return app(FechamentoService::class)->periodo($competencia);
    }

    /**
     * Filtros de período com o ciclo atual como padrão.
     *
     * @return list<array<string, mixed>>
     */
    protected function filtrosPeriodo(string $rotuloInicio = 'De', string $rotuloFim = 'Até'): array
    {
        [$inicio, $fim] = $this->cicloAtual();

        return [
            ['chave' => 'inicio', 'rotulo' => $rotuloInicio, 'tipo' => 'data', 'obrigatorio' => true, 'padrao' => $inicio],
            ['chave' => 'fim', 'rotulo' => $rotuloFim, 'tipo' => 'data', 'obrigatorio' => true, 'padrao' => $fim],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function regrasPeriodo(): array
    {
        return [
            'inicio' => ['required', 'date_format:Y-m-d'],
            'fim' => ['required', 'date_format:Y-m-d', 'after_or_equal:inicio'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function regraFornecedor(Empresa $empresa): array
    {
        return ['nullable', 'uuid', Rule::exists('fornecedores', 'id')->where('empresa_id', $empresa->id)];
    }

    /**
     * @return array<string, mixed>
     */
    protected function regraCategoria(Empresa $empresa): array
    {
        return ['nullable', 'uuid', Rule::exists('categorias_despesas', 'id')->where('empresa_id', $empresa->id)];
    }

    protected function data(?string $iso): string
    {
        return $iso ? CarbonImmutable::parse($iso)->format('d/m/Y') : '—';
    }

    /**
     * @return array{rotulo: string, valor: string}
     */
    protected function filtroPeriodo(array $filtros, string $rotulo = 'Período'): array
    {
        return ['rotulo' => $rotulo, 'valor' => $this->data($filtros['inicio']).' a '.$this->data($filtros['fim'])];
    }

    /**
     * @return array{rotulo: string, valor: string}
     */
    protected function filtroFornecedor(Empresa $empresa, ?string $id, string $rotulo = 'Produtor'): array
    {
        $fornecedor = $id ? Fornecedor::where('empresa_id', $empresa->id)->find($id) : null;

        return ['rotulo' => $rotulo, 'valor' => $fornecedor ? "{$fornecedor->codigo} - {$fornecedor->nome}" : 'Todos'];
    }

    // ----- Pessoas e centros de custos -----

    /** Valor do filtro de centro que pede só o que não tem centro. */
    protected const SEM_CENTRO = 'sem';

    /**
     * Filtro de produtor de leite (o front lista só pessoas do tipo produtor).
     *
     * @return array<string, mixed>
     */
    protected function campoProdutor(): array
    {
        return ['chave' => 'fornecedor_id', 'rotulo' => 'Produtor', 'tipo' => 'produtor'];
    }

    /**
     * Filtro de qualquer pessoa cadastrada.
     *
     * @return array<string, mixed>
     */
    protected function campoPessoa(): array
    {
        return ['chave' => 'pessoa_id', 'rotulo' => 'Pessoa', 'tipo' => 'pessoa'];
    }

    /**
     * @return array<string, mixed>
     */
    protected function campoTipoPessoa(Empresa $empresa): array
    {
        return [
            'chave' => 'tipo_pessoa',
            'rotulo' => 'Tipo de pessoa',
            'tipo' => 'select',
            'opcoes' => $this->opcoes(['' => 'Todos os tipos', ...$this->nomesTiposPessoa($empresa)]),
            'padrao' => '',
        ];
    }

    /**
     * Nome de cada tipo de pessoa da empresa, pela chave.
     *
     * @return array<string, string>
     */
    protected function nomesTiposPessoa(Empresa $empresa): array
    {
        return $empresa->tiposPessoa()->pluck('nome', 'chave')->all();
    }

    /**
     * Filtro de centro de custos (o front lista os centros e a opção "sem centro").
     *
     * @return array<string, mixed>
     */
    protected function campoCentro(): array
    {
        return ['chave' => 'centro_custo_id', 'rotulo' => 'Centro de custos', 'tipo' => 'centro'];
    }

    /**
     * @return array<int, mixed>
     */
    protected function regraTipoPessoa(Empresa $empresa): array
    {
        return ['nullable', Rule::in(array_keys($this->nomesTiposPessoa($empresa)))];
    }

    /**
     * Aceita "sem" (sem centro) ou um centro desta empresa.
     *
     * @return array<int, mixed>
     */
    protected function regraCentro(Empresa $empresa): array
    {
        return [
            'nullable',
            'string',
            function (string $atributo, mixed $valor, \Closure $falhar) use ($empresa) {
                if ($valor === self::SEM_CENTRO) {
                    return;
                }

                $existe = is_string($valor) && Str::isUuid($valor)
                    && CentroCusto::where('empresa_id', $empresa->id)->whereKey($valor)->exists();

                if (! $existe) {
                    $falhar('Selecione um centro de custos cadastrado nesta empresa.');
                }
            },
        ];
    }

    /** Aplica o filtro de centro na coluna informada (ex.: l.centro_custo_id). */
    protected function aplicarCentro(Builder $consulta, string $coluna, ?string $centro): Builder
    {
        return match ($centro) {
            null, '' => $consulta,
            self::SEM_CENTRO => $consulta->whereNull($coluna),
            default => $consulta->where($coluna, $centro),
        };
    }

    /**
     * @return array{rotulo: string, valor: string}
     */
    protected function filtroCentro(Empresa $empresa, ?string $centro): array
    {
        $valor = match ($centro) {
            null, '' => 'Todos',
            self::SEM_CENTRO => 'Sem centro de custos',
            default => ($c = CentroCusto::where('empresa_id', $empresa->id)->find($centro)) ? "{$c->codigo} - {$c->nome}" : 'Todos',
        };

        return ['rotulo' => 'Centro de custos', 'valor' => $valor];
    }

    /**
     * @return array{rotulo: string, valor: string}
     */
    protected function filtroTipoPessoa(Empresa $empresa, ?string $tipo): array
    {
        return ['rotulo' => 'Tipo de pessoa', 'valor' => $this->nomesTiposPessoa($empresa)[$tipo ?? ''] ?? 'Todos'];
    }

    /** "CODIGO - Nome" do centro, ou travessão quando não há centro. */
    protected function nomeCentro(?string $codigo, ?string $nome): string
    {
        return $codigo ? "{$codigo} - {$nome}" : '—';
    }

    /**
     * @return array{rotulo: string, valor: string}
     */
    protected function filtroCategoria(Empresa $empresa, ?string $id): array
    {
        $categoria = $id ? CategoriaDespesa::where('empresa_id', $empresa->id)->find($id) : null;

        return ['rotulo' => 'Categoria', 'valor' => $categoria?->nome ?? 'Todas'];
    }

    /**
     * Opções de um select a partir de valor => rótulo.
     *
     * @param  array<string, string>  $mapa
     * @return list<array{valor: string, rotulo: string}>
     */
    protected function opcoes(array $mapa): array
    {
        return collect($mapa)->map(fn (string $rotulo, string $valor) => ['valor' => $valor, 'rotulo' => $rotulo])->values()->all();
    }

    // ----- Vendas e pagamentos -----

    /** @return array<string, mixed> */
    protected function campoProduto(Empresa $empresa): array
    {
        $produtos = Produto::where('empresa_id', $empresa->id)->orderBy('nome')->pluck('nome', 'id')->all();

        return ['chave' => 'produto_id', 'rotulo' => 'Produto', 'tipo' => 'select', 'opcoes' => $this->opcoes(['' => 'Todos', ...$produtos]), 'padrao' => ''];
    }

    /** @return array<string, mixed> */
    protected function campoForma(Empresa $empresa): array
    {
        $formas = FormaPagamento::where('empresa_id', $empresa->id)->orderBy('nome')->pluck('nome', 'id')->all();

        return ['chave' => 'forma_pagamento_id', 'rotulo' => 'Forma de pagamento', 'tipo' => 'select', 'opcoes' => $this->opcoes(['' => 'Todas', ...$formas]), 'padrao' => ''];
    }
}
