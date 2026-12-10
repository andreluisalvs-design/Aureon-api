<?php

namespace Database\Factories;

use App\Models\CategoriaDespesa;
use App\Models\Empresa;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CategoriaDespesa> */
class CategoriaDespesaFactory extends Factory
{
    public function definition(): array
    {
        return [
            'empresa_id' => Empresa::factory(),
            'nome' => fake()->unique()->words(2, true),
            'tipo' => 'operacional',
            'regra_abatimento' => 'nenhum',
            'ativo' => true,
        ];
    }

    /** Categoria de despesa de fornecedor (abatível no fechamento). */
    public function fornecedor(string $regra = 'quando_pago'): static
    {
        return $this->state(fn () => ['tipo' => 'fornecedor', 'regra_abatimento' => $regra]);
    }
}
