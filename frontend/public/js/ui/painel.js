import { formatarData, formatarPeriodo } from '../formatos.js';
import { exibirMensagem } from './mensagens.js';

/**
 * Tela inicial (Painel): indicadores, ativos por departamento (só RH) e as
 * listas de ausentes hoje e próximas ausências. Os números vêm prontos de
 * GET /painel, já no recorte do perfil.
 */

const plural = (n, um, varios) => (n === 1 ? um : varios);

/**
 * Indicadores (cartões de número) conforme o escopo do resumo.
 * @returns {{rotulo: string, valor: string, detalhe: string, tom: string}[]}
 */
export function indicadoresDoPainel(resumo) {
  const c = resumo.contagens ?? {};

  if (resumo.escopo === 'pessoal') {
    const atual = resumo.ausentes_hoje?.[0];

    return [
      {
        rotulo: 'Hoje',
        valor: atual ? atual.tipo_rotulo : 'Em atividade',
        detalhe: atual ? `até ${formatarData(atual.data_fim)}` : 'nenhuma ausência hoje',
        tom: atual ? 'alerta' : 'positivo',
      },
      {
        rotulo: 'Agendadas',
        valor: String(c.ausencias_agendadas ?? 0),
        detalhe: plural(c.ausencias_agendadas ?? 0, 'férias ou afastamento à frente', 'férias e afastamentos à frente'),
        tom: 'neutro',
      },
    ];
  }

  const ativos = c.ativos ?? 0;
  const lista = [
    {
      rotulo: resumo.escopo === 'equipe' ? 'Na equipe' : 'Ativos',
      valor: String(ativos),
      detalhe: resumo.escopo === 'equipe'
        ? `${plural(ativos, 'ativo', 'ativos')} em ${resumo.departamento?.nome ?? 'seu departamento'}`
        : plural(ativos, 'funcionário trabalhando', 'funcionários trabalhando'),
      tom: 'positivo',
    },
    {
      rotulo: 'Afastados',
      valor: String(c.afastados ?? 0),
      detalhe: 'situação marcada no cadastro',
      tom: 'neutro',
    },
    {
      rotulo: 'Ausentes hoje',
      valor: String(c.ausentes_hoje ?? 0),
      detalhe: 'de férias ou afastados hoje',
      tom: (c.ausentes_hoje ?? 0) > 0 ? 'alerta' : 'neutro',
    },
    {
      rotulo: 'Agendadas',
      valor: String(c.ausencias_agendadas ?? 0),
      detalhe: 'férias e afastamentos à frente',
      tom: 'neutro',
    },
  ];

  if (c.desligados !== undefined) {
    lista.push({
      rotulo: 'Desligados',
      valor: String(c.desligados),
      detalhe: 'mantidos no histórico',
      tom: 'neutro',
    });
  }

  return lista;
}

/** Departamentos do maior para o menor, com a largura da barra em % do maior. */
export function barrasPorDepartamento(lista) {
  const maior = Math.max(0, ...lista.map((d) => d.ativos));

  return [...lista]
    .sort((a, b) => b.ativos - a.ativos || a.nome.localeCompare(b.nome, 'pt-BR'))
    .map((d) => ({ ...d, percentual: maior === 0 ? 0 : Math.round((d.ativos / maior) * 100) }));
}

/** Textos do vazio de cada lista, conforme o escopo. */
export function textosDosVazios(escopo) {
  if (escopo === 'pessoal') {
    return { ausentes: 'Você não está de férias nem afastado hoje.', proximas: 'Você não tem férias ou afastamentos agendados.' };
  }

  const quem = escopo === 'equipe' ? 'Ninguém da equipe' : 'Ninguém';

  return {
    ausentes: `${quem} está de férias ou afastado hoje.`,
    proximas: escopo === 'equipe' ? 'Nenhuma férias ou afastamento agendado para a equipe.' : 'Nenhuma férias ou afastamento agendado.',
  };
}

function elemento(seletor) {
  return document.querySelector(seletor);
}

function cartaoDeIndicador({ rotulo, valor, detalhe, tom }) {
  const cartao = document.createElement('div');
  cartao.className = `indicador indicador--${tom}`;
  const r = document.createElement('span');
  r.className = 'indicador-rotulo';
  r.textContent = rotulo;
  const v = document.createElement('span');
  v.className = 'indicador-valor';
  v.textContent = valor;
  const d = document.createElement('span');
  d.className = 'indicador-detalhe';
  d.textContent = detalhe;
  cartao.append(r, v, d);

  return cartao;
}

