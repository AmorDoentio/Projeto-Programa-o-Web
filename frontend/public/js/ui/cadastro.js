import { salarioParaApi, salarioParaCampo, textoDaFaixa } from '../formatos.js';
import { exibirMensagem } from './mensagens.js';
import { rotuloPerfil } from '../perfil.js';

/**
 * Telas de departamentos e cargos: um formulário (criar e editar) e uma
 * tabela com Editar e Excluir. As duas funcionam igual; o que muda fica na
 * configuração (campos, colunas e textos). Consulta o DOM sob demanda.
 */

/** Células da tabela de departamentos, em texto. */
export function celulasDeDepartamento(departamento) {
  return [
    departamento.nome,
    departamento.descricao === '' ? '—' : departamento.descricao,
    String(departamento.funcionarios_ativos),
  ];
}

/** Células da tabela de cargos, em texto. */
export function celulasDeCargo(cargo) {
  return [cargo.nome, textoDaFaixa(cargo), String(cargo.funcionarios_ativos)];
}

export const DEPARTAMENTO = {
  singular: 'departamento',
  plural: 'departamentos',
  artigo: 'o',
  titulo: 'Departamento',
  campos: ['nome', 'descricao'],
  celulas: celulasDeDepartamento,
  /** Do formulário para a API. */
  ler: (form) => ({
    nome: form.elements.nome.value.normalize('NFC'),
    descricao: form.elements.descricao.value.normalize('NFC'),
  }),
  /** Da API para o formulário. */
  preencher: (form, item) => {
    form.elements.nome.value = item.nome;
    form.elements.descricao.value = item.descricao;
  },
};

export const CARGO = {
  singular: 'cargo',
  plural: 'cargos',
  artigo: 'o',
  titulo: 'Cargo',
  campos: ['nome', 'salario_minimo', 'salario_maximo'],
  celulas: celulasDeCargo,
  ler: (form) => ({
    nome: form.elements.nome.value.normalize('NFC'),
    salario_minimo: salarioParaApi(form.elements.salario_minimo.value),
    salario_maximo: salarioParaApi(form.elements.salario_maximo.value),
  }),
  preencher: (form, item) => {
    form.elements.nome.value = item.nome;
    form.elements.salario_minimo.value = salarioParaCampo(item.salario_minimo);
    form.elements.salario_maximo.value = salarioParaCampo(item.salario_maximo);
  },
};

/** Células da tabela de usuários (acessos ao sistema), em texto. */
export function celulasDeUsuario(usuario) {
  return [
    usuario.email,
    usuario.perfil_rotulo ?? rotuloPerfil(usuario.perfil),
    usuario.funcionario?.nome ?? '—',
    usuario.ativo ? 'Ativo' : 'Inativo',
  ];
}

/**
 * Usuários: a senha só vai quando digitada (na edição, vazia mantém a
 * atual) e o campo nunca é preenchido com a senha guardada.
 */
export const USUARIO = {
  singular: 'usuário',
  plural: 'usuarios',
  artigo: 'o',
  titulo: 'Usuário',
  campos: ['email', 'perfil', 'funcionario_id', 'senha'],
  primeiroCampo: 'email',
  idDoForm: 'usuario',
  nomeDe: (item) => item.email,
  celulas: celulasDeUsuario,
  ler: (form) => ({
    email: form.elements.email.value.trim(),
    perfil: form.elements.perfil.value,
    funcionario_id: form.elements.funcionario_id.value === '' ? null : Number(form.elements.funcionario_id.value),
    senha: form.elements.senha.value,
    ativo: form.elements.ativo.checked,
  }),
  preencher: (form, item) => {
    form.elements.email.value = item.email;
    form.elements.perfil.value = item.perfil;
    form.elements.funcionario_id.value = item.funcionario === null ? '' : String(item.funcionario.id);
    form.elements.senha.value = '';
    form.elements.ativo.checked = item.ativo;
  },
};

