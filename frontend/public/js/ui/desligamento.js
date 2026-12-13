import { formatarData, hojeIso } from '../formatos.js';

/**
 * Diálogo de desligamento: pede a data e devolve a escolha.
 * Usa <dialog> nativo em vez de window.prompt, para validar a data no campo.
 */

function elemento(seletor) {
  return document.querySelector(seletor);
}

let aoConfirmarAtual = null;

export function abrirDesligamento(funcionario, aoConfirmar) {
  const dialogo = elemento('#dialogo-desligamento');
  const campo = elemento('#data_desligamento');

  aoConfirmarAtual = aoConfirmar;
  elemento('#desligamento-texto').textContent = `${funcionario.nome}, admitido(a) em ${formatarData(funcionario.data_admissao)}.`;
  campo.min = funcionario.data_admissao;
  campo.max = hojeIso();
  campo.value = hojeIso();
  mostrarErroDesligamento('');
  definirDesligamentoEmAndamento(false);

  dialogo.showModal();
  campo.focus();
}

export function fecharDesligamento() {
  aoConfirmarAtual = null;
  elemento('#dialogo-desligamento').close();
}

export function mostrarErroDesligamento(mensagem) {
  const erro = elemento('[data-erro-desligamento]');
  const campo = elemento('#data_desligamento');

  erro.textContent = mensagem;
  erro.hidden = mensagem === '';
  campo.classList.toggle('campo-invalido', mensagem !== '');

  if (mensagem === '') {
    campo.removeAttribute('aria-invalid');
  } else {
    campo.setAttribute('aria-invalid', 'true');
    campo.focus();
  }
}

export function definirDesligamentoEmAndamento(emAndamento) {
  const botaoConfirmar = elemento('#botao-confirmar-desligamento');
  botaoConfirmar.disabled = emAndamento;
  botaoConfirmar.setAttribute('aria-busy', String(emAndamento));
}

export function configurarDesligamento() {
  elemento('#form-desligamento').addEventListener('submit', (evento) => {
    evento.preventDefault();
    aoConfirmarAtual?.(elemento('#data_desligamento').value);
  });

  elemento('#botao-cancelar-desligamento').addEventListener('click', fecharDesligamento);
  elemento('#data_desligamento').addEventListener('input', () => mostrarErroDesligamento(''));
}
