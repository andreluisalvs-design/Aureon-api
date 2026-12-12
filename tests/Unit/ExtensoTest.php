<?php

namespace Tests\Unit;

use App\Support\Extenso;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ExtensoTest extends TestCase
{
    /** @return array<string, array{float, string}> */
    public static function valores(): array
    {
        return [
            'zero' => [0, 'zero real'],
            'só centavos' => [0.5, 'cinquenta centavos'],
            'um real' => [1, 'um real'],
            'cem' => [100, 'cem reais'],
            'cento e um' => [101, 'cento e um reais'],
            'mil' => [1000, 'mil reais'],
            'mil e cem' => [1100, 'mil e cem reais'],
            'mil e pouco' => [1234.56, 'mil duzentos e trinta e quatro reais e cinquenta e seis centavos'],
            'milhão exato' => [2000000, 'dois milhões de reais'],
            'milhão e cem' => [1000100, 'um milhão e cem reais'],
            'um centavo' => [21000.01, 'vinte e um mil reais e um centavo'],
        ];
    }

    #[DataProvider('valores')]
    public function test_escreve_reais_por_extenso(float $valor, string $esperado): void
    {
        $this->assertSame($esperado, Extenso::reais($valor));
    }
}
