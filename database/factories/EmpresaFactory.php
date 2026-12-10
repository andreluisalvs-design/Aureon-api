<?php

namespace Database\Factories;

use App\Models\Empresa;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Empresa> */
class EmpresaFactory extends Factory
{
    public function definition(): array
    {
        $nome = 'Laticínio '.fake()->unique()->lastName();

        return [
            'nome' => $nome,
            'razao_social' => $nome.' Ltda',
            'cnpj' => fake()->unique()->cnpj(false),
            'ativa' => true,
        ];
    }

    public function inativa(): static
    {
        return $this->state(fn () => ['ativa' => false]);
    }
}
