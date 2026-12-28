# Normas de interface

A interface do MetalThursday deve manter uma identidade visual consistente,
independentemente da funcionalidade, página ou formulário.

## Formulários

- Apresentar as etiquetas acima dos campos.
- Utilizar etiquetas visíveis e associadas aos respetivos controlos.
- Não utilizar etiquetas flutuantes.
- Não utilizar placeholders.
- Apresentar as etiquetas dos campos obrigatórios a negrito, acompanhadas
  de um asterisco vermelho com `aria-hidden="true"`.
- Apresentar as etiquetas dos campos facultativos com peso normal.
- Atualizar a indicação visual quando a obrigatoriedade for dinâmica.
- Utilizar `form-control` e `form-select` com as dimensões predefinidas.
- Utilizar `form-text` para instruções e informações auxiliares.
- Utilizar `invalid-feedback` para mensagens de validação.
- Associar as informações auxiliares aos respetivos campos quando necessário.
- Manter os grupos de campos e os espaçamentos consistentes.
- Preservar a disposição horizontal responsiva dos campos relacionados.
- Utilizar caixas de seleção e interruptores conforme a natureza da opção.

## Seletores

- Utilizar Tom Select quando a pesquisa ou a seleção múltipla o justifiquem.
- Não apresentar instruções de preenchimento como placeholders.
- Preservar as opções semanticamente relevantes, como «Todos»,
  «Todas as edições» e «Não definido».
- Identificar de forma acessível as opções vazias.
- Preservar a alternativa nativa e a navegação por teclado.

## Botões

- Utilizar botões com fundo preenchido nas ações.
- Utilizar `btn btn-primary` para a ação principal.
- Utilizar `btn btn-secondary` para ações secundárias.
- Utilizar `btn btn-danger` para ações destrutivas.
- Não utilizar variantes `btn-outline-*` nos botões de ação.
- Utilizar as dimensões predefinidas nos botões dos formulários.
- Reservar dimensões compactas para ações contextuais em tabelas,
  cartões e etiquetas, quando necessário.
- Alinhar as ações principais de gravação à direita.

## Componentes auxiliares

- Reutilizar o componente `ajuda-campo` nos ícones de informação.
- Reutilizar o componente `alternador-palavra-passe` nos campos que
  permitem mostrar ou ocultar uma palavra-passe.
- Garantir que os controlos auxiliares possuem uma descrição acessível.
- Os ícones meramente informativos distinguem-se dos botões de ação.

## Navegação

- Identificar claramente a página ou o separador ativo.
- Apresentar o separador ativo com fundo preenchido e texto branco.
- Garantir contraste, acessibilidade e adaptação a dispositivos móveis.

## Estilos

- Centralizar cores, contornos, dimensões e estados no SCSS global.
- Evitar estilos específicos de cada formulário quando exista um padrão comum.
- Evitar classes utilitárias que substituam desnecessariamente as cores
  e os contornos definidos pelo tema.
- Aplicar os mesmos padrões aos elementos Blade e aos elementos criados
  dinamicamente por JavaScript.

## Validação

As alterações à interface devem ser verificadas através de:

- Testes automáticos.
- ESLint.
- Compilação Vite.
- Verificação visual em ecrãs de computador e dispositivos móveis.
- Navegação por teclado e verificação dos estados de erro.
