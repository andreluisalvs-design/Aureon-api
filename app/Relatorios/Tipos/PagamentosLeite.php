<?php

namespace App\Relatorios\Tipos;

use App\Models\Empresa;
use App\Models\FormaPagamento;
use App\Relatorios\Coluna;
use App\Relatorios\Relatorio;
use App\Relatorios\Resultado;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Pagamentos feitos aos produtores de leite, pela data em que foram pagos. */
class PagamentosLeite extends Relatorio
{
    public function chave(): string
    {
        return 'pagamentos-leite';
    }

    public function titulo(): string
    {
        return 'Pagamentos de leite';
    }

    public function descricao(): string
    {
        return 'Pagamentos feitos aos produtores no período: forma, documento, banco, líquido, abatimentos, valor pago e se o recibo foi assinado.';
    }

    public function grupo(): string
    {
        return 'Produção';
    }

    public function filtros(Empresa $empresa): array
    {
        return [
            ...$this->filtrosPeriodo('Pagos de', 'Até'),
            $this->campoProdutor(),
            $this->campoForma($empresa),
        ];
    }

    public function regras(Empresa $empresa): array
    {
        return [
            ...$this->regrasPeriodo(),
            'fornecedor_id' => $this->regraFornecedor($empresa),
            'forma_pagamento_id' => ['nullable', 'uuid', Rule::exists('formas_pagamento', 'id')->where('empresa_id', $empresa->id)],
        ];
    }

    public function gerar(Empresa $empresa, array $filtros): Resultado
    {
        $linhas = DB::table('pagamentos_lancamentos as p')
            ->join('lancamentos as l', 'l.id', '=', 'p.lancamento_id')
            ->join('fornecedores as f', 'f.id', '=', 'l.fornecedor_id')
            ->leftJoin('formas_pagamento as fp', 'fp.id', '=', 'p.forma_pagamento_id')
            ->leftJoin('bancos as b', 'b.id', '=', 'p.banco_id')
            ->where('p.empresa_id', $empresa->id)
            ->whereBetween('p.data_pagamento', [$filtros['inicio'], $filtros['fim']])
            ->when($filtros['fornecedor_id'] ?? null, fn ($q, $id) => $q->where('f.id', $id))
            ->when($filtros['forma_pagamento_id'] ?? null, fn ($q, $id) => $q->where('p.forma_pagamento_id', $id))
            ->orderBy('p.data_pagamento')
            ->orderBy('f.codigo')
            ->get([
                'p.data_pagamento', 'p.numero_documento', 'p.valor', 'p.valor_abatimentos', 'p.assinatura', 'p.cidade',
                'f.codigo', 'f.nome', 'l.periodo_inicio', 'l.periodo_fim', 'l.total_litros', 'fp.nome as forma', 'b.codigo as banco',
            ])
            ->map(function ($p) {
                $assinatura = json_decode((string) $p->assinatura, true);

                return [
                    'data' => $this->data($p->data_pagamento),
                    'produtor' => "{$p->codigo} - {$p->nome}",
                    'periodo' => $this->data($p->periodo_inicio).' a '.$this->data($p->periodo_fim),
                    'litros' => (float) $p->total_litros,
                    'forma' => trim(($p->forma ?? '—').($p->numero_documento ? " nº {$p->numero_documento}" : '')),
                    'banco' => $p->banco ?: '—',
                    'liquido' => round((float) $p->valor + (float) $p->valor_abatimentos, 2),
                    'abatimentos' => (float) $p->valor_abatimentos,
                    'pago' => (float) $p->valor,
                    'assinado' => ! empty($assinatura['tracos']) ? 'Sim' : 'Não',
                ];
            })
            ->all();

        $soma = fn (string $c) => round(array_sum(array_column($linhas, $c)), 2);
        $semAssinatura = count(array_filter($linhas, fn ($l) => $l['assinado'] === 'Não'));

        return new Resultado(
            titulo: $this->titulo(),
            empresa: $empresa->nome,
            filtros: [
                $this->filtroPeriodo($filtros, 'Pagos de'),
                $this->filtroFornecedor($empresa, $filtros['fornecedor_id'] ?? null),
                ['rotulo' => 'Forma de pagamento', 'valor' => ($f = $filtros['forma_pagamento_id'] ?? null) ? (FormaPagamento::find($f)?->nome ?? 'Todas') : 'Todas'],
            ],
            colunas: [
                new Coluna('data', 'Pago em', 'texto', 11),
                new Coluna('produtor', 'Produtor', 'texto', 26),
                new Coluna('periodo', 'Leite de', 'texto', 22),
                new Coluna('litros', 'Litros', 'litros', 11),
                new Coluna('forma', 'Forma', 'texto', 18),
                new Coluna('banco', 'Banco', 'texto', 7),
                new Coluna('liquido', 'Líquido', 'moeda', 13),
                new Coluna('abatimentos', 'Abatimentos', 'moeda', 12),
                new Coluna('pago', 'Valor pago', 'moeda', 13),
                new Coluna('assinado', 'Assinado', 'texto', 9),
            ],
            linhas: $linhas,
            totais: [
                'data' => 'Total ('.count($linhas).' pagamentos)',
                'litros' => round(array_sum(array_column($linhas, 'litros')), 3),
                'liquido' => $soma('liquido'),
                'abatimentos' => $soma('abatimentos'),
                'pago' => $soma('pago'),
            ],
            resumo: [
                ['rotulo' => 'Pagamentos', 'valor' => count($linhas), 'tipo' => 'inteiro'],
                ['rotulo' => 'Abatimentos', 'valor' => $soma('abatimentos'), 'tipo' => 'moeda'],
                ['rotulo' => 'Total pago', 'valor' => $soma('pago'), 'tipo' => 'moeda'],
                ['rotulo' => 'Sem assinatura', 'valor' => $semAssinatura, 'tipo' => 'inteiro'],
            ],
            paisagem: true,
        );
    }
}
