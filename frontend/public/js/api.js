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
export function queryDaListagem({ busca = '', situacao = '', pagina = 1, porPagina } = {}) {
  const parametros = new URLSearchParams();

  if (String(busca).trim() !== '') {
    parametros.set('busca', String(busca).trim());
  }

  if (situacao !== '') {
    parametros.set('situacao', situacao);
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
 * Cria o cliente HTTP da API.
 *
 * `baseUrl` e `fetchImpl` entram por parâmetro para permitir testes
 * sem rede e sem depender de globais (inversão de dependência).
 */
export function criarFuncionariosApi({
  baseUrl = API_BASE_URL,
  fetchImpl = (entrada, opcoes) => globalThis.fetch(entrada, opcoes),
} = {}) {
  async function request(path, { method = 'GET', body } = {}) {
    const options = {
      method,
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
  }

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

/** Instância usada pela aplicação, com a configuração padrão. */
export const funcionariosApi = criarFuncionariosApi();