/**
 * Liga uma tela de cadastro à API.
 *
 * @param {object} tipo DEPARTAMENTO ou CARGO
 * @param {object} dependencias api (listar/criar/atualizar/remover), validar
 *   (dados → { campo: mensagem }), aoMudar (chamado depois de salvar ou
 *   excluir, para atualizar os selects da tela de funcionários) e ApiError
 */
export function criarTelaDeCadastro(tipo, { api, validar, aoMudar = () => {}, ApiError }) {
  const idDoForm = tipo.idDoForm ?? tipo.singular;
  const nomeDe = tipo.nomeDe ?? ((item) => item.nome);
  const form = document.querySelector(`#form-${idDoForm}`);
  const titulo = document.querySelector(`#titulo-form-${idDoForm}`);
  const corpo = document.querySelector(`#corpo-${tipo.plural}`);
  const vazio = document.querySelector(`#vazio-${tipo.plural}`);
  const botaoSalvar = form.querySelector('[data-botao="salvar"]');
  const botaoCancelar = form.querySelector('[data-botao="cancelar"]');
  const areaMensagem = `#mensagem-${tipo.plural}`;
  const emAndamento = new Set();
  let enviando = false;
  let ultimoCarregamento = 0;

  const avisar = (texto, estilo) => exibirMensagem(texto, estilo, areaMensagem);

  function idEmEdicao() {
    return form.elements.id.value === '' ? null : Number(form.elements.id.value);
  }

  function limparErros() {
    tipo.campos.forEach((campo) => {
      form.elements[campo].classList.remove('campo-invalido');
      form.elements[campo].removeAttribute('aria-invalid');
    });
    form.querySelectorAll('[data-erro]').forEach((erro) => {
      erro.textContent = '';
      erro.hidden = true;
    });
  }

  function mostrarErros(erros) {
    limparErros();
    let primeiro = null;

    Object.entries(erros).forEach(([campo, mensagem]) => {
      const texto = form.querySelector(`[data-erro="${campo}"]`);
      const entrada = form.elements[campo];

      if (texto) {
        texto.textContent = mensagem;
        texto.hidden = false;
      }

      if (entrada) {
        entrada.classList.add('campo-invalido');
        entrada.setAttribute('aria-invalid', 'true');
        primeiro ??= entrada;
      }
    });

    primeiro?.focus();
  }

  function limparFormulario() {
    form.reset();
    form.elements.id.value = '';
    limparErros();
    titulo.textContent = `Novo ${tipo.singular}`;
    botaoSalvar.textContent = 'Cadastrar';
    botaoCancelar.hidden = true;
  }

  function iniciarEdicao(item) {
    limparErros();
    form.elements.id.value = String(item.id);
    tipo.preencher(form, item);
    titulo.textContent = `Editar ${tipo.singular}: ${nomeDe(item)}`;
    botaoSalvar.textContent = 'Salvar alterações';
    botaoCancelar.hidden = false;
    form.scrollIntoView({ behavior: 'smooth', block: 'start' });
    form.elements[tipo.primeiroCampo ?? 'nome'].focus({ preventScroll: true });
  }

  function tratarErro(erro, padrao, { destacarCampos = false } = {}) {
    if (erro instanceof ApiError) {
      if (destacarCampos && Object.keys(erro.fields).length > 0) {
        mostrarErros(erro.fields);
      }

      avisar(erro.message, 'erro');
      return;
    }

    console.error(erro);
    avisar(padrao, 'erro');
  }

  function botao(texto, rotulo, classe, item, aoClicar) {
    const elemento = document.createElement('button');
    elemento.type = 'button';
    elemento.className = classe;
    elemento.textContent = texto;
    elemento.setAttribute('aria-label', rotulo);
    elemento.dataset.acaoId = String(item.id);
    elemento.addEventListener('click', aoClicar);

    return elemento;
  }

  function linha(item) {
    const tr = document.createElement('tr');

    tipo.celulas(item).forEach((texto, indice) => {
      const td = document.createElement('td');
      td.textContent = texto;

      if (indice > 0 && tipo === CARGO) {
        td.className = 'celula-numero';
      }

      tr.append(td);
    });

    const acoes = document.createElement('td');
    const grupo = document.createElement('div');
    grupo.className = 'grupo-acoes';
    grupo.append(
      botao('Editar', `Editar ${nomeDe(item)}`, 'botao-acao', item, () => iniciarEdicao(item)),
      botao('Excluir', `Excluir ${nomeDe(item)}`, 'botao-acao botao-acao--perigo', item, () => excluir(item)),
    );
    acoes.append(grupo);
    tr.append(acoes);

    return tr;
  }

  async function carregar() {
    const numero = ++ultimoCarregamento;

    try {
      const itens = await api.listar();

      if (numero !== ultimoCarregamento) {
        return [];
      }

      corpo.replaceChildren(...itens.map(linha));
      vazio.hidden = itens.length > 0;

      return itens;
    } catch (erro) {
      if (numero === ultimoCarregamento) {
        corpo.replaceChildren();
        tratarErro(erro, `Não foi possível carregar os ${tipo.plural}.`);
      }

      return [];
    }
  }

  async function salvar(evento) {
    evento.preventDefault();

    if (enviando) {
      return;
    }

    const dados = tipo.ler(form);
    const erros = validar(dados, { editando: idEmEdicao() !== null });

    if (Object.keys(erros).length > 0) {
      mostrarErros(erros);
      avisar('Revise os campos destacados antes de enviar.', 'erro');
      return;
    }

    limparErros();
    const id = idEmEdicao();
    enviando = true;
    botaoSalvar.disabled = true;
    botaoSalvar.setAttribute('aria-busy', 'true');

    try {
      if (id === null) {
        const criado = await api.criar(dados);
        avisar(`${tipo.titulo} "${nomeDe(criado)}" cadastrado com sucesso.`, 'sucesso');
      } else {
        await api.atualizar(id, dados);
        avisar(`${tipo.titulo} atualizado com sucesso.`, 'sucesso');
      }

      limparFormulario();
      await carregar();
      await aoMudar();
    } catch (erro) {
      if (id !== null && erro instanceof ApiError && erro.status === 404) {
        limparFormulario();
        await carregar();
        avisar(`Este ${tipo.singular} foi excluído e não pode mais ser editado.`, 'erro');
        return;
      }

      tratarErro(erro, `Não foi possível salvar o ${tipo.singular}.`, { destacarCampos: true });
    } finally {
      enviando = false;
      botaoSalvar.disabled = false;
      botaoSalvar.setAttribute('aria-busy', 'false');
    }
  }

  async function excluir(item) {
    if (emAndamento.has(item.id)) {
      return;
    }

    if (!window.confirm(`Excluir ${tipo.artigo} ${tipo.singular} "${nomeDe(item)}"?`)) {
      return;
    }

    emAndamento.add(item.id);
    corpo.querySelectorAll(`[data-acao-id="${item.id}"]`).forEach((b) => { b.disabled = true; });

    try {
      await api.remover(item.id);

      if (idEmEdicao() === item.id) {
        limparFormulario();
      }

      avisar(`${tipo.titulo} excluído com sucesso.`, 'sucesso');
      await carregar();
      await aoMudar();
    } catch (erro) {
      // 409: ainda há funcionários vinculados. A mensagem da API diz quantos.
      tratarErro(erro, `Não foi possível excluir o ${tipo.singular}.`);
      corpo.querySelectorAll(`[data-acao-id="${item.id}"]`).forEach((b) => { b.disabled = false; });
    } finally {
      emAndamento.delete(item.id);
    }
  }

  form.addEventListener('submit', salvar);
  botaoCancelar.addEventListener('click', () => {
    limparFormulario();
    avisar('Edição cancelada.', 'info');
  });
  tipo.campos.forEach((campo) => {
    form.elements[campo].addEventListener('input', () => {
      form.elements[campo].classList.remove('campo-invalido');
      form.elements[campo].removeAttribute('aria-invalid');
      const texto = form.querySelector(`[data-erro="${campo}"]`);

      if (texto) {
        texto.textContent = '';
        texto.hidden = true;
      }
    });
  });

  return { carregar };
}
