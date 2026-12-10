<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'password', 'master', 'ativo'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasUuids, Notifiable;

    /** Vínculos já consultados nesta requisição, por empresa. */
    private array $vinculosCarregados = [];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'master' => 'boolean',
            'ativo' => 'boolean',
        ];
    }

    public function empresas(): BelongsToMany
    {
        return $this->belongsToMany(Empresa::class, 'usuarios_empresas')
            ->using(UsuarioEmpresa::class)
            ->withPivot(UsuarioEmpresa::COLUNAS_PIVOT)
            ->withTimestamps();
    }

    public function ehMaster(): bool
    {
        return $this->master && $this->ativo;
    }

    /** Vínculo ativo do usuário com a empresa (ou null). */
    public function vinculo(Empresa $empresa): ?UsuarioEmpresa
    {
        if (! array_key_exists($empresa->id, $this->vinculosCarregados)) {
            $this->vinculosCarregados[$empresa->id] = UsuarioEmpresa::query()
                ->where('user_id', $this->id)
                ->where('empresa_id', $empresa->id)
                ->where('ativo', true)
                ->first();
        }

        return $this->vinculosCarregados[$empresa->id];
    }
}
