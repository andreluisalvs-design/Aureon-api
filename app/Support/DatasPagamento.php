<?php

namespace App\Support;

use App\Services\FechamentoService;
use Carbon\CarbonImmutable;

/**
 * Limites das datas de pagamento e recebimento: nada antes de 2000 (erro de
 * digitação) nem depois de hoje no horário de Brasília (pagamento ainda não feito).
 */
final class DatasPagamento
{
    public const MINIMA = '2000-01-01';

    public static function hoje(): string
    {
        return CarbonImmutable::now(FechamentoService::FUSO)->toDateString();
    }

    /** @return list<string> */
    public static function regras(): array
    {
        return ['date_format:Y-m-d', 'after_or_equal:'.self::MINIMA, 'before_or_equal:'.self::hoje()];
    }

    /** @return array<string, string> */
    public static function mensagens(string $campo, string $nome = 'pagamento'): array
    {
        return [
            "{$campo}.after_or_equal" => "Confira o ano da data do {$nome}.",
            "{$campo}.before_or_equal" => "A data do {$nome} não pode ser depois de hoje.",
        ];
    }
}
