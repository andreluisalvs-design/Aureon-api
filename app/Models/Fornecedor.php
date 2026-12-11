<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Fornecedor extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'fornecedores';

    protected $fillable = [
        'codigo', 'nome', 'linha', 'telefone', 'preco_litro',
        'dados_bancarios', 'ativo', 'observacoes',
    ];

    protected $hidden = ['dados_bancarios'];

    protected function casts(): array
    {
        return [
            'preco_litro' => 'decimal:4',
            'ativo' => 'boolean',
        ];
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    public function lancamentos(): HasMany
    {
        return $this->hasMany(Lancamento::class);
    }
}
