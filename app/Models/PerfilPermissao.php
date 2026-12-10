<?php

namespace App\Models;

use App\Enums\Permissao;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Uma permissão concedida a um perfil (operador ou consulta) numa empresa. */
class PerfilPermissao extends Model
{
    use HasUuids;

    protected $table = 'perfis_permissoes';

    protected $fillable = ['perfil', 'permissao'];

    protected function casts(): array
    {
        return ['permissao' => Permissao::class];
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }
}
