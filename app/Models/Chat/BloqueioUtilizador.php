<?php

declare(strict_types=1);

namespace App\Models\Chat;

use App\Models\Autenticacao\Utilizador;
use Carbon\CarbonInterface;
use Database\Factories\Chat\BloqueioUtilizadorFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Representa um bloqueio individual de mensagens privadas.
 *
 * @property int $id
 * @property int $bloqueador_id
 * @property int $bloqueado_id
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Utilizador|null $bloqueador
 * @property-read Utilizador|null $bloqueado
 */
class BloqueioUtilizador extends Model
{
    /** @use HasFactory<BloqueioUtilizadorFactory> */
    use HasFactory;

    /** @var string */
    protected $table = 'bloqueios_utilizadores';

    /** @var list<string> */
    protected $guarded = ['*'];

    /** @var list<string> */
    protected $hidden = [
        'bloqueador',
        'bloqueado',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'bloqueador_id' => 'integer',
            'bloqueado_id' => 'integer',
        ];
    }

    protected static function newFactory(): BloqueioUtilizadorFactory
    {
        return BloqueioUtilizadorFactory::new();
    }

    /** @return BelongsTo<Utilizador, $this> */
    public function bloqueador(): BelongsTo
    {
        return $this->belongsTo(Utilizador::class, 'bloqueador_id');
    }

    /** @return BelongsTo<Utilizador, $this> */
    public function bloqueado(): BelongsTo
    {
        return $this->belongsTo(Utilizador::class, 'bloqueado_id');
    }
}
