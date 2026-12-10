<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;

/** Violação de regra de negócio: vira resposta 422 com a mensagem em português. */
class RegraNegocioException extends Exception
{
    /** @param  array<int, array{codigo: string, mensagem: string}>  $detalhes */
    public function __construct(string $mensagem, private array $detalhes = [], private int $status = 422)
    {
        parent::__construct($mensagem);
    }

    public function render(): JsonResponse
    {
        return response()->json(array_filter([
            'message' => $this->getMessage(),
            'detalhes' => $this->detalhes ?: null,
        ]), $this->status);
    }
}
