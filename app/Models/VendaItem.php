<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Item de uma venda: quantidade × preço unitário (o valor é calculado pelo banco). */
class VendaItem extends Model
{
    use HasUuids;

    protected $table = 'vendas_itens';

    protected $fillable = ['produto_id', 'ordem', 'quantidade', 'preco_unitario'];

    protected function casts(): array
    {
        return [
            'ordem' => 'integer',
            'quantidade' => 'decimal:3',
            'preco_unitario' => 'decimal:2',
            'valor' => 'decimal:2',
        ];
    }

    public function produto(): BelongsTo
    {
        return $this->belongsTo(Produto::class);
    }
}
