<?php

namespace App\Relatorios\Tipos;

use App\Enums\Permissao;
use App\Models\Cheque;
use App\Models\Empresa;
use App\Relatorios\Coluna;
use App\Relatorios\Relatorio;
use App\Relatorios\Resultado;
use App\Services\FechamentoService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Cheques recebidos e emitidos pela data "bom para", com situação e vínculo. */
class Cheques extends Relatorio
{
    public const TIPOS = ['todos' => 'Recebidos e emitidos', 'recebido' => 'Recebidos', 'emitido' => 'Emitidos'];

    public const SITUACOES = [
        'todas' => 'Todas',
        'a_compensar' => 'A compensar',
        'vencidos' => 'A compensar com data vencida',
        'compensado' => 'Compensados',
        'devolvido' => 'Devolvidos',
    ];

    public function chave(): string
    {
        return 'cheques';
    }

    public function titulo(): string
    {
        return 'Cheques';
    }

    public function descricao(): string
    {
        return 'Cheques recebidos e emitidos pela data "bom para", com banco, dono, vínculo (venda, despesa ou leite) e situação.';
    }

    public function grupo(): string
    {
        return 'Financeiro';
    }

    public function filtros(Empresa $empresa): array
    {
        return [
            ...$this->filtrosPeriodo('Bom para de', 'Até'),
            ['chave' => 'tipo', 'rotulo' => 'Tipo', 'tipo' => 'select', 'opcoes' => $this->opcoes(self::TIPOS), 'padrao' => 'todos'],
            ['chave' => 'situacao', 'rotulo' => 'Situação', 'tipo' => 'select', 'opcoes' => $this->opcoes(self::SITUACOES), 'padrao' => 'todas'],
            ['chave' => 'pessoa_id', 'rotulo' => 'Recebido de / pago a', 'tipo' => 'pessoa'],
        ];
    }

    public function regras(Empresa $empresa): array
    {
        return [
            ...$this->regrasPeriodo(),
            'tipo' => ['nullable', Rule::in(array_keys(self::TIPOS))],
            'situacao' => ['nullable', Rule::in(array_keys(self::SITUACOES))],
            'pessoa_id' => $this->regraFornecedor($empresa),
        ];
    }

