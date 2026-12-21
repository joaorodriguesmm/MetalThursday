<?php

declare(strict_types=1);

namespace App\Models\Interacoes;

use App\Models\Autenticacao\Utilizador;
use App\Models\Musica\Musica;
use Carbon\CarbonInterface;
use Database\Factories\Interacoes\MusicaFavoritaUtilizadorFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Representa uma música guardada nos favoritos pessoais de um utilizador.
 *
 * A identidade é independente das ocorrências nas MetalThursdays.
 * Este registo não representa uma posição no TOP 3 de uma edição.
 *
 * @property int $id
 * @property int $utilizador_id
 * @property int $musica_id
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Utilizador|null $utilizador
 * @property-read Musica|null $musica
 *
 * @since 2.0.0
 */
class MusicaFavoritaUtilizador extends Model
{
    /** @use HasFactory<MusicaFavoritaUtilizadorFactory> */
    use HasFactory;

    /** @var string */
    protected $table = 'musicas_favoritas_utilizadores';

    /** @var list<string> */
    protected $guarded = ['*'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'utilizador_id' => 'integer',
            'musica_id' => 'integer',
        ];
    }

    protected static function newFactory(): MusicaFavoritaUtilizadorFactory
    {
        return MusicaFavoritaUtilizadorFactory::new();
    }

    /**
     * Obtém o proprietário dos favoritos.
     *
     * @return BelongsTo<Utilizador, $this>
     */
    public function utilizador(): BelongsTo
    {
        return $this->belongsTo(
            Utilizador::class,
            'utilizador_id',
        );
    }

    /**
     * Obtém a música enquanto não estiver eliminada logicamente.
     *
     * @return BelongsTo<Musica, $this>
     */
    public function musica(): BelongsTo
    {
        return $this->belongsTo(
            Musica::class,
            'musica_id',
        );
    }
}
