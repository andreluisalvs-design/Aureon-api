<?php

namespace App\Relatorios\Tipos;

use App\Models\Empresa;
use App\Relatorios\Coluna;
use App\Relatorios\Relatorio;
use App\Relatorios\Resultado;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Lista dos lançamentos de produção no período, um por linha. */
class Lancamentos extends Relatorio
{
    public const PAGAMENTOS = ['todos' => 'Todos', 'aberto' => 'Em aberto', 'pago' => 'Pagos'];

    public function chave(): string
    {
        return 'lancamentos';
    }

    public function titulo(): string
    {
        return 'Lançamentos de produção';
    }

    public function descricao(): string
    {
        return 'Cada lançamento do período com litros, preço por litro, créditos, descontos, líquido e se já foi pago ao produtor.';
    }

    public function grupo(): string
    {
        return 'Produção';
    }

    public function filtros(Empresa $empresa): array
    {
        return [
            ...$this->filtrosPeriodo(),
            $this->campoProdutor(),
            $this->campoCentro(),
            ['chave' => 'pagamento', 'rotulo' => 'Pagamento', 'tipo' => 'select', 'opcoes' => $this->opcoes(self::PAGAMENTOS), 'padrao' => 'todos'],
        ];
    }

    public function regras(Empresa $empresa): array
    {
        return [
            ...$this->regrasPeriodo(),
            'fornecedor_id' => $this->regraFornecedor($empresa),
            'centro_custo_id' => $this->regraCentro($empresa),
            'pagamento' => ['nullable', Rule::in(array_keys(self::PAGAMENTOS))],
        ];
    }

    public function gerar(Empresa $empresa, array $filtros): Resultado
    {
        $linhas = DB::table('lancamentos as l')
            ->join('fornecedores as f', 'f.id', '=', 'l.fornecedor_id')
            ->leftJoin('centros_custos as cc', 'cc.id', '=', 'l.centro_custo_id')
            ->leftJoin('pagamentos_lancamentos as p', 'p.lancamento_id', '=', 'l.id')
            ->when(($filtros['pagamento'] ?? 'todos') === 'aberto', fn ($q) => $q->whereNull('p.id'))
            ->when(($filtros['pagamento'] ?? 'todos') === 'pago', fn ($q) => $q->whereNotNull('p.id'))
            ->where('l.empresa_id', $empresa->id)
            ->where('l.periodo_inicio', '<=', $filtros['fim'])
            ->where('l.periodo_fim', '>=', $filtros['inicio'])
            ->when($filtros['fornecedor_id'] ?? null, fn ($q, $id) => $q->where('f.id', $id))
            ->tap(fn ($q) => $this->aplicarCentro($q, 'l.centro_custo_id', $filtros['centro_custo_id'] ?? null))
            ->orderBy('l.periodo_inicio')
            ->orderBy('f.codigo')
            ->get([
                'f.codigo', 'f.nome', 'cc.codigo as centro_codigo', 'cc.nome as centro_nome', 'l.periodo_inicio', 'l.periodo_fim', 'l.total_litros',
                'l.creditos', 'l.total_descontos', 'l.valor_bruto as bruto', 'p.data_pagamento', 'p.valor as pago',
            ])
            ->map(fn ($l) => [
                'periodo' => $this->data($l->periodo_inicio).' a '.$this->data($l->periodo_fim),
                'fornecedor' => "{$l->codigo} - {$l->nome}",
                'centro' => $this->nomeCentro($l->centro_codigo, $l->centro_nome),
                'litros' => (float) $l->total_litros,
                // Média das linhas do demonstrativo (cota, excesso e ácido).
                'preco' => (float) $l->total_litros > 0 ? round((float) $l->bruto / (float) $l->total_litros, 4) : 0.0,
                'bruto' => (float) $l->bruto,
                'creditos' => (float) $l->creditos,
                'descontos' => (float) $l->total_descontos,
                'liquido' => round((float) $l->bruto + (float) $l->creditos - (float) $l->total_descontos, 2),
                'pago' => $l->data_pagamento ? (float) $l->pago : 0.0,
                'pagamento' => $l->data_pagamento ? 'Pago em '.$this->data($l->data_pagamento) : 'Em aberto',
            ])
            ->all();

        $soma = fn (string $c) => round(array_sum(array_column($linhas, $c)), 3);

        return new Resultado(
            titulo: $this->titulo(),
            empresa: $empresa->nome,
            filtros: [
                $this->filtroPeriodo($filtros),
                $this->filtroFornecedor($empresa, $filtros['fornecedor_id'] ?? null),
                $this->filtroCentro($empresa, $filtros['centro_custo_id'] ?? null),
                ['rotulo' => 'Pagamento', 'valor' => self::PAGAMENTOS[$filtros['pagamento'] ?? 'todos']],
            ],
            colunas: [
                new Coluna('periodo', 'Período', 'texto', 22),
                new Coluna('fornecedor', 'Produtor', 'texto', 26),
                new Coluna('centro', 'Centro de custos', 'texto', 16),
                new Coluna('litros', 'Litros', 'litros', 13),
                new Coluna('preco', 'Preço médio', 'preco', 12),
                new Coluna('bruto', 'Bruto', 'moeda', 14),
                new Coluna('creditos', 'Créditos', 'moeda', 13),
                new Coluna('descontos', 'Descontos', 'moeda', 13),
                new Coluna('liquido', 'Líquido', 'moeda', 14),
                new Coluna('pago', 'Valor pago', 'moeda', 13),
                new Coluna('pagamento', 'Pagamento', 'texto', 17),
            ],
            linhas: $linhas,
            totais: [
                'periodo' => 'Total ('.count($linhas).' lançamentos)',
                'litros' => $soma('litros'),
                'bruto' => round($soma('bruto'), 2),
                'creditos' => round($soma('creditos'), 2),
                'descontos' => round($soma('descontos'), 2),
                'liquido' => round($soma('liquido'), 2),
                'pago' => round($soma('pago'), 2),
            ],
            resumo: [
                ['rotulo' => 'Lançamentos', 'valor' => count($linhas), 'tipo' => 'inteiro'],
                ['rotulo' => 'Litros', 'valor' => $soma('litros'), 'tipo' => 'litros'],
                ['rotulo' => 'Bruto', 'valor' => round($soma('bruto'), 2), 'tipo' => 'moeda'],
                ['rotulo' => 'Líquido', 'valor' => round($soma('liquido'), 2), 'tipo' => 'moeda'],
                ['rotulo' => 'Em aberto', 'valor' => count(array_filter($linhas, fn ($l) => $l['pagamento'] === 'Em aberto')), 'tipo' => 'inteiro'],
            ],
            paisagem: true,
        );
    }
}
