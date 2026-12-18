<?php

namespace App\Relatorios\Tipos;

use App\Models\Empresa;
use App\Models\FormaPagamento;
use App\Models\Produto;
use App\Relatorios\Coluna;
use App\Relatorios\Relatorio;
use App\Relatorios\Resultado;
use App\Services\FechamentoService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Vendas do período, uma por linha, com situação, vencimento e pagamento. */
class Vendas extends Relatorio
{
    public const SITUACOES = [
        'ativas' => 'A receber e pagas',
        'a_receber' => 'A receber',
        'vencidas' => 'Vencidas',
        'recebido' => 'Pagas',
        'cancelado' => 'Canceladas',
        'todas' => 'Todas',
    ];

    private const NOMES = ['a_receber' => 'A receber', 'recebido' => 'Paga', 'cancelado' => 'Cancelada'];

    public function chave(): string
    {
        return 'vendas';
    }

    public function titulo(): string
    {
        return 'Vendas';
    }

    public function descricao(): string
    {
        return 'Vendas do período com cliente, produtos, quilos, total, vencimento e situação (a receber, vencida, paga).';
    }

    public function grupo(): string
    {
        return 'Vendas';
    }

    public function filtros(Empresa $empresa): array
    {
        return [
            ...$this->filtrosPeriodo('Vendas de', 'Até'),
            ['chave' => 'situacao', 'rotulo' => 'Situação', 'tipo' => 'select', 'opcoes' => $this->opcoes(self::SITUACOES), 'padrao' => 'ativas'],
            ['chave' => 'cliente_id', 'rotulo' => 'Cliente', 'tipo' => 'pessoa'],
            $this->campoProduto($empresa),
            $this->campoForma($empresa),
        ];
    }

    public function regras(Empresa $empresa): array
    {
        return [
            ...$this->regrasPeriodo(),
            'situacao' => ['nullable', Rule::in(array_keys(self::SITUACOES))],
            'cliente_id' => $this->regraFornecedor($empresa),
            'produto_id' => ['nullable', 'uuid', Rule::exists('produtos', 'id')->where('empresa_id', $empresa->id)],
            'forma_pagamento_id' => ['nullable', 'uuid', Rule::exists('formas_pagamento', 'id')->where('empresa_id', $empresa->id)],
        ];
    }

