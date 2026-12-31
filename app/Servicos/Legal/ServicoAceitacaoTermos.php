<?php

declare(strict_types=1);

namespace App\Servicos\Legal;

use App\Models\Autenticacao\Utilizador;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Gere a aceitação expressa das condições de participação.
 */
final class ServicoAceitacaoTermos
{
    /**
     * @return array{versao_termos: string, versao_normas: string, idade_minima: int}
     */
    public function obterCondicoesAtuais(): array
    {
        $termos = config('legal.versoes.termos_e_condicoes');
        $normas = config('legal.versoes.normas_da_comunidade');
        $idadeMinima = config('legal.idade_minima');

        if (
            ! is_string($termos)
            || trim($termos) === ''
            || strlen($termos) > 32
            || ! is_string($normas)
            || trim($normas) === ''
            || strlen($normas) > 32
            || ! is_int($idadeMinima)
            || $idadeMinima < 1
            || $idadeMinima > 255
        ) {
            throw new LogicException('A configuração das condições de participação é inválida.');
        }

        return [
            'versao_termos' => $termos,
            'versao_normas' => $normas,
            'idade_minima' => $idadeMinima,
        ];
    }

    /**
     * Verifica se o utilizador confirmou as condições atualmente apresentadas.
     */
    public function temAceitacaoAtual(Utilizador $utilizador): bool
    {
        $condicoes = $this->obterCondicoesAtuais();

        return DB::table('aceitacoes_termos')
            ->where('utilizador_id', $utilizador->id)
            ->where('versao_termos', $condicoes['versao_termos'])
            ->where('versao_normas', $condicoes['versao_normas'])
            ->where('idade_minima_confirmada', $condicoes['idade_minima'])
            ->exists();
    }

    /**
     * Regista a confirmação sem substituir a prova de uma aceitação anterior.
     *
     * @throws DomainException Quando a confirmação não é expressa ou as condições foram alteradas.
     */
    public function aceitar(
        Utilizador $utilizador,
        string $versaoTermos,
        string $versaoNormas,
        int $idadeMinima,
        bool $aceitouTermosENormas,
        bool $confirmouIdadeMinima,
    ): void {
        if (! $aceitouTermosENormas || ! $confirmouIdadeMinima) {
            throw new DomainException('É necessário aceitar os termos e as normas e confirmar a idade mínima.');
        }

        if ($this->obterCondicoesAtuais() !== [
            'versao_termos' => $versaoTermos,
            'versao_normas' => $versaoNormas,
            'idade_minima' => $idadeMinima,
        ]) {
            throw new DomainException('As condições de participação foram alteradas. Consulta-as novamente.');
        }

        DB::transaction(
            static function () use (
                $utilizador,
                $versaoTermos,
                $versaoNormas,
                $idadeMinima,
            ): void {
                // Serializa aceitações simultâneas do mesmo utilizador.
                Utilizador::query()
                    ->whereKey($utilizador->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $identificacao = [
                    'utilizador_id' => $utilizador->id,
                    'versao_termos' => $versaoTermos,
                    'versao_normas' => $versaoNormas,
                ];

                $anterior = DB::table('aceitacoes_termos')
                    ->where($identificacao)
                    ->lockForUpdate()
                    ->first();

                if ($anterior !== null) {
                    if ((int) $anterior->idade_minima_confirmada !== $idadeMinima) {
                        throw new LogicException('Alterar a idade mínima exige uma nova versão dos termos.');
                    }

                    return;
                }

                DB::table('aceitacoes_termos')->insert([
                    ...$identificacao,
                    'idade_minima_confirmada' => $idadeMinima,
                    'aceite_em' => CarbonImmutable::now('UTC')->format('Y-m-d H:i:s'),
                ]);
            },
            3,
        );
    }
}
