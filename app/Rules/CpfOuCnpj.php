<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class CpfOuCnpj implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && strlen($value) === 14) {
            (new Cnpj)->validate($attribute, $value, $fail);

            return;
        }

        if (! is_string($value) || ! $this->cpfValido($value)) {
            $fail('Informe um CPF ou CNPJ válido.');
        }
    }

    private function cpfValido(string $cpf): bool
    {
        if (! preg_match('/^[0-9]{11}$/D', $cpf) || preg_match('/^([0-9])\1{10}$/D', $cpf)) {
            return false;
        }

        foreach ([9, 10] as $posicao) {
            $soma = 0;
            for ($i = 0; $i < $posicao; $i++) {
                $soma += (int) $cpf[$i] * ($posicao + 1 - $i);
            }

            if ((int) $cpf[$posicao] !== (10 * $soma % 11) % 10) {
                return false;
            }
        }

        return true;
    }
}
