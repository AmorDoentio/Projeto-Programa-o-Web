import { API_BASE_URL } from './config.js';

/**
 * Erro de API com status HTTP, código e erros por campo (quando houver).
 */
export class ApiError extends Error {
  constructor(message, status, fields = {}, code = '') {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.fields = fields;
    this.code = code;
  }
}

async function lerJson(response) {
  try {
    return await response.json();
  } catch {
    return null;
  }
}

/** Monta a query string só com os filtros preenchidos. */
export function queryDaListagem({
  busca = '', situacao = '', departamentoId = '', cargoId = '', pagina = 1, porPagina,
} = {}) {
  const parametros = new URLSearchParams();

  if (String(busca).trim() !== '') {
    parametros.set('busca', String(busca).trim());
  }

  if (situacao !== '') {
    parametros.set('situacao', situacao);
  }

  if (String(departamentoId) !== '') {
    parametros.set('departamento_id', String(departamentoId));
  }

  if (String(cargoId) !== '') {
    parametros.set('cargo_id', String(cargoId));
  }

  if (pagina > 1) {
    parametros.set('pagina', String(pagina));
  }

  if (porPagina !== undefined) {
    parametros.set('por_pagina', String(porPagina));
  }

  const texto = parametros.toString();

  return texto === '' ? '' : `?${texto}`;
}

/**
 * Quem a aplicação avisa quando a API responde 401 (sessão expirada ou
 * encerrada em outra aba): app.js mostra a tela de login. Fica fora de
 * criarRequisicao para valer para todos os clientes de uma vez.
 */
let aoPerderSessao = () => {};

export function quandoASessaoExpirar(handler) {
  aoPerderSessao = handler;
}

/** No login, 401 é "senha errada", não sessão perdida. */
const SEM_AVISO_DE_SESSAO = ['/auth/login'];

/**
 * Função de pedido à API: JSON de ida e volta, erros como ApiError.
 *
 * `baseUrl` e `fetchImpl` entram por parâmetro para permitir testes
 * sem rede e sem depender de globais (inversão de dependência).
 */
function criarRequisicao({
  baseUrl = API_BASE_URL,
  fetchImpl = (entrada, opcoes) => globalThis.fetch(entrada, opcoes),
  aoNaoAutenticado = () => aoPerderSessao(),
} = {}) {
  return async function request(path, { method = 'GET', body } = {}) {
    // same-origin: o cookie de sessão (HttpOnly) vai junto; o JavaScript
    // nunca vê o token.
    const options = {
      method,
      credentials: 'same-origin',
      headers: { Accept: 'application/json' },
    };

    if (body !== undefined) {
      options.headers['Content-Type'] = 'application/json';
      options.body = JSON.stringify(body);
    }

    let response;

    try {
      response = await fetchImpl(`${baseUrl}${path}`, options);
    } catch {
      throw new ApiError(
        'Não foi possível conectar ao servidor. Verifique se o backend está em execução.',
        0,
      );
    }

    if (response.status === 204) {
      return null;
    }

    const payload = await lerJson(response);

    if (!response.ok) {
      const erro = payload?.error;

      if (response.status === 401 && !SEM_AVISO_DE_SESSAO.includes(path)) {
        aoNaoAutenticado();
      }

      throw new ApiError(
        erro?.message ?? `Erro inesperado (HTTP ${response.status}).`,
        response.status,
        erro?.fields ?? {},
        erro?.code ?? '',
      );
    }

    // 2xx sem JSON: um proxy devolvendo HTML, um redirecionamento para a página
    // de login etc. Sem esta checagem, o chamador receberia null e quebraria
    // em "Cannot read properties of null (reading 'data')".
    if (payload === null) {
      throw new ApiError(
        `Resposta inesperada do servidor (HTTP ${response.status}): o corpo não é JSON.`,
        response.status,
      );
    }

    return payload;
  };
}

/** Cliente de /funcionarios. */
export function criarFuncionariosApi(opcoes = {}) {
  const request = criarRequisicao(opcoes);

  return {
    /** Devolve { itens, meta } com meta = { total, pagina, por_pagina, total_paginas }. */
    listar: async (filtros = {}) => {
      const resposta = await request(`/funcionarios${queryDaListagem(filtros)}`);

      return { itens: resposta.data, meta: resposta.meta };
    },

    buscar: async (id) => (await request(`/funcionarios/${id}`)).data,

    criar: async (dados) => (await request('/funcionarios', { method: 'POST', body: dados })).data,

    atualizar: async (id, dados) => (await request(`/funcionarios/${id}`, { method: 'PUT', body: dados })).data,

    desligar: async (id, dataDesligamento) => (await request(`/funcionarios/${id}/desligamento`, {
      method: 'POST',
      body: { data_desligamento: dataDesligamento },
    })).data,

    remover: async (id) => request(`/funcionarios/${id}`, { method: 'DELETE' }),
  };
}

