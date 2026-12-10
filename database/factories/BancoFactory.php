<?php

namespace Database\Factories;

use App\Models\Banco;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Banco> */
class BancoFactory extends Factory
{
    public function definition(): array
    {
        return [
            'codigo' => fake()->unique()->numerify('9##'),
            'nome' => 'Banco '.fake()->unique()->company(),
            'ativo' => true,
        ];
    }
}
