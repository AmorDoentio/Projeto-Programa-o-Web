import {
  TIPOS_AUSENCIA, formatarPeriodo, rotuloSituacaoAusencia, rotuloTipoAusencia,
} from '../formatos.js';
import { diasEntre } from '../validador.js';
import { exibirMensagem } from './mensagens.js';

/**
 * Tela de férias e afastamentos: formulário (criar e editar), filtros,
 * tabela e paginação. Consulta o DOM sob demanda.
 */

const MENSAGEM = '#mensagem-ausencias';

/** Texto do estado vazio conforme os filtros. */
export function textoDoVazioDeAusencias({ funcionarioId = '', tipo = '', situacao = '' } = {}) {
  if (funcionarioId === '' && tipo === '') {
    if (situacao === 'atuais') {
      return 'Nenhuma férias ou afastamento em andamento ou agendado.';
    }

    if (situacao === '') {
      return 'Nenhuma férias ou afastamento registrado ainda.';
    }
  }

  return 'Nenhuma ausência encontrada com esses filtros.';
}

/** "1 dia", "10 dias"; vazio para período inválido. */
export function textoDosDias(inicio, fim) {
  const dias = diasEntre(inicio, fim);

  if (dias < 1) {
    return '';
  }

  return dias === 1 ? '1 dia' : `${dias} dias`;
}

/** Opções do select de funcionário: desligados só aparecem no filtro, marcados. */
export function opcoesDeFuncionario(funcionarios, { incluirDesligados }) {
  return funcionarios
    .filter((f) => incluirDesligados || f.situacao !== 'desligado')
    .map((f) => ({
      valor: String(f.id),
      texto: f.situacao === 'desligado' ? `${f.nome} (desligado)` : f.nome,
    }));
}

function elemento(seletor) {
  return document.querySelector(seletor);
}

function preencher(select, opcoes, primeira) {
  const escolhido = select.value;
  select.replaceChildren(
    new Option(primeira, ''),
    ...opcoes.map(({ valor, texto }) => new Option(texto, valor)),
  );
  select.value = opcoes.some(({ valor }) => valor === escolhido) ? escolhido : '';
}

/**
 * @param {object} dependencias api (listar/criar/atualizar/remover),
 *   listarFuncionarios (todos, para os selects), validar
 *   (dados, dataAdmissao → erros), ApiError e aoMudar (depois de salvar ou
 *   excluir, para a lista de funcionários mostrar quem está de férias);
 *   podeGerenciar (ausência → mostra Editar/Excluir), doFormulario e
 *   doFiltro (quem entra em cada select), que mudam conforme o perfil
 */
