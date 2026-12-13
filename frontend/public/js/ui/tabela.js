import { formatarCpf } from '../cpf.js';
import {
  formatarData, formatarMoeda, formatarTelefone, rotuloSituacao, textoDaAusenciaAtual,
} from '../formatos.js';

/**
 * Tabela de funcionários: estado de carregamento, linhas e paginação.
 * Consulta o DOM sob demanda (sem efeito colateral no import).
 */

const TOTAL_COLUNAS = 8;
const ROTULOS_NO_CELULAR = ['', 'CPF', '', '', 'Admissão', 'Salário', '', ''];

function elemento(seletor) {
  return document.querySelector(seletor);
}

export function exibirCarregando() {
  const corpoTabela = elemento('#corpo-tabela');
  corpoTabela.replaceChildren();

  const linha = document.createElement('tr');
  const celula = document.createElement('td');
  celula.colSpan = TOTAL_COLUNAS;
  celula.className = 'tabela-carregando';
  celula.textContent = 'Carregando funcionários...';
  linha.append(celula);
  corpoTabela.append(linha);

  elemento('#estado-vazio').hidden = true;
  elemento('#contador').textContent = '';
}

/**
 * @param {object[]} funcionarios itens da página
 * @param {{total:number, pagina:number, total_paginas:number}} meta
 * @param {{filtrando:boolean}} contexto se há busca ou filtro ativo
 */
export function renderizarTabela(funcionarios, meta, acoes, { filtrando = false } = {}) {
  const corpoTabela = elemento('#corpo-tabela');
  corpoTabela.replaceChildren();

  funcionarios.forEach((funcionario) => {
    corpoTabela.append(criarLinha(funcionario, acoes));
  });

  const vazio = elemento('#estado-vazio');
  vazio.hidden = funcionarios.length > 0;
  vazio.textContent = textoDoEstadoVazio(filtrando);

  elemento('#contador').textContent = textoDoContador(meta.total);
  renderizarPaginacao(meta);
}

export function textoDoEstadoVazio(filtrando) {
  return filtrando
    ? 'Nenhum funcionário encontrado com esses filtros.'
    : 'Nenhum funcionário cadastrado ainda. Use o formulário acima para começar.';
}

/** Com a lista vazia o aviso de "nenhum funcionário" já fala por si. */
export function textoDoContador(total) {
  if (total === 0) {
    return '';
  }

  return total === 1 ? '1 funcionário encontrado.' : `${total} funcionários encontrados.`;
}

export function textoDaPagina({ pagina, total_paginas: totalPaginas }) {
  return `Página ${pagina} de ${totalPaginas}`;
}

function renderizarPaginacao(meta) {
  elemento('#pagina-atual').textContent = meta.total === 0 ? '' : textoDaPagina(meta);
  elemento('#pagina-anterior').disabled = meta.pagina <= 1;
  elemento('#pagina-proxima').disabled = meta.pagina >= meta.total_paginas;
}

export function aoMudarDePagina(handler) {
  elemento('#pagina-anterior').addEventListener('click', () => handler(-1));
  elemento('#pagina-proxima').addEventListener('click', () => handler(1));
}

/**
 * Desabilita os botões da linha enquanto uma ação (desligar, excluir) está
 * em curso: o segundo clique não dispara outra requisição.
 */
export function definirAcaoEmAndamento(id, emAndamento) {
  document.querySelectorAll(`[data-acao-id="${Number(id)}"]`).forEach((botao) => {
    botao.disabled = emAndamento;
    botao.setAttribute('aria-busy', String(emAndamento));
  });
}

function criarLinha(funcionario, acoes) {
  const linha = document.createElement('tr');

  if (funcionario.situacao === 'desligado') {
    linha.className = 'linha-desligada';
  }

  // A API manda menos campos conforme o perfil (visao "profissional" ou
  // "diretorio"): o que não veio aparece como "—", e as colunas que o
  // perfil nunca vê ficam escondidas pelo CSS (col-rh, col-equipe).
  linha.append(
    criarCelula(funcionario.nome),
    criarCelula(funcionario.cpf === undefined ? '—' : formatarCpf(funcionario.cpf), 'celula-numero col-rh'),
    criarCelulaContato(funcionario),
    criarCelulaVinculo(funcionario),
    criarCelula(textoOuTraco(funcionario.data_admissao, formatarData), 'celula-numero col-equipe'),
    criarCelula(textoOuTraco(funcionario.salario, formatarMoeda), 'celula-numero col-rh'),
    criarCelulaSituacao(funcionario),
    criarCelulaAcoes(funcionario, acoes),
  );

  // No celular a tabela vira cartões sem cabeçalho: os números ganham rótulo.
  ROTULOS_NO_CELULAR.forEach((rotulo, indice) => {
    if (rotulo !== '') {
      linha.cells[indice].dataset.rotulo = rotulo;
    }
  });

  return linha;
}

