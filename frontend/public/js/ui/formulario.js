import { formatarCpf, somenteDigitos } from '../cpf.js';
import { formatarTelefone, hojeIso, salarioParaApi, salarioParaCampo } from '../formatos.js';

/**
 * Formulário de cadastro/edição: leitura dos campos, erros por campo
 * e eventos de digitação. Consulta o DOM sob demanda (sem efeito
 * colateral no import).
 */

function elemento(seletor) {
  return document.querySelector(seletor);
}

const CAMPOS = [
  'nome', 'cpf', 'rg', 'data_nascimento', 'email', 'telefone', 'data_admissao', 'salario', 'situacao',
];

function campos() {
  return Object.fromEntries(CAMPOS.map((nome) => [nome, elemento(`#${nome}`)]));
}

export function obterDadosFormulario() {
  const entradas = campos();

  // NFC antes de enviar: o mesmo nome digitado no macOS e no Windows chega
  // igual à API. O salário digitado como "4.500,50" vai como "4500.50".
  return {
    nome: entradas.nome.value.normalize('NFC'),
    cpf: entradas.cpf.value,
    rg: entradas.rg.value.normalize('NFC'),
    data_nascimento: entradas.data_nascimento.value,
    email: entradas.email.value.trim(),
    telefone: entradas.telefone.value,
    salario: salarioParaApi(entradas.salario.value),
    data_admissao: entradas.data_admissao.value,
    situacao: entradas.situacao.value,
  };
}

export function obterIdEmEdicao() {
  const valor = elemento('#funcionario-id').value;

  return valor === '' ? null : Number(valor);
}

/** O calendário do navegador não oferece datas futuras. */
export function limitarDatasAteHoje(hoje = hojeIso()) {
  elemento('#data_nascimento').max = hoje;
  elemento('#data_admissao').max = hoje;
}

export function limparFormulario() {
  elemento('#form-funcionario').reset();
  elemento('#funcionario-id').value = '';
  limparErros();
  elemento('#titulo-formulario').textContent = 'Novo funcionário';
  elemento('#botao-salvar').textContent = 'Cadastrar';
  elemento('#botao-cancelar').hidden = true;
}

export function iniciarEdicao(funcionario) {
  const entradas = campos();

  elemento('#funcionario-id').value = String(funcionario.id);
  entradas.nome.value = funcionario.nome;
  entradas.cpf.value = formatarCpf(funcionario.cpf);
  entradas.rg.value = funcionario.rg;
  entradas.data_nascimento.value = funcionario.data_nascimento;
  entradas.email.value = funcionario.email;
  entradas.telefone.value = formatarTelefone(funcionario.telefone);
  entradas.data_admissao.value = funcionario.data_admissao;
  entradas.salario.value = salarioParaCampo(funcionario.salario);
  entradas.situacao.value = funcionario.situacao;
  limparErros();

  elemento('#titulo-formulario').textContent = `Editar funcionário #${funcionario.id}`;
  elemento('#botao-salvar').textContent = 'Salvar alterações';
  elemento('#botao-cancelar').hidden = false;

  elemento('#form-funcionario').scrollIntoView({ behavior: 'smooth', block: 'start' });
  entradas.nome.focus({ preventScroll: true });
}

export function mostrarErros(erros) {
  const entradas = campos();
  limparErros();
  let primeiroCampo = null;

  Object.entries(erros).forEach(([campo, mensagem]) => {
    const entrada = entradas[campo];
    const textoErro = document.querySelector(`[data-erro-de="${campo}"]`);

    if (textoErro) {
      textoErro.textContent = mensagem;
      textoErro.hidden = false;
    }

    if (entrada) {
      entrada.classList.add('campo-invalido');
      entrada.setAttribute('aria-invalid', 'true');
      primeiroCampo ??= entrada;
    }
  });

  primeiroCampo?.focus();
}

export function limparErros() {
  Object.values(campos()).forEach((entrada) => {
    entrada.classList.remove('campo-invalido');
    entrada.removeAttribute('aria-invalid');
  });

  document.querySelectorAll('[data-erro-de]').forEach((textoErro) => {
    textoErro.textContent = '';
    textoErro.hidden = true;
  });
}

export function aoSubmeter(handler) {
  elemento('#form-funcionario').addEventListener('submit', handler);
}

/**
 * Estado visual do envio: o botão desabilitado impede o clique duplo e o
 * aria-busy avisa a tecnologia assistiva que a requisição está em curso.
 */
export function definirEnvioEmAndamento(emAndamento) {
  const botao = elemento('#botao-salvar');

  botao.disabled = emAndamento;
  botao.setAttribute('aria-busy', String(emAndamento));
}

export function aoCancelarEdicao(handler) {
  elemento('#botao-cancelar').addEventListener('click', handler);
}

export function configurarEventosDeFormulario() {
  const entradas = campos();

  entradas.cpf.addEventListener('input', () => aplicarMascaraDeCpf(entradas.cpf));
  entradas.telefone.addEventListener('input', () => aplicarMascaraDeTelefone(entradas.telefone));

  Object.entries(entradas).forEach(([nome, entrada]) => {
    entrada.addEventListener('input', () => limparErroCampo(nome));
  });
}

/**
 * Aplica a máscara preservando a posição do cursor.
 *
 * Sem isso, reescrever o value joga o cursor para o fim a cada tecla, e
 * corrigir um dígito no meio do CPF fica impossível. A posição é recalculada
 * contando quantos dígitos existiam antes do cursor — pontuação não conta,
 * porque a máscara muda a quantidade de pontos mesmo com os mesmos dígitos.
 */
export function aplicarMascaraDeCpf(entrada) {
  aplicarMascara(entrada, formatarCpf);
}

/** Mesma técnica do CPF: "(31) 98765-4321", com o cursor no lugar. */
export function aplicarMascaraDeTelefone(entrada) {
  aplicarMascara(entrada, formatarTelefone);
}

function aplicarMascara(entrada, formatar) {
  const posicaoAnterior = entrada.selectionStart ?? entrada.value.length;
  const digitosAntesDoCursor = somenteDigitos(entrada.value.slice(0, posicaoAnterior)).length;
  const formatado = formatar(entrada.value);

  if (formatado === entrada.value) {
    return;
  }

  entrada.value = formatado;

  const novaPosicao = posicaoAposDigitos(formatado, digitosAntesDoCursor);
  entrada.setSelectionRange(novaPosicao, novaPosicao);
}

function posicaoAposDigitos(texto, quantidade) {
  if (quantidade === 0) {
    return 0;
  }

  let contados = 0;

  for (let indice = 0; indice < texto.length; indice += 1) {
    if (/\d/.test(texto[indice])) {
      contados += 1;

      if (contados === quantidade) {
        return indice + 1;
      }
    }
  }

  return texto.length;
}

function limparErroCampo(campo) {
  const entrada = campos()[campo];
  const textoErro = document.querySelector(`[data-erro-de="${campo}"]`);

  entrada.classList.remove('campo-invalido');
  entrada.removeAttribute('aria-invalid');

  if (textoErro) {
    textoErro.textContent = '';
    textoErro.hidden = true;
  }
}
