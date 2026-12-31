import ValidadorFormulario from '../modulos/ValidadorFormulario.js';
import { regrasCondicoesParticipacao, mensagensCondicoesParticipacao }
    from '../modulos/ValidacaoCondicoesParticipacao.js';

const formulario = document.getElementById('formulario-aceitar-termos');

if (formulario instanceof HTMLFormElement) {
    new ValidadorFormulario(formulario, {
        regras: regrasCondicoesParticipacao,
        mensagens: mensagensCondicoesParticipacao,
    });
}
