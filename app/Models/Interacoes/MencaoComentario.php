<?php

declare(strict_types=1);

namespace App\Models\Interacoes;

use App\Models\Autenticacao\Utilizador;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Regista as ocorrências atuais e o histórico de uma menção.
 *
 * @property int $id
 * @property int $comentario_id
 * @property int $utilizador_id
 * @property int|null $causador_id
 * @property list<array{inicio: int, comprimento: int, texto: string}> $ocorrencias
 * @property CarbonInterface|null $removida_em
 * @property CarbonInterface|null $notificada_em
 * @property-read Utilizador $utilizador
 * @property-read Utilizador|null $causador
 * @property-read Comentario|null $comentario
 *
 * @since 2.0.0
 */
final class MencaoComentario extends Model
{
    protected $table = 'mencoes_comentarios';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'comentario_id' => 'integer',
            'utilizador_id' => 'integer',
            'causador_id' => 'integer',
            'ocorrencias' => 'array',
            'removida_em' => 'datetime',
            'notificada_em' => 'datetime',
        ];
    }

    /** @return BelongsTo<Utilizador, $this> */
    public function causador(): BelongsTo
    {
        return $this->belongsTo(Utilizador::class, 'causador_id');
    }

    /** @return BelongsTo<Utilizador, $this> */
    public function utilizador(): BelongsTo
    {
        return $this->belongsTo(Utilizador::class, 'utilizador_id');
    }

    /** @return BelongsTo<Comentario, $this> */
    public function comentario(): BelongsTo
    {
        return $this->belongsTo(Comentario::class, 'comentario_id');
    }
}
