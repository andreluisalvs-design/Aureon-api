<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * CNPJ sem máscara com dígitos verificadores válidos.
 * Com $alfanumerico, aceita também o CNPJ alfanumérico da Receita Federal
 * (a partir de julho de 2026): 12 posições com dígitos ou letras maiúsculas + 2 dígitos.
 */
class Cnpj implements ValidationRule
{
    public function __construct(private bool $alfanumerico = false) {}

    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! $this->valido($value)) {
            $fail('Informe um CNPJ válido.');
        }
    }

    private function valido(string $cnpj): bool
    {
        $formato = $this->alfanumerico ? '/^[0-9A-Z]{12}\d{2}$/D' : '/^\d{14}$/D';
        if (preg_match($formato, $cnpj) !== 1 || preg_match('/^(\d)\1{13}$/D', $cnpj) === 1) {
            return false;
        }

        foreach ([12, 13] as $posicao) {
            $soma = 0;
            $peso = $posicao - 7;

            for ($i = 0; $i < $posicao; $i++) {
                // Valor de cada posição = código ASCII - 48 (dígitos valem 0 a 9, letras de 17 a 42).
                $soma += (ord($cnpj[$i]) - 48) * $peso;
                $peso = $peso === 2 ? 9 : $peso - 1;
            }

            $digito = $soma % 11 < 2 ? 0 : 11 - $soma % 11;

            if ((int) $cnpj[$posicao] !== $digito) {
                return false;
            }
        }

        return true;
    }
}
