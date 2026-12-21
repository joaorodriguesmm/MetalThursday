import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import navegarParaMusicaFavorita from '../../../resources/js/modulos/NavegadorMusicasFavoritas.js';

describe('NavegadorMusicasFavoritas', () => {
    let deslocamentoOriginal;

    beforeEach(() => {
        document.body.innerHTML = `
            <section id="seccao-10" tabindex="-1">
                <h3 id="musica-seccao-10" data-destino-favorito tabindex="-1">Música</h3>
            </section>
            <section id="seccao-20" tabindex="-1">
                <details data-lista-faixas>
                    <summary>Faixas</summary>
                    <ol>
                        <li id="faixa-20-5" data-destino-favorito tabindex="-1">Faixa</li>
                    </ol>
                </details>
            </section>
            <section id="seccao-30" tabindex="-1">
                <details data-lista-faixas>
                    <summary>Outras faixas</summary>
                    <ol>
                        <li id="faixa-30-5" data-destino-favorito tabindex="-1">Outra faixa</li>
                    </ol>
                </details>
            </section>
        `;

        deslocamentoOriginal = HTMLElement.prototype.scrollIntoView;
        HTMLElement.prototype.scrollIntoView = vi.fn();
        window.history.replaceState({}, '', '/metal-thursday/20');
    });

    afterEach(() => {
        if (deslocamentoOriginal === undefined) {
            delete HTMLElement.prototype.scrollIntoView;
        } else {
            HTMLElement.prototype.scrollIntoView = deslocamentoOriginal;
        }

        window.history.replaceState({}, '', '/');
        document.body.replaceChildren();
    });

    it('abre apenas a lista da ocorrência pretendida e coloca a faixa em foco', () => {
        window.history.replaceState({}, '', '/metal-thursday/20#faixa-20-5');

        navegarParaMusicaFavorita();

        const destino = document.getElementById('faixa-20-5');
        expect(document.activeElement).toBe(destino);
        expect(destino.closest('details').open).toBe(true);
        expect(document.getElementById('faixa-30-5').closest('details').open).toBe(false);
        expect(HTMLElement.prototype.scrollIntoView).toHaveBeenCalledOnce();
    });

    it('coloca uma música individual em foco sem abrir listas', () => {
        window.history.replaceState({}, '', '/metal-thursday/20#musica-seccao-10');

        navegarParaMusicaFavorita();

        expect(document.activeElement).toBe(document.getElementById('musica-seccao-10'));
        expect(document.querySelectorAll('details[open]')).toHaveLength(0);
    });

    it.each(['', '#seccao-20', '#faixa-20-invalida', '#faixa-99-5'])(
        'não altera listas nem foco para um fragmento não utilizável: %s',
        (fragmento) => {
            window.history.replaceState({}, '', `/metal-thursday/20${fragmento}`);

            navegarParaMusicaFavorita();

            expect(document.querySelectorAll('details[open]')).toHaveLength(0);
            expect(HTMLElement.prototype.scrollIntoView).not.toHaveBeenCalled();
        },
    );

    it('regressa à secção se a faixa já não existir', () => {
        window.history.replaceState({}, '', '/metal-thursday/20#faixa-20-99');

        navegarParaMusicaFavorita();

        expect(document.activeElement).toBe(document.getElementById('seccao-20'));
        expect(document.querySelectorAll('details[open]')).toHaveLength(0);
        expect(HTMLElement.prototype.scrollIntoView).toHaveBeenCalledOnce();
    });
});
