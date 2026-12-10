<?php

namespace Database\Factories;

use App\Models\Empresa;
use App\Models\Fornecedor;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Fornecedor> */
class FornecedorFactory extends Factory
{
    public function definition(): array
    {
        return [
            'empresa_id' => Empresa::factory(),
            'codigo' => fake()->unique()->numerify('####'),
            'nome' => fake()->firstName().' '.fake()->lastName(),
            'linha' => 'Linha '.fake()->randomElement(['Serra', 'Rio Verde', 'Cachoeira', 'Boa Vista', 'Capão']),
            'telefone' => fake()->phoneNumber(),
            'preco_litro' => fake()->randomFloat(4, 2.2, 2.9),
            'dados_bancarios' => null,
            'ativo' => true,
            'observacoes' => null,
        ];
    }

    public function inativo(): static
    {
        return $this->state(fn () => ['ativo' => false]);
    }
}
