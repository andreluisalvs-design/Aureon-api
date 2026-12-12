<?php

namespace App\Support;

/** Valores em reais por extenso, para recibos ("mil e duzentos reais e cinquenta centavos"). */
final class Extenso
{
    private const UNIDADES = ['', 'um', 'dois', 'três', 'quatro', 'cinco', 'seis', 'sete', 'oito', 'nove',
        'dez', 'onze', 'doze', 'treze', 'quatorze', 'quinze', 'dezesseis', 'dezessete', 'dezoito', 'dezenove'];

    private const DEZENAS = ['', '', 'vinte', 'trinta', 'quarenta', 'cinquenta', 'sessenta', 'setenta', 'oitenta', 'noventa'];

    private const CENTENAS = ['', 'cento', 'duzentos', 'trezentos', 'quatrocentos', 'quinhentos',
        'seiscentos', 'setecentos', 'oitocentos', 'novecentos'];

    /** [singular, plural] de cada grupo de três dígitos, do menor para o maior. */
    private const ESCALAS = [['', ''], ['mil', 'mil'], ['milhão', 'milhões'], ['bilhão', 'bilhões']];

    public static function reais(float|string $valor): string
    {
        $centavosTotais = (int) round(((float) $valor) * 100);
        $inteiro = intdiv($centavosTotais, 100);
        $centavos = $centavosTotais % 100;

        if ($inteiro === 0 && $centavos === 0) {
            return 'zero real';
        }

        $partes = [];

        if ($inteiro > 0) {
            // "um milhão de reais", mas "um milhão e cem reais".
            $deReais = $inteiro >= 1_000_000 && $inteiro % 1_000_000 === 0;
            $partes[] = self::numero($inteiro).($deReais ? ' de' : '').($inteiro === 1 ? ' real' : ' reais');
        }

        if ($centavos > 0) {
            $partes[] = self::numero($centavos).($centavos === 1 ? ' centavo' : ' centavos');
        }

        return implode(' e ', $partes);
    }

    public static function numero(int $numero): string
    {
        if ($numero === 0) {
            return 'zero';
        }

        $grupos = [];
        for ($n = $numero; $n > 0; $n = intdiv($n, 1000)) {
            $grupos[] = $n % 1000;
        }

        $textos = [];
        foreach ($grupos as $indice => $grupo) {
            if ($grupo === 0) {
                continue;
            }

            [$singular, $plural] = self::ESCALAS[$indice];
            $texto = match (true) {
                $indice === 1 && $grupo === 1 => 'mil',
                $indice === 0 => self::centena($grupo),
                default => self::centena($grupo).' '.($grupo === 1 ? $singular : $plural),
            };

            array_unshift($textos, ['texto' => $texto, 'valor' => $grupo]);
        }

        // O último grupo entra com "e" quando é menor que cem ou uma centena redonda.
        $saida = '';
        foreach ($textos as $posicao => $parte) {
            if ($posicao === 0) {
                $saida = $parte['texto'];

                continue;
            }

            $ultimo = $posicao === count($textos) - 1;
            $comE = $ultimo && ($parte['valor'] < 100 || $parte['valor'] % 100 === 0);
            $saida .= ($comE ? ' e ' : ' ').$parte['texto'];
        }

        return $saida;
    }

    private static function centena(int $n): string
    {
        if ($n === 100) {
            return 'cem';
        }

        $partes = [];
        if ($n >= 100) {
            $partes[] = self::CENTENAS[intdiv($n, 100)];
            $n %= 100;
        }
        if ($n >= 20) {
            $partes[] = self::DEZENAS[intdiv($n, 10)];
            $n %= 10;
        }
        if ($n > 0) {
            $partes[] = self::UNIDADES[$n];
        }

        return implode(' e ', $partes);
    }
}