/** Valor formatado, ou "—" quando o perfil não recebe o campo. */
export function textoOuTraco(valor, formatar = String) {
  return valor === undefined || valor === null || valor === '' ? '—' : formatar(valor);
}

function criarCelula(texto, classe = '') {
  const celula = document.createElement('td');
  celula.textContent = texto;

  if (classe !== '') {
    celula.className = classe;
  }

  return celula;
}

function criarCelulaContato(funcionario) {
  const celula = document.createElement('td');
  const email = document.createElement('span');
  email.className = 'contato-email';
  email.textContent = funcionario.email;

  const telefone = document.createElement('span');
  telefone.className = 'contato-telefone';
  telefone.textContent = formatarTelefone(funcionario.telefone);

  celula.append(email, telefone);

  return celula;
}

function criarCelulaVinculo(funcionario) {
  const celula = document.createElement('td');
  const departamento = document.createElement('span');
  departamento.className = 'vinculo-departamento';
  departamento.textContent = funcionario.departamento?.nome ?? '';

  const cargo = document.createElement('span');
  cargo.className = 'vinculo-cargo';
  cargo.textContent = funcionario.cargo?.nome ?? '';

  celula.append(departamento, cargo);

  return celula;
}

function criarCelulaSituacao(funcionario) {
  const celula = document.createElement('td');
  celula.className = 'col-equipe';

  if (funcionario.situacao === undefined) {
    celula.textContent = '—';

    return celula;
  }

  const selo = document.createElement('span');
  selo.className = `selo selo--${funcionario.situacao}`;
  selo.textContent = rotuloSituacao(funcionario.situacao);
  celula.append(selo);

  if (funcionario.ausencia_atual) {
    const ausencia = document.createElement('span');
    ausencia.className = 'selo-ausencia';
    ausencia.textContent = textoDaAusenciaAtual(funcionario.ausencia_atual);
    celula.append(ausencia);
  }

  if (funcionario.data_desligamento) {
    const data = document.createElement('span');
    data.className = 'selo-data';
    data.textContent = `em ${formatarData(funcionario.data_desligamento)}`;
    celula.append(data);
  }

  return celula;
}

function botao(texto, rotulo, classe, id, aoClicar) {
  const elementoBotao = document.createElement('button');
  elementoBotao.type = 'button';
  elementoBotao.className = classe;
  elementoBotao.textContent = texto;
  elementoBotao.setAttribute('aria-label', rotulo);
  elementoBotao.dataset.acaoId = String(id);
  elementoBotao.addEventListener('click', aoClicar);

  return elementoBotao;
}

/** Desligado é histórico: sem editar, desligar nem excluir. */
function criarCelulaAcoes(funcionario, { aoEditar, aoDesligar, aoRemover }) {
  const celula = document.createElement('td');
  celula.className = 'col-rh';
  const grupo = document.createElement('div');
  grupo.className = 'grupo-acoes';

  if (funcionario.situacao === 'desligado') {
    const aviso = document.createElement('span');
    aviso.className = 'sem-acoes';
    aviso.textContent = 'Histórico';
    grupo.append(aviso);
  } else {
    grupo.append(
      botao('Editar', `Editar ${funcionario.nome}`, 'botao-acao', funcionario.id, () => aoEditar(funcionario.id)),
      botao('Desligar', `Desligar ${funcionario.nome}`, 'botao-acao botao-acao--alerta', funcionario.id, () => aoDesligar(funcionario)),
      botao('Excluir', `Excluir ${funcionario.nome}`, 'botao-acao botao-acao--perigo', funcionario.id, () => aoRemover(funcionario)),
    );
  }

  celula.append(grupo);

  return celula;
}
