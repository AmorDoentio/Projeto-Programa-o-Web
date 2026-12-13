/**
 * Feedback ao usuário (mensagens e estado de carregamento dos campos).
 * Consulta o DOM sob demanda: importar este módulo não acessa a página.
 */

/** Um temporizador por área: cada tela tem a sua mensagem. */
const temporizadores = new Map();

/**
 * `seletor` escolhe a área: a da tela de funcionários por padrão, ou a de
 * departamentos/cargos (#mensagem-departamentos, #mensagem-cargos).
 */
export function exibirMensagem(texto, tipo = 'info', seletor = '#mensagem') {
  const area = document.querySelector(seletor);

  window.clearTimeout(temporizadores.get(seletor));
  area.textContent = texto;
  area.className = `mensagem mensagem--${tipo}`;
  area.hidden = false;

  if (tipo === 'sucesso') {
    temporizadores.set(seletor, window.setTimeout(() => {
      area.hidden = true;
    }, 5000));
  }
}
