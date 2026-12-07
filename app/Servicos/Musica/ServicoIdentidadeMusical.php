<?php

declare(strict_types=1);

namespace App\Servicos\Musica;

use App\Models\MetalThursday\MetalThursday;
use App\Models\Musica\Artista;
use App\Models\Musica\Musica;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Identifica músicas candidatas à reutilização no catálogo.
 *
 * A correspondência constitui uma sugestão e nunca uma confirmação
 * automática de identidade ou de autoria musical.
 *
 * @since 2.0.0
 */
final class ServicoIdentidadeMusical
{
    public const LIMITE_CANDIDATAS = 20;

    /**
     * @return Collection<int, Musica>
     */
    public function obterCandidatas(
        int $identificadorArtista,
        string $titulo,
    ): Collection {
        $titulo = trim($titulo);

        if (
            $identificadorArtista < 1
            || $titulo === ''
            || mb_strlen($titulo) > Musica::COMPRIMENTO_MAXIMO_TITULO
            || ! Artista::query()->whereKey($identificadorArtista)->exists()
        ) {
            return new Collection;
        }

        $diretas = DB::table('artista_musica')
            ->where('artista_id', $identificadorArtista)
            ->select('musica_id');

        $porLancamentos = DB::table('faixas_lancamento as f')
            ->join('lancamentos as l', 'l.id', '=', 'f.lancamento_id')
            ->join('artista_lancamento as a', 'a.lancamento_id', '=', 'l.id')
            ->where('a.artista_id', $identificadorArtista)
            ->whereNull('l.deleted_at')
            ->select('f.musica_id');

        $porSeccoesMusicais = DB::table('seccoes_metal_thursday as s')
            ->join('tipos_seccao as t', 't.id', '=', 's.tipo_seccao_id')
            ->where('s.artista_id', $identificadorArtista)
            ->where('t.identificador', 'musica')
            ->where('t.exige_detalhes', true)
            ->whereNull('s.deleted_at')
            ->whereNotNull('s.musica_id')
            ->whereIn(
                's.metal_thursday_id',
                MetalThursday::query()->publicadas()->select('id'),
            )
            ->select('s.musica_id');

        $porSeccoesLancamentos = DB::table('seccoes_metal_thursday as s')
            ->join('tipos_seccao as t', 't.id', '=', 's.tipo_seccao_id')
            ->join('lancamentos as l', 'l.id', '=', 's.lancamento_id')
            ->join('faixas_lancamento as f', 'f.lancamento_id', '=', 'l.id')
            ->where('s.artista_id', $identificadorArtista)
            ->where('t.identificador', 'lancamento')
            ->where('t.exige_detalhes', true)
            ->whereNull('s.deleted_at')
            ->whereNull('l.deleted_at')
            ->whereIn(
                's.metal_thursday_id',
                MetalThursday::query()->publicadas()->select('id'),
            )
            ->select('f.musica_id');

        $identificadores = $diretas
            ->union($porLancamentos)
            ->union($porSeccoesMusicais)
            ->union($porSeccoesLancamentos);

        return Musica::query()
            ->where('titulo', $titulo)
            ->whereIn('id', $identificadores)
            ->orderBy('id')
            ->limit(self::LIMITE_CANDIDATAS)
            ->get();
    }
}
