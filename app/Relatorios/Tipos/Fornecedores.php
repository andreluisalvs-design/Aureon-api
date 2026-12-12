<?php

namespace App\Relatorios\Tipos;

use App\Models\Empresa;
use App\Models\Fornecedor;
use App\Relatorios\Coluna;
use App\Relatorios\Relatorio;
use App\Relatorios\Resultado;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Cadastro de pessoas com tipo, preço vigente (produtores) e produção do ciclo atual. */
class Fornecedores extends Relatorio
{
    private const SITUACOES = ['todos' => 'Todos', 'ativos' => 'Ativos', 'inativos' => 'Inativos'];

    public function chave(): string
    {
        return 'fornecedores';
    }

    public function titulo(): string
    {
        return 'Cadastro de pessoas';
    }

    public function descricao(): string
    {
        return 'Pessoas por tipo com telefone e situação; para produtores, linha, preço por litro, último lançamento e litros do ciclo atual.';
    }

    public function grupo(): string
    {
        return 'Cadastros';
    }

    public function filtros(Empresa $empresa): array
    {
        return [
            ['chave' => 'situacao', 'rotulo' => 'Situação', 'tipo' => 'select', 'opcoes' => $this->opcoes(self::SITUACOES), 'padrao' => 'ativos'],
            $this->campoTipoPessoa(),
        ];
    }

    public function regras(Empresa $empresa): array
    {
        return [
            'situacao' => ['nullable', Rule::in(array_keys(self::SITUACOES))],
            'tipo_pessoa' => $this->regraTipoPessoa(),
        ];
    }

    public function gerar(Empresa $empresa, array $filtros): Resultado
    {
        $situacao = $filtros['situacao'] ?? 'ativos';
        [$inicio, $fim] = $this->cicloAtual();

        $linhas = DB::table('fornecedores as f')
            ->where('f.empresa_id', $empresa->id)
            ->when($situacao !== 'todos', fn ($q) => $q->where('f.ativo', $situacao === 'ativos'))
            ->when($filtros['tipo_pessoa'] ?? null, fn ($q, $tipo) => $q->where('f.tipo', $tipo))
            ->orderBy('f.codigo')
            ->select(['f.codigo', 'f.nome', 'f.tipo', 'f.linha', 'f.telefone', 'f.preco_litro', 'f.ativo'])
            ->selectRaw('(SELECT MAX(l.periodo_fim) FROM lancamentos l WHERE l.fornecedor_id = f.id) AS ultimo')
            ->selectRaw(
                '(SELECT COALESCE(SUM(l.quantidade_litros), 0) FROM lancamentos l WHERE l.fornecedor_id = f.id AND l.periodo_inicio <= ? AND l.periodo_fim >= ?) AS litros_ciclo',
                [$fim, $inicio],
            )
            ->get()
            ->map(fn ($f) => [
                'codigo' => $f->codigo,
                'fornecedor' => $f->nome,
                'tipo' => Fornecedor::NOMES_TIPOS[$f->tipo] ?? $f->tipo,
                'linha' => $f->linha ?? '—',
                'telefone' => $f->telefone ?? '—',
                // Preço por litro só existe para produtor de leite.
                'preco' => $f->tipo === Fornecedor::PRODUTOR ? (float) $f->preco_litro : '—',
                'situacao' => $f->ativo ? 'Ativo' : 'Inativo',
                'ultimo' => $this->data($f->ultimo),
                'litros_ciclo' => (float) $f->litros_ciclo,
            ])
            ->all();

        $ativos = count(array_filter($linhas, fn ($l) => $l['situacao'] === 'Ativo'));
        $litros = round(array_sum(array_column($linhas, 'litros_ciclo')), 3);

        return new Resultado(
            titulo: $this->titulo(),
            empresa: $empresa->nome,
            filtros: [
                ['rotulo' => 'Situação', 'valor' => self::SITUACOES[$situacao]],
                $this->filtroTipoPessoa($filtros['tipo_pessoa'] ?? null),
                ['rotulo' => 'Ciclo atual', 'valor' => $this->data($inicio).' a '.$this->data($fim)],
            ],
            colunas: [
                new Coluna('codigo', 'Cód.', 'texto', 8),
                new Coluna('fornecedor', 'Nome', 'texto', 28),
                new Coluna('tipo', 'Tipo', 'texto', 16),
                new Coluna('linha', 'Linha', 'texto', 16),
                new Coluna('telefone', 'Telefone', 'texto', 16),
                new Coluna('preco', 'Preço/litro', 'preco', 12),
                new Coluna('situacao', 'Situação', 'texto', 10),
                new Coluna('ultimo', 'Último lançamento', 'texto', 16),
                new Coluna('litros_ciclo', 'Litros no ciclo', 'litros', 14),
            ],
            linhas: $linhas,
            totais: ['codigo' => 'Total ('.count($linhas).' pessoas)', 'litros_ciclo' => $litros],
            resumo: [
                ['rotulo' => 'Pessoas', 'valor' => count($linhas), 'tipo' => 'inteiro'],
                ['rotulo' => 'Ativos', 'valor' => $ativos, 'tipo' => 'inteiro'],
                ['rotulo' => 'Litros no ciclo', 'valor' => $litros, 'tipo' => 'litros'],
            ],
            paisagem: true,
        );
    }
}
