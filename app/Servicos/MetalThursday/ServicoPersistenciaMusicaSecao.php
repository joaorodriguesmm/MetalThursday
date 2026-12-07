<?php

declare(strict_types=1);

namespace App\Servicos\MetalThursday;

use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Models\Musica\Artista;
use App\Models\Musica\Musica;
use App\Servicos\Musica\ServicoIdentidadeMusical;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

/**
 * Resolve a identidade musical de uma secção.
 *
 * Nunca modifica uma música existente nem funde registos
 * automaticamente por coincidência de título.
 *
 * @since 2.0.0
 */
final class ServicoPersistenciaMusicaSecao
{
    public function __construct(
        private readonly ServicoIdentidadeMusical $identidade,
    ) {}

    /**
     * Obtém ou cria a música pretendida.
     *
     * O chamador deve possuir uma transação ativa e invocar este
     * método antes de alterar os atributos originais da secção.
     */
    public function obterMusica(
        SeccaoMetalThursday $seccao,
        int $identificadorArtista,
        string $titulo,
        ?int $identificadorMusica = null,
        bool $criarMusicaNova = false,
    ): Musica {
        if (DB::transactionLevel() < 1) {
            throw new LogicException(
                'A persistência musical exige uma transação ativa.',
            );
        }

        $titulo = trim($titulo);

        if (
            $identificadorArtista < 1
            || $titulo === ''
            || mb_strlen($titulo) > Musica::COMPRIMENTO_MAXIMO_TITULO
            || ($identificadorMusica !== null && $identificadorMusica < 1)
        ) {
            throw new InvalidArgumentException(
                'Os dados da música não são válidos.',
            );
        }

        if ($criarMusicaNova && $identificadorMusica !== null) {
            throw new InvalidArgumentException(
                'Seleciona uma música existente ou cria uma nova, mas não ambas.',
            );
        }

        // Preserva a identidade histórica quando os dados musicais
        // da própria secção não foram alterados.
        if (
            ! $criarMusicaNova
            && $seccao->exists
            && $seccao->musica_id !== null
            && $seccao->artista_id === $identificadorArtista
            && $seccao->titulo === $titulo
            && (
                $identificadorMusica === null
                || $identificadorMusica === $seccao->musica_id
            )
        ) {
            $anterior = Musica::withTrashed()
                ->whereKey($seccao->musica_id)
                ->lockForUpdate()
                ->first();

            if (! $anterior instanceof Musica) {
                throw new LogicException(
                    'A música anteriormente associada deixou de existir.',
                );
            }

            return $anterior;
        }

        $artista = Artista::query()
            ->whereKey($identificadorArtista)
            ->lockForUpdate()
            ->first();

        if (! $artista instanceof Artista) {
            throw new InvalidArgumentException(
                'O artista indicado não está disponível.',
            );
        }

        if ($identificadorMusica !== null) {
            $musica = $this->identidade->obterCandidataParaAssociacao(
                $identificadorArtista,
                $titulo,
                $identificadorMusica,
            );

            if (! $musica instanceof Musica) {
                throw new InvalidArgumentException(
                    'A música selecionada não corresponde aos dados indicados.',
                );
            }

            return $musica;
        }

        $musica = new Musica;
        $musica->titulo = $titulo;
        $musica->saveOrFail();

        // A associação ao artista é estabelecida através da secção.
        // Não publica créditos de conteúdos ainda em preparação.

        return $musica;
    }
}
