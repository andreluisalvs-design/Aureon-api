<?php

namespace Database\Factories;

use App\Models\CategoriaDespesa;
use App\Models\Despesa;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Despesa> */
class DespesaFactory extends Factory
{
    public function definition(): array
    {
        return [
            'categoria_id' => CategoriaDespesa::factory(),
            'empresa_id' => fn (array $atributos) => CategoriaDespesa::find($atributos['categoria_id'])->empresa_id,
            'fornecedor_id' => null,
            'forma_pagamento_id' => null,
            'descricao' => fake()->sentence(3),
            'beneficiario' => fake()->company(),
            'data_competencia' => fake()->dateTimeBetween('-40 days', 'now')->format('Y-m-d'),
            'data_vencimento' => null,
            'data_pagamento' => null,
            'valor' => fake()->randomFloat(2, 50, 2500),
            'status' => 'pendente',
            'observacoes' => null,
        ];
    }

    public function pago(?string $data = null): static
    {
        return $this->state(fn (array $atributos) => [
            'status' => 'pago',
            'data_pagamento' => $data ?? $atributos['data_competencia'],
        ]);
    }
}
