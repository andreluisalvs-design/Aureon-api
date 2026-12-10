<?php

namespace App\Relatorios;

use App\Enums\Permissao;
use App\Models\CategoriaDespesa;
use App\Models\Empresa;
use App\Models\Fornecedor;
use App\Services\FechamentoService;
use App\Services\PainelService;
use Carbon\CarbonImmutable;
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
     * Filtros do formulário. Tipos: data, select (com opcoes), fornecedor, categoria.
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
    protected function filtroFornecedor(Empresa $empresa, ?string $id): array
    {
        $fornecedor = $id ? Fornecedor::where('empresa_id', $empresa->id)->find($id) : null;

        return ['rotulo' => 'Fornecedor', 'valor' => $fornecedor ? "{$fornecedor->codigo} - {$fornecedor->nome}" : 'Todos'];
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
}
