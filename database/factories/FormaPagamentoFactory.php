<?php

namespace Database\Factories;

use App\Models\Empresa;
use App\Models\FormaPagamento;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<FormaPagamento> */
class FormaPagamentoFactory extends Factory
{
    public function definition(): array
    {
        $nome = fake()->unique()->word();

        return [
            'empresa_id' => Empresa::factory(),
            'nome' => $nome,
            'codigo' => Str::slug($nome).'-'.Str::lower(Str::random(6)),
            'ativo' => true,
        ];
    }
}
