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

        if (! is_string($value) || ! Cpf::valido($value)) {
            $fail('Informe um CPF ou CNPJ válido.');
        }
    }
}