export function criarTelaDeAusencias({
  api, listarFuncionarios, validar, ApiError, aoMudar = () => {},
  podeGerenciar = () => true,
  doFormulario = (lista) => lista,
  doFiltro = (lista) => lista,
}) {
  const form = elemento('#form-ausencia');
  const filtros = elemento('#filtros-ausencias');
  const corpo = elemento('#corpo-ausencias');
  const botaoSalvar = form.querySelector('[data-botao="salvar"]');
  const botaoCancelar = form.querySelector('[data-botao="cancelar"]');
  const campos = ['funcionario_id', 'tipo', 'data_inicio', 'data_fim', 'observacao'];
  const emAndamento = new Set();
  let funcionarios = [];
  let pagina = 1;
  let totalPaginas = 1;
  let ultimoCarregamento = 0;
  let enviando = false;

  const avisar = (texto, tipo) => exibirMensagem(texto, tipo, MENSAGEM);

  const tipos = TIPOS_AUSENCIA.map((tipo) => ({ valor: tipo, texto: rotuloTipoAusencia(tipo) }));
  preencher(form.elements.tipo, tipos, 'Selecione...');
  preencher(filtros.elements.tipo, tipos, 'Todos');

  function obterFiltros() {
    return {
      funcionarioId: filtros.elements.funcionario_id.value,
      tipo: filtros.elements.tipo.value,
      situacao: filtros.elements.situacao.value,
    };
  }

  function idEmEdicao() {
    return form.elements.id.value === '' ? null : Number(form.elements.id.value);
  }

  function limparErros() {
    campos.forEach((campo) => {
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

  function atualizarDicaDeDias() {
    const dica = elemento('#dica-ausencia-dias');
    const texto = textoDosDias(form.elements.data_inicio.value, form.elements.data_fim.value);
    dica.textContent = texto === '' ? '' : `Período de ${texto}.`;
    dica.hidden = texto === '';
    form.elements.data_fim.min = form.elements.data_inicio.value || '1900-01-01';
  }

  function limparFormulario() {
    form.reset();
    form.elements.id.value = '';
    form.elements.funcionario_id.disabled = false;
    limparErros();
    atualizarDicaDeDias();
    elemento('#titulo-form-ausencia').textContent = 'Nova ausência';
    botaoSalvar.textContent = 'Cadastrar';
    botaoCancelar.hidden = true;
  }

  function iniciarEdicao(ausencia) {
    limparErros();
    form.elements.id.value = String(ausencia.id);
    form.elements.funcionario_id.value = String(ausencia.funcionario.id);
    // O período muda de dono só excluindo e cadastrando de novo.
    form.elements.funcionario_id.disabled = true;
    form.elements.tipo.value = ausencia.tipo;
    form.elements.data_inicio.value = ausencia.data_inicio;
    form.elements.data_fim.value = ausencia.data_fim;
    form.elements.observacao.value = ausencia.observacao;
    atualizarDicaDeDias();
    elemento('#titulo-form-ausencia').textContent = `Editar ausência de ${ausencia.funcionario.nome}`;
    botaoSalvar.textContent = 'Salvar alterações';
    botaoCancelar.hidden = false;
    form.scrollIntoView({ behavior: 'smooth', block: 'start' });
    form.elements.tipo.focus({ preventScroll: true });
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

  function celula(texto, classe = '') {
    const td = document.createElement('td');
    td.textContent = texto;

    if (classe !== '') {
      td.className = classe;
    }

    return td;
  }

  function botao(texto, rotulo, classe, ausencia, aoClicar) {
    const b = document.createElement('button');
    b.type = 'button';
    b.className = classe;
    b.textContent = texto;
    b.setAttribute('aria-label', rotulo);
    b.dataset.acaoId = String(ausencia.id);
    b.addEventListener('click', aoClicar);

    return b;
  }

  function linha(ausencia) {
    const tr = document.createElement('tr');
    const situacao = document.createElement('td');
    const selo = document.createElement('span');
    selo.className = `selo selo--${ausencia.situacao}`;
    selo.textContent = rotuloSituacaoAusencia(ausencia.situacao);
    situacao.append(selo);

    const acoes = document.createElement('td');
    acoes.className = 'col-gestao';
    const grupo = document.createElement('div');
    grupo.className = 'grupo-acoes';
    const descricao = `${rotuloTipoAusencia(ausencia.tipo)} de ${ausencia.funcionario.nome}`;

    if (ausencia.funcionario.desligado) {
      const aviso = document.createElement('span');
      aviso.className = 'sem-acoes';
      aviso.textContent = 'Histórico';
      grupo.append(aviso);
    } else if (!podeGerenciar(ausencia)) {
      const aviso = document.createElement('span');
      aviso.className = 'sem-acoes';
      aviso.textContent = 'Só consulta';
      grupo.append(aviso);
    } else {
      grupo.append(
        botao('Editar', `Editar ${descricao}`, 'botao-acao', ausencia, () => iniciarEdicao(ausencia)),
        botao('Excluir', `Excluir ${descricao}`, 'botao-acao botao-acao--perigo', ausencia, () => excluir(ausencia)),
      );
    }

    acoes.append(grupo);
    tr.append(
      celula(ausencia.funcionario.nome),
      celula(ausencia.tipo_rotulo),
      celula(formatarPeriodo(ausencia.data_inicio, ausencia.data_fim), 'celula-numero'),
      celula(String(ausencia.dias), 'celula-numero'),
      situacao,
      acoes,
    );

    if (ausencia.observacao !== '') {
      tr.title = ausencia.observacao;
    }

    return tr;
  }

  async function carregarLista() {
    const numero = ++ultimoCarregamento;
    const filtrosAtuais = obterFiltros();

    try {
      let { itens, meta } = await api.listar({ ...filtrosAtuais, pagina });

      if (itens.length === 0 && meta.total > 0 && pagina > meta.total_paginas) {
        pagina = meta.total_paginas;
        ({ itens, meta } = await api.listar({ ...filtrosAtuais, pagina }));
      }

      if (numero !== ultimoCarregamento) {
        return;
      }

      totalPaginas = meta.total_paginas;
      corpo.replaceChildren(...itens.map(linha));
      const vazio = elemento('#vazio-ausencias');
      vazio.hidden = itens.length > 0;
      vazio.textContent = textoDoVazioDeAusencias(filtrosAtuais);
      elemento('#contador-ausencias').textContent = meta.total === 0
        ? ''
        : `${meta.total} ${meta.total === 1 ? 'registro' : 'registros'}.`;
      elemento('#ausencias-pagina').textContent = meta.total === 0 ? '' : `Página ${meta.pagina} de ${meta.total_paginas}`;
      elemento('#ausencias-anterior').disabled = meta.pagina <= 1;
      elemento('#ausencias-proxima').disabled = meta.pagina >= meta.total_paginas;
    } catch (erro) {
      if (numero === ultimoCarregamento) {
        corpo.replaceChildren();
        tratarErro(erro, 'Não foi possível carregar as férias e afastamentos.');
      }
    }
  }

  async function carregarFuncionarios() {
    try {
      funcionarios = await listarFuncionarios();
      const ativos = opcoesDeFuncionario(doFormulario(funcionarios), { incluirDesligados: false });
      preencher(
        form.elements.funcionario_id,
        ativos,
        ativos.length === 0 ? 'Cadastre um funcionário primeiro' : 'Selecione...',
      );
      preencher(
        filtros.elements.funcionario_id,
        opcoesDeFuncionario(doFiltro(funcionarios), { incluirDesligados: true }),
        'Todos',
      );
    } catch (erro) {
      tratarErro(erro, 'Não foi possível carregar os funcionários.');
    }
  }

  async function carregar() {
    await carregarFuncionarios();
    await carregarLista();
  }

  async function salvar(evento) {
    evento.preventDefault();

    if (enviando) {
      return;
    }

    const funcionarioId = form.elements.funcionario_id.value;
    const funcionario = funcionarios.find((f) => String(f.id) === funcionarioId);
    const dados = {
      tipo: form.elements.tipo.value,
      data_inicio: form.elements.data_inicio.value,
      data_fim: form.elements.data_fim.value,
      observacao: form.elements.observacao.value.normalize('NFC'),
    };
    const erros = {
      ...(funcionarioId === '' ? { funcionario_id: 'Selecione o funcionário.' } : {}),
      ...validar(dados, funcionario?.data_admissao ?? ''),
    };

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
        const criada = await api.criar(funcionarioId, dados);
        const dias = criada.dias === 1 ? '1 dia' : `${criada.dias} dias`;
        avisar(`Ausência registrada: ${criada.tipo_rotulo} de ${criada.funcionario.nome}, ${dias}.`, 'sucesso');
      } else {
        await api.atualizar(id, dados);
        avisar('Ausência atualizada com sucesso.', 'sucesso');
      }

      limparFormulario();
      await carregarLista();
      await aoMudar();
    } catch (erro) {
      if (id !== null && erro instanceof ApiError && (erro.status === 404 || erro.code === 'funcionario_desligado')) {
        limparFormulario();
        await carregarLista();
        avisar(erro.status === 404 ? 'Esta ausência foi excluída e não pode mais ser editada.' : erro.message, 'erro');
        return;
      }

      tratarErro(erro, 'Não foi possível salvar a ausência.', { destacarCampos: true });
    } finally {
      enviando = false;
      botaoSalvar.disabled = false;
      botaoSalvar.setAttribute('aria-busy', 'false');
    }
  }

  async function excluir(ausencia) {
    if (emAndamento.has(ausencia.id)) {
      return;
    }

    const periodo = formatarPeriodo(ausencia.data_inicio, ausencia.data_fim);

    if (!window.confirm(`Excluir ${ausencia.tipo_rotulo.toLowerCase()} de ${ausencia.funcionario.nome} (${periodo})?`)) {
      return;
    }

    emAndamento.add(ausencia.id);
    corpo.querySelectorAll(`[data-acao-id="${ausencia.id}"]`).forEach((b) => { b.disabled = true; });

    try {
      await api.remover(ausencia.id);

      if (idEmEdicao() === ausencia.id) {
        limparFormulario();
      }

      avisar('Ausência excluída com sucesso.', 'sucesso');
      await carregarLista();
      await aoMudar();
    } catch (erro) {
      tratarErro(erro, 'Não foi possível excluir a ausência.');
      corpo.querySelectorAll(`[data-acao-id="${ausencia.id}"]`).forEach((b) => { b.disabled = false; });
    } finally {
      emAndamento.delete(ausencia.id);
    }
  }

  form.addEventListener('submit', salvar);
  botaoCancelar.addEventListener('click', () => {
    limparFormulario();
    avisar('Edição cancelada.', 'info');
  });
  ['data_inicio', 'data_fim'].forEach((campo) => form.elements[campo].addEventListener('input', atualizarDicaDeDias));
  campos.forEach((campo) => {
    const limpar = () => {
      form.elements[campo].classList.remove('campo-invalido');
      form.elements[campo].removeAttribute('aria-invalid');
      const texto = form.querySelector(`[data-erro="${campo}"]`);

      if (texto) {
        texto.textContent = '';
        texto.hidden = true;
      }
    };
    form.elements[campo].addEventListener('input', limpar);
    form.elements[campo].addEventListener('change', limpar);
  });
  filtros.addEventListener('change', () => {
    pagina = 1;
    carregarLista();
  });
  filtros.addEventListener('submit', (evento) => evento.preventDefault());
  elemento('#ausencias-anterior').addEventListener('click', () => {
    if (pagina > 1) {
      pagina -= 1;
      carregarLista();
    }
  });
  elemento('#ausencias-proxima').addEventListener('click', () => {
    if (pagina < totalPaginas) {
      pagina += 1;
      carregarLista();
    }
  });

  return { carregar };
}