function itemDeBarra({ nome, ativos, percentual }) {
  const li = document.createElement('li');
  li.className = 'barra-item';
  li.title = `${nome}: ${ativos} ${plural(ativos, 'ativo', 'ativos')}`;
  const nomeEl = document.createElement('span');
  nomeEl.className = 'barra-nome';
  nomeEl.textContent = nome;
  const trilho = document.createElement('span');
  trilho.className = 'barra-trilho';
  const preenchimento = document.createElement('span');
  preenchimento.className = 'barra-preenchimento';
  preenchimento.style.width = `${percentual}%`;
  trilho.append(preenchimento);
  const valor = document.createElement('span');
  valor.className = 'barra-valor';
  valor.textContent = String(ativos);
  li.append(nomeEl, trilho, valor);

  return li;
}

function itemDeAusencia(ausencia, mostrarNome) {
  const li = document.createElement('li');
  li.className = 'ausencia-item';
  const marcador = document.createElement('span');
  marcador.className = `ausencia-marcador ausencia-marcador--${ausencia.tipo}`;
  marcador.setAttribute('aria-hidden', 'true');
  const textos = document.createElement('span');
  textos.className = 'ausencia-textos';
  const titulo = document.createElement('span');
  titulo.className = 'ausencia-titulo';
  titulo.textContent = mostrarNome ? ausencia.funcionario.nome : ausencia.tipo_rotulo;
  const detalhe = document.createElement('span');
  detalhe.className = 'ausencia-detalhe';
  detalhe.textContent = mostrarNome
    ? `${ausencia.tipo_rotulo} · ${formatarPeriodo(ausencia.data_inicio, ausencia.data_fim)}`
    : formatarPeriodo(ausencia.data_inicio, ausencia.data_fim);
  textos.append(titulo, detalhe);
  const dias = document.createElement('span');
  dias.className = 'ausencia-dias';
  dias.textContent = `${ausencia.dias} ${plural(ausencia.dias, 'dia', 'dias')}`;
  li.append(marcador, textos, dias);

  return li;
}

export function criarTelaDoPainel({ api, ApiError }) {
  let ultimo = 0;

  function preencherLista(seletorLista, seletorVazio, itens, textoVazio, mostrarNome) {
    elemento(seletorLista).replaceChildren(...itens.map((a) => itemDeAusencia(a, mostrarNome)));
    const vazio = elemento(seletorVazio);
    vazio.textContent = textoVazio;
    vazio.hidden = itens.length > 0;
  }

  async function carregar() {
    const numero = ++ultimo;
    elemento('#indicadores').setAttribute('aria-busy', 'true');

    try {
      const resumo = await api.resumo();

      if (numero !== ultimo) {
        return;
      }

      elemento('#indicadores').replaceChildren(...indicadoresDoPainel(resumo).map(cartaoDeIndicador));
      const barras = barrasPorDepartamento(resumo.por_departamento ?? []);
      elemento('#lista-por-departamento').replaceChildren(...barras.map(itemDeBarra));
      elemento('#vazio-por-departamento').hidden = barras.length > 0;

      const pessoal = resumo.escopo === 'pessoal';
      const vazios = textosDosVazios(resumo.escopo);
      elemento('#titulo-ausentes-hoje').textContent = pessoal ? 'Minha ausência hoje' : 'Ausentes hoje';
      elemento('#titulo-proximas').textContent = pessoal ? 'Minhas próximas férias e afastamentos' : 'Próximas férias e afastamentos';
      preencherLista('#lista-ausentes-hoje', '#vazio-ausentes-hoje', resumo.ausentes_hoje, vazios.ausentes, !pessoal);
      preencherLista('#lista-proximas', '#vazio-proximas', resumo.proximas_ausencias, vazios.proximas, !pessoal);
    } catch (erro) {
      if (numero === ultimo) {
        exibirMensagem(erro instanceof ApiError ? erro.message : 'Não foi possível carregar o painel.', 'erro', '#mensagem-painel');
      }
    } finally {
      elemento('#indicadores').removeAttribute('aria-busy');
    }
  }

  return { carregar };
}
