<?php

namespace App\Relatorios;

/**
 * Coluna de um relatório. O tipo define a formatação no PDF, no Excel e na prévia:
 * texto, data, inteiro, litros, quilos, moeda, preco (R$ com 4 casas) ou percentual (0 a 1).
 */
final readonly class Coluna
{
    public function __construct(
        public string $chave,
        public string $titulo,
        public string $tipo = 'texto',
        public float $largura = 14,
    ) {}

    /** Colunas numéricas ficam alinhadas à direita e somam no total. */
    public function numerica(): bool
    {
        return in_array($this->tipo, ['inteiro', 'litros', 'quilos', 'moeda', 'preco', 'percentual'], true);
    }

    /**
     * @return array{chave: string, titulo: string, tipo: string}
     */
    public function paraArray(): array
    {
        return ['chave' => $this->chave, 'titulo' => $this->titulo, 'tipo' => $this->tipo];
    }
}
