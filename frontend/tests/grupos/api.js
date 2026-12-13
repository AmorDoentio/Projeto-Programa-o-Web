import { ApiError, criarFuncionariosApi, queryDaListagem } from '../../public/js/api.js';
import { afirmar, afirmarContem, afirmarIgual, capturar } from '../assertivas.js';

const BASE = 'http://api.teste';

/** Resposta mínima no formato do fetch; `json` ausente simula corpo não-JSON. */
function resposta(payload, status = 200) {
  return {
    ok: status >= 200 && status < 300,
    status,
    json: async () => {
      if (payload === undefined) {
        throw new SyntaxError('Unexpected token < in JSON at position 0');
      }

      return payload;
    },
  };
}

function apiCom(fetchImpl) {
  return criarFuncionariosApi({ baseUrl: BASE, fetchImpl });
}

/**
 * O cliente HTTP: contrato de sucesso, de erro da API e de resposta quebrada.
 * fetch entra por parâmetro, então nada aqui abre socket.
 */
export async function testeApi() {
  let casos = 0;

  const meta = { total: 1, pagina: 1, por_pagina: 10, total_paginas: 1 };
  let urlDaLista;
  const lista = apiCom(async (url) => {
    urlDaLista = url;

    return resposta({ data: [{ id: 1, nome: 'Maria' }], meta });
  });
  afirmarIgual(
    { itens: [{ id: 1, nome: 'Maria' }], meta },
    await lista.listar(),
    'listar devolve os itens e a paginação',
  );
  casos += 1;
  afirmarIgual(`${BASE}/funcionarios`, urlDaLista, 'sem filtros, chama GET /funcionarios sem query');
  casos += 1;

  await lista.listar({ busca: ' José ', situacao: 'afastado', pagina: 2 });
  afirmarIgual(
    `${BASE}/funcionarios?busca=Jos%C3%A9&situacao=afastado&pagina=2`,
    urlDaLista,
    'com filtros, monta a query string codificada',
  );
  casos += 1;
  afirmarIgual('', queryDaListagem({ busca: '   ', situacao: '', pagina: 1 }), 'filtros vazios não geram query');
  casos += 1;

  const detalhe = apiCom(async () => resposta({ data: { id: 7, nome: 'Ana' } }));
  afirmarIgual({ id: 7, nome: 'Ana' }, await detalhe.buscar(7), 'buscar devolve o objeto de data');
  casos += 1;

  let pedido;

  const criacao = apiCom(async (url, opcoes) => {
    pedido = { url, opcoes };

    return resposta({ data: { id: 7 } }, 201);
  });

  afirmarIgual({ id: 7 }, await criacao.criar({ nome: 'Maria' }), 'criar devolve o funcionário gravado');
  casos += 1;
  afirmarIgual(`${BASE}/funcionarios`, pedido.url, 'criar chama POST /funcionarios');
  casos += 1;
  afirmarIgual('POST', pedido.opcoes.method, 'com o verbo POST');
  casos += 1;
  afirmarIgual('application/json', pedido.opcoes.headers['Content-Type'], 'e Content-Type JSON');
  casos += 1;
  afirmarIgual({ nome: 'Maria' }, JSON.parse(pedido.opcoes.body), 'enviando os dados serializados');
  casos += 1;

  await criacao.desligar(7, '2025-06-30');
  afirmarIgual(
    [`${BASE}/funcionarios/7/desligamento`, 'POST', { data_desligamento: '2025-06-30' }],
    [pedido.url, pedido.opcoes.method, JSON.parse(pedido.opcoes.body)],
    'desligar chama POST /funcionarios/{id}/desligamento com a data',
  );
  casos += 1;

  const remocao = apiCom(async () => resposta(undefined, 204));
  afirmarIgual(null, await remocao.remover(7), '204 devolve null em vez de tentar ler JSON');
  casos += 1;

  const validacao = apiCom(async () => resposta({
    error: {
      code: 'validation_error',
      message: 'Existem campos inválidos na requisição.',
      fields: { cpf: 'Já existe um funcionário cadastrado com este CPF.' },
    },
  }, 422));

  const invalido = await capturar(() => validacao.criar({}));

  afirmar('erro da API vira ApiError', invalido instanceof ApiError, `recebi ${invalido?.constructor?.name}`);
  casos += 1;
  afirmarIgual(422, invalido.status, 'com o status HTTP');
  casos += 1;
  afirmarIgual(
    { cpf: 'Já existe um funcionário cadastrado com este CPF.' },
    invalido.fields,
    'e os erros por campo, prontos para o formulário',
  );
  casos += 1;

  const conflito = apiCom(async () => resposta({
    error: { code: 'funcionario_desligado', message: 'Este funcionário já foi desligado.' },
  }, 409));
  const recusa = await capturar(() => conflito.desligar(7, '2025-01-01'));
  afirmarIgual(
    [409, 'funcionario_desligado', 'Este funcionário já foi desligado.'],
    [recusa.status, recusa.code, recusa.message],
    'o ApiError traz também o code da API',
  );
  casos += 1;

  const html = apiCom(async () => resposta(undefined, 200));
  const quebrada = await capturar(() => html.listar());

  afirmar('2xx sem JSON vira ApiError', quebrada instanceof ApiError, `recebi ${quebrada?.constructor?.name}`);
  casos += 1;
  afirmarIgual(200, quebrada.status, 'com o status recebido');
  casos += 1;
  afirmarContem('não é JSON', quebrada.message, 'e uma mensagem que explica o problema');
  casos += 1;

  const semCorpo = apiCom(async () => resposta(undefined, 500));
  const generico = await capturar(() => semCorpo.listar());

  afirmarIgual(500, generico.status, 'erro sem corpo JSON preserva o status');
  casos += 1;
  afirmarIgual('Erro inesperado (HTTP 500).', generico.message, 'e usa a mensagem genérica');
  casos += 1;

  const semRede = apiCom(async () => {
    throw new TypeError('fetch failed');
  });
  const offline = await capturar(() => semRede.listar());

  afirmarIgual(0, offline.status, 'falha de rede vira ApiError com status 0');
  casos += 1;
  afirmarContem('Não foi possível conectar', offline.message, 'com uma mensagem acionável');
  casos += 1;

  return casos;
}