/**
 * Cliente de um cadastro de apoio: /departamentos ou /cargos. Os dois têm o
 * mesmo contrato (lista sem paginação, CRUD, 409 ao excluir com vínculo).
 */
export function criarCadastroApi(recurso, opcoes = {}) {
  const request = criarRequisicao(opcoes);
  const base = `/${recurso}`;

  return {
    listar: async () => (await request(base)).data,
    buscar: async (id) => (await request(`${base}/${id}`)).data,
    criar: async (dados) => (await request(base, { method: 'POST', body: dados })).data,
    atualizar: async (id, dados) => (await request(`${base}/${id}`, { method: 'PUT', body: dados })).data,
    remover: async (id) => request(`${base}/${id}`, { method: 'DELETE' }),
  };
}

/** Query da listagem de ausências, só com os filtros preenchidos. */
export function queryDasAusencias({
  funcionarioId = '', tipo = '', situacao = '', pagina = 1, porPagina,
} = {}) {
  const parametros = new URLSearchParams();
  const definir = (nome, valor) => {
    if (String(valor) !== '') {
      parametros.set(nome, String(valor));
    }
  };

  definir('funcionario_id', funcionarioId);
  definir('tipo', tipo);
  definir('situacao', situacao);

  if (pagina > 1) {
    parametros.set('pagina', String(pagina));
  }

  if (porPagina !== undefined) {
    parametros.set('por_pagina', String(porPagina));
  }

  const texto = parametros.toString();

  return texto === '' ? '' : `?${texto}`;
}

/** Cliente de férias e afastamentos. Criar é pelo funcionário; o resto, pelo id da ausência. */
export function criarAusenciasApi(opcoes = {}) {
  const request = criarRequisicao(opcoes);

  return {
    /** Devolve { itens, meta }, como a listagem de funcionários. */
    listar: async (filtros = {}) => {
      const resposta = await request(`/ausencias${queryDasAusencias(filtros)}`);

      return { itens: resposta.data, meta: resposta.meta };
    },
    criar: async (funcionarioId, dados) => (await request(`/funcionarios/${funcionarioId}/ausencias`, {
      method: 'POST',
      body: dados,
    })).data,
    atualizar: async (id, dados) => (await request(`/ausencias/${id}`, { method: 'PUT', body: dados })).data,
    remover: async (id) => request(`/ausencias/${id}`, { method: 'DELETE' }),
  };
}

/**
 * Todos os funcionários, página por página (100 por vez), para os selects
 * da tela de ausências.
 */
export async function listarTodosOsFuncionarios(api) {
  const todos = [];
  let pagina = 1;
  let totalPaginas = 1;

  do {
    // eslint-disable-next-line no-await-in-loop
    const { itens, meta } = await api.listar({ pagina, porPagina: 100 });
    todos.push(...itens);
    totalPaginas = meta.total_paginas;
    pagina += 1;
  } while (pagina <= totalPaginas);

  return todos;
}

/** Login, sessão e troca da própria senha. */
export function criarAuthApi(opcoes = {}) {
  const request = criarRequisicao(opcoes);

  return {
    entrar: async (email, senha) => (await request('/auth/login', { method: 'POST', body: { email, senha } })).data,
    sair: async () => request('/auth/logout', { method: 'POST' }),
    /** Usuário da sessão atual; ApiError 401 se não houver sessão. */
    eu: async () => (await request('/auth/me')).data,
    trocarSenha: async (senhaAtual, novaSenha) => request('/auth/senha', {
      method: 'PUT',
      body: { senha_atual: senhaAtual, nova_senha: novaSenha },
    }),
  };
}

/** Resumo da tela inicial (GET /painel), já no recorte do perfil. */
export function criarPainelApi(opcoes = {}) {
  const request = criarRequisicao(opcoes);

  return { resumo: async () => (await request('/painel')).data };
}

/** Instâncias usadas pela aplicação, com a configuração padrão. */
export const funcionariosApi = criarFuncionariosApi();
export const departamentosApi = criarCadastroApi('departamentos');
export const cargosApi = criarCadastroApi('cargos');
export const ausenciasApi = criarAusenciasApi();
export const usuariosApi = criarCadastroApi('usuarios');
export const authApi = criarAuthApi();
export const painelApi = criarPainelApi();