    public function gerar(Empresa $empresa, array $filtros): Resultado
    {
        $hoje = CarbonImmutable::now(FechamentoService::FUSO)->toDateString();
        $tipo = $filtros['tipo'] ?? 'todos';
        $situacao = $filtros['situacao'] ?? 'todas';
        $documentoCompleto = Gate::allows('executar', [$empresa, Permissao::VisualizarDocumentosCheques]);

        $linhas = DB::table('cheques as c')
            ->leftJoin('bancos as b', 'b.id', '=', 'c.banco_id')
            ->leftJoin('fornecedores as p', 'p.id', '=', 'c.pessoa_id')
            ->leftJoin('vendas as v', 'v.id', '=', 'c.venda_id')
            ->leftJoin('despesas as d', 'd.id', '=', 'c.despesa_id')
            ->where('c.empresa_id', $empresa->id)
            ->whereBetween('c.data_bom_para', [$filtros['inicio'], $filtros['fim']])
            ->when($tipo !== 'todos', fn ($q) => $q->where('c.tipo', $tipo))
            ->when($filtros['pessoa_id'] ?? null, fn ($q, $id) => $q->where('c.pessoa_id', $id))
            ->tap(fn ($q) => match ($situacao) {
                'a_compensar' => $q->whereNull('c.compensado_em')->whereNull('c.devolvido_em'),
                'vencidos' => $q->whereNull('c.compensado_em')->whereNull('c.devolvido_em')->where('c.data_bom_para', '<', $hoje),
                'compensado' => $q->whereNotNull('c.compensado_em'),
                'devolvido' => $q->whereNotNull('c.devolvido_em'),
                default => $q,
            })
            ->orderBy('c.data_bom_para')
            ->orderBy('c.numero')
            ->get([
                'c.tipo', 'c.numero', 'c.valor', 'c.data_bom_para', 'c.compensado_em', 'c.devolvido_em', 'c.motivo_devolucao',
                'c.titular_nome', 'c.titular_documento', 'c.lancamento_id', 'b.codigo as banco_codigo', 'b.nome as banco_nome',
                'p.codigo as pessoa_codigo', 'p.nome as pessoa_nome', 'v.numero as venda_numero', 'd.descricao as despesa',
            ])
            ->map(fn ($c) => [
                'bom_para' => $this->data($c->data_bom_para),
                'tipo' => $c->tipo === 'recebido' ? 'Recebido' : 'Emitido',
                'numero' => $c->numero,
                'banco' => $c->banco_codigo ? "{$c->banco_codigo} - {$c->banco_nome}" : '—',
                'titular' => $c->tipo === 'recebido'
                    ? trim($c->titular_nome.' · '.Cheque::documentoFormatado($c->titular_documento, $documentoCompleto), ' ·')
                    : $empresa->nome,
                'pessoa' => $c->pessoa_codigo ? "{$c->pessoa_codigo} - {$c->pessoa_nome}" : '—',
                'vinculo' => match (true) {
                    $c->venda_numero !== null => 'Venda nº '.str_pad((string) $c->venda_numero, 5, '0', STR_PAD_LEFT),
                    $c->despesa !== null => 'Despesa: '.$c->despesa,
                    $c->lancamento_id !== null => 'Pagamento do leite',
                    default => 'Avulso',
                },
                'valor' => (float) $c->valor,
                'situacao' => match (true) {
                    $c->compensado_em !== null => 'Compensado em '.$this->data($c->compensado_em),
                    $c->devolvido_em !== null => 'Devolvido em '.$this->data($c->devolvido_em).($c->motivo_devolucao ? " ({$c->motivo_devolucao})" : ''),
                    $c->data_bom_para < $hoje => 'A compensar (vencido)',
                    default => 'A compensar',
                },
                '_tipo' => $c->tipo,
                '_aberto' => $c->compensado_em === null && $c->devolvido_em === null,
                '_devolvido' => $c->devolvido_em !== null,
            ])
            ->all();

        $soma = fn (callable $filtro) => round(array_sum(array_column(array_filter($linhas, $filtro), 'valor')), 2);
        $total = $soma(fn ($l) => ! $l['_devolvido']);
        $resumo = [
            ['rotulo' => 'Recebidos a compensar', 'valor' => $soma(fn ($l) => $l['_tipo'] === 'recebido' && $l['_aberto']), 'tipo' => 'moeda'],
            ['rotulo' => 'Emitidos a compensar', 'valor' => $soma(fn ($l) => $l['_tipo'] === 'emitido' && $l['_aberto']), 'tipo' => 'moeda'],
            ['rotulo' => 'Devolvidos', 'valor' => $soma(fn ($l) => $l['_devolvido']), 'tipo' => 'moeda'],
        ];
        $linhas = array_map(fn ($l) => array_diff_key($l, ['_tipo' => true, '_aberto' => true, '_devolvido' => true]), $linhas);

        return new Resultado(
            titulo: $this->titulo(),
            empresa: $empresa->nome,
            filtros: [
                $this->filtroPeriodo($filtros, 'Bom para de'),
                ['rotulo' => 'Tipo', 'valor' => self::TIPOS[$tipo]],
                ['rotulo' => 'Situação', 'valor' => self::SITUACOES[$situacao]],
                $this->filtroFornecedor($empresa, $filtros['pessoa_id'] ?? null, 'Recebido de / pago a'),
            ],
            colunas: [
                new Coluna('bom_para', 'Bom para', 'texto', 10),
                new Coluna('tipo', 'Tipo', 'texto', 9),
                new Coluna('numero', 'Nº', 'texto', 9),
                new Coluna('banco', 'Banco', 'texto', 16),
                new Coluna('titular', 'Dono do cheque', 'texto', 24),
                new Coluna('pessoa', 'Recebido de / pago a', 'texto', 20),
                new Coluna('vinculo', 'Vínculo', 'texto', 18),
                new Coluna('valor', 'Valor', 'moeda', 12),
                new Coluna('situacao', 'Situação', 'texto', 20),
            ],
            linhas: array_values($linhas),
            totais: ['bom_para' => 'Total ('.count($linhas).' cheques)', 'valor' => $total],
            resumo: $resumo,
            paisagem: true,
            observacao: 'Cheques devolvidos aparecem na lista, mas não entram no total.',
        );
    }
}
