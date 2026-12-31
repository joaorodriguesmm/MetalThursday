/**
 * Regras de validação comuns à confirmação das condições de participação
 * no registo por convite e na aceitação de versões posteriores.
 */
export const regrasCondicoesParticipacao = {
    aceitou_termos_e_normas: ['obrigatorio'],
    confirmou_idade_minima: ['obrigatorio'],
};

export const mensagensCondicoesParticipacao = {
    aceitou_termos_e_normas: {
        obrigatorio: 'É necessário aceitar os termos e as normas da comunidade.',
    },
    confirmou_idade_minima: {
        obrigatorio: 'É necessário confirmar a idade mínima de participação.',
    },
};
