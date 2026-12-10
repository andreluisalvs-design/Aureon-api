<?php

namespace App\Relatorios;

use Carbon\CarbonImmutable;

/**
 * Relatório pronto: a mesma estrutura vira prévia (JSON), PDF e Excel.
 */
final readonly class Resultado
{
    /**
     * @param  list<array{rotulo: string, valor: string}>  $filtros  Filtros aplicados, já legíveis.
     * @param  list<Coluna>  $colunas
     * @param  list<array<string, mixed>>  $linhas
     * @param  array<string, mixed>  $totais  Valores da linha de total, por chave de coluna.
     * @param  list<array{rotulo: string, valor: mixed, tipo: string}>  $resumo  Destaques acima da tabela.
     */
    public function __construct(
        public string $titulo,
        public string $empresa,
        public array $filtros,
        public array $colunas,
        public array $linhas,
        public array $totais = [],
        public array $resumo = [],
        public bool $paisagem = false,
        public ?string $observacao = null,
        public string $geradoPor = '',
        public ?CarbonImmutable $geradoEm = null,
    ) {}

    /** Mesmo resultado com quem gerou e quando (preenchido pelo controller). */
    public function assinado(string $usuario, CarbonImmutable $quando): self
    {
        return new self(
            $this->titulo, $this->empresa, $this->filtros, $this->colunas, $this->linhas,
            $this->totais, $this->resumo, $this->paisagem, $this->observacao, $usuario, $quando,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function paraArray(): array
    {
        return [
            'titulo' => $this->titulo,
            'empresa' => $this->empresa,
            'filtros' => $this->filtros,
            'colunas' => array_map(fn (Coluna $c) => $c->paraArray(), $this->colunas),
            'linhas' => $this->linhas,
            'totais' => $this->totais ?: null,
            'resumo' => $this->resumo,
            'observacao' => $this->observacao,
            'gerado_por' => $this->geradoPor,
            'gerado_em' => $this->geradoEm?->toIso8601String(),
        ];
    }
}