    public function gerar(Empresa $empresa, array $filtros): Resultado
    {
        $hoje = CarbonImmutable::now(FechamentoService::FUSO)->toDateString();
        $situacao = $filtros['situacao'] ?? 'ativas';
        $produto = $filtros['produto_id'] ?? null;

        // Itens por venda (só do produto filtrado, se houver).
        $itens = DB::table('vendas_itens as i')
            ->join('produtos as p', 'p.id', '=', 'i.produto_id')
            ->where('i.empresa_id', $empresa->id)
            ->when($produto, fn ($q, $id) => $q->where('i.produto_id', $id))
            ->orderBy('i.ordem')
            ->get(['i.venda_id', 'p.nome', 'p.unidade', 'i.quantidade', 'i.valor'])
            ->groupBy('venda_id');

        $linhas = DB::table('vendas as v')
            ->leftJoin('fornecedores as f', 'f.id', '=', 'v.cliente_id')
            ->leftJoin('formas_pagamento as fp', 'fp.id', '=', 'v.forma_pagamento_id')
            ->where('v.empresa_id', $empresa->id)
            ->whereBetween('v.data_venda', [$filtros['inicio'], $filtros['fim']])
            ->when($filtros['cliente_id'] ?? null, fn ($q, $id) => $q->where('v.cliente_id', $id))
            ->when($filtros['forma_pagamento_id'] ?? null, fn ($q, $id) => $q->where('v.forma_pagamento_id', $id))
            ->when($produto, fn ($q, $id) => $q->whereExists(fn ($e) => $e->selectRaw('1')->from('vendas_itens as i')->whereColumn('i.venda_id', 'v.id')->where('i.produto_id', $id)))
            ->tap(fn ($q) => match ($situacao) {
                'ativas' => $q->where('v.status', '<>', 'cancelado'),
                'vencidas' => $q->where('v.status', 'a_receber')->where('v.data_vencimento', '<', $hoje),
                'todas' => $q,
                default => $q->where('v.status', $situacao),
            })
            ->orderBy($situacao === 'a_receber' || $situacao === 'vencidas' ? 'v.data_vencimento' : 'v.data_venda')
            ->orderBy('v.numero')
            ->get(['v.id', 'v.numero', 'v.data_venda', 'v.data_vencimento', 'v.data_recebimento', 'v.status', 'v.valor_total', 'v.cliente_nome', 'f.codigo', 'f.nome', 'fp.nome as forma'])
            ->map(function ($v) use ($itens, $produto, $hoje) {
                $daVenda = $itens->get($v->id, collect());
                $vencida = $v->status === 'a_receber' && $v->data_vencimento && $v->data_vencimento < $hoje;

                return [
                    'numero' => str_pad((string) $v->numero, 5, '0', STR_PAD_LEFT),
                    'data' => $this->data($v->data_venda),
                    'cliente' => $v->codigo ? "{$v->codigo} - {$v->nome}" : ($v->cliente_nome ?: 'Venda avulsa'),
                    'produtos' => $daVenda->map(fn ($i) => $i->nome)->implode(', '),
                    'quilos' => round((float) $daVenda->where('unidade', 'kg')->sum('quantidade'), 3),
                    // Com filtro de produto, o valor é só desse produto.
                    'total' => $produto ? round((float) $daVenda->sum('valor'), 2) : (float) $v->valor_total,
                    'vencimento' => $this->data($v->data_vencimento),
                    'situacao' => $vencida ? 'Vencida' : (self::NOMES[$v->status] ?? $v->status),
                    'pagamento' => $v->data_recebimento ? $this->data($v->data_recebimento).($v->forma ? " · {$v->forma}" : '') : '—',
                    '_status' => $vencida ? 'vencida' : $v->status,
                ];
            })
            ->all();

        $soma = fn (array $lista, string $c) => round(array_sum(array_column($lista, $c)), 2);
        $validas = array_filter($linhas, fn ($l) => $l['_status'] !== 'cancelado');
        $aReceber = array_filter($linhas, fn ($l) => in_array($l['_status'], ['a_receber', 'vencida'], true));
        $vencidas = array_filter($linhas, fn ($l) => $l['_status'] === 'vencida');
        $pagas = array_filter($linhas, fn ($l) => $l['_status'] === 'recebido');
        $linhas = array_map(fn ($l) => array_diff_key($l, ['_status' => true]), $linhas);

        return new Resultado(
            titulo: $this->titulo(),
            empresa: $empresa->nome,
            filtros: [
                $this->filtroPeriodo($filtros, 'Vendas de'),
                ['rotulo' => 'Situação', 'valor' => self::SITUACOES[$situacao]],
                $this->filtroFornecedor($empresa, $filtros['cliente_id'] ?? null, 'Cliente'),
                ['rotulo' => 'Produto', 'valor' => $produto ? (Produto::find($produto)?->nome ?? 'Todos') : 'Todos'],
                ['rotulo' => 'Forma de pagamento', 'valor' => ($f = $filtros['forma_pagamento_id'] ?? null) ? (FormaPagamento::find($f)?->nome ?? 'Todas') : 'Todas'],
            ],
            colunas: [
                new Coluna('numero', 'Nº', 'texto', 8),
                new Coluna('data', 'Data', 'texto', 11),
                new Coluna('cliente', 'Cliente', 'texto', 26),
                new Coluna('produtos', 'Produtos', 'texto', 30),
                new Coluna('quilos', 'Quilos', 'quilos', 11),
                new Coluna('total', 'Total', 'moeda', 13),
                new Coluna('vencimento', 'Vencimento', 'texto', 11),
                new Coluna('situacao', 'Situação', 'texto', 11),
                new Coluna('pagamento', 'Pagamento', 'texto', 20),
            ],
            linhas: array_values($linhas),
            totais: [
                'numero' => 'Total ('.count($linhas).' vendas)',
                'quilos' => round(array_sum(array_column($validas, 'quilos')), 3),
                'total' => $soma($validas, 'total'),
            ],
            resumo: [
                ['rotulo' => 'Vendido', 'valor' => $soma($validas, 'total'), 'tipo' => 'moeda'],
                ['rotulo' => 'Quilos', 'valor' => round(array_sum(array_column($validas, 'quilos')), 3), 'tipo' => 'quilos'],
                ['rotulo' => 'A receber ('.count($vencidas).' vencidas)', 'valor' => $soma($aReceber, 'total'), 'tipo' => 'moeda'],
                ['rotulo' => 'Recebido', 'valor' => $soma($pagas, 'total'), 'tipo' => 'moeda'],
            ],
            paisagem: true,
            observacao: 'Vendas canceladas aparecem na lista, mas não entram nos totais.',
        );
    }
}
