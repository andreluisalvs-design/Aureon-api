<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Preço do litro de um produtor, valendo a partir de uma data (histórico). */
class PrecoLitro extends Model
{
    use HasUuids;

    protected $table = 'precos_litro';

    protected $fillable = ['empresa_id', 'preco_litro', 'vigente_desde', 'registrado_por'];

    protected function casts(): array
    {
        return [
            'preco_litro' => 'decimal:4',
            'vigente_desde' => 'date:Y-m-d',
        ];
    }

    public function fornecedor(): BelongsTo
    {
        return $this->belongsTo(Fornecedor::class);
    }
}
