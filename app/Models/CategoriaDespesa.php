<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CategoriaDespesa extends Model
{
    use HasFactory, HasUuids;

    public const TIPOS = ['operacional', 'extra', 'fornecedor'];

    public const REGRAS = ['nenhum', 'quando_pago', 'confirmacao_manual'];

    protected $table = 'categorias_despesas';

    protected $fillable = ['nome', 'tipo', 'regra_abatimento', 'ativo'];

    protected function casts(): array
    {
        return ['ativo' => 'boolean'];
    }

    public function despesas(): HasMany
    {
        return $this->hasMany(Despesa::class, 'categoria_id');
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }
}
