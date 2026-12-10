<?php

namespace Database\Factories;

use App\Models\Fornecedor;
use App\Models\Lancamento;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Lancamento> */
class LancamentoFactory extends Factory
{
    public function definition(): array
    {
        $inicio = fake()->dateTimeBetween('-60 days', '-20 days');

        return [
            'fornecedor_id' => Fornecedor::factory(),
            'empresa_id' => fn (array $atributos) => Fornecedor::find($atributos['fornecedor_id'])->empresa_id,
            'periodo_inicio' => $inicio->format('Y-m-d'),
            'periodo_fim' => (clone $inicio)->modify('+14 days')->format('Y-m-d'),
            'quantidade_litros' => fake()->randomFloat(1, 1500, 6000),
            'preco_litro' => fn (array $atributos) => Fornecedor::find($atributos['fornecedor_id'])->preco_litro,
            'creditos' => 0,
            'descontos' => 0,
            'observacoes' => null,
        ];
    }

    public function periodo(string $inicio, string $fim): static
    {
        return $this->state(fn () => ['periodo_inicio' => $inicio, 'periodo_fim' => $fim]);
    }
}
