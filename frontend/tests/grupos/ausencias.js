import { criarAusenciasApi, listarTodosOsFuncionarios, queryDasAusencias } from '../../public/js/api.js';
import {
  formatarPeriodo, rotuloSituacaoAusencia, rotuloTipoAusencia, textoDaAusenciaAtual,
} from '../../public/js/formatos.js';
import { diasEntre, umAnoDepois, validarAusencia } from '../../public/js/validador.js';
import { opcoesDeFuncionario, textoDoVazioDeAusencias, textoDosDias } from '../../public/js/ui/ausencias.js';
import { telaDoHash } from '../../public/js/ui/navegacao.js';
import { afirmarIgual } from '../assertivas.js';

/** O mesmo "hoje" de backend/tests/grupos/ausencias.php. */
const HOJE = '2025-06-15';

function ferias(inicio, fim, troca = {}) {
  return {
    tipo: 'ferias', data_inicio: inicio, data_fim: fim, observacao: '', ...troca,
  };
}

/**
 * Férias e afastamentos no navegador: as mesmas mensagens de
 * AusenciaValidator.php, contagem de dias, textos e cliente da API.
 */
export async function testeAusencias() {
  let casos = 0;
  const caso = (esperado, recebido, descricao) => {
    afirmarIgual(esperado, recebido, descricao);
    casos += 1;
  };
  const validar = (dados, admissao = '') => validarAusencia(dados, HOJE, admissao);

  caso(
    {
      tipo: 'Selecione o tipo de ausência.',
      data_inicio: 'A data de início é obrigatória.',
      data_fim: 'A data de fim é obrigatória.',
    },
    validar({}),
    'ausência vazia aponta tipo e as duas datas, na ordem do backend',
  );
  caso(
    { tipo: 'O tipo deve ser "ferias", "licenca_medica", "licenca_maternidade", "licenca_paternidade", "outro".' },
    validar(ferias('2025-07-01', '2025-07-10', { tipo: 'folga' })),
    'tipo desconhecido',
  );
  caso(
    { data_inicio: 'A data de início é inválida. Use o formato AAAA-MM-DD.' },
    validar(ferias('2025-02-29', '2025-03-10')),
    'data inexistente',
  );
  caso(
    { data_fim: 'A data de fim não pode ser anterior à data de início.' },
    validar(ferias('2025-07-10', '2025-07-09')),
    'fim antes do início',
  );
  caso({}, validar(ferias('2025-07-01', '2025-07-30')), 'férias de 30 dias são aceitas');
  caso(
    { data_fim: 'As férias podem ter no máximo 30 dias por período (este tem 31).' },
    validar(ferias('2025-07-01', '2025-07-31')),
    'férias de 31 dias são recusadas',
  );
  caso({}, validar(ferias('2025-07-01', '2025-12-27', { tipo: 'licenca_maternidade' })), 'licença de 180 dias');
  caso(
    { data_fim: 'Um afastamento pode ter no máximo 365 dias por registro (este tem 366).' },
    validar(ferias('2025-01-01', '2026-01-01', { tipo: 'outro' })),
    'afastamento acima de um ano',
  );
  caso(
    { data_inicio: 'A data de início pode ser de no máximo um ano a partir de hoje.' },
    validar(ferias('2026-06-16', '2026-06-20')),
    'início a mais de um ano de hoje',
  );
  caso({}, validar(ferias('2026-06-15', '2026-06-20')), 'exatamente um ano à frente ainda vale');
  caso(
    { observacao: 'A observação deve ter no máximo 255 caracteres.' },
    validar(ferias('2025-07-01', '2025-07-02', { observacao: 'x'.repeat(256) })),
    'observação longa',
  );
  caso(
    { data_inicio: 'A ausência não pode começar antes da admissão (15/01/2020).' },
    validar(ferias('2020-01-10', '2020-01-20'), '2020-01-15'),
    'não começa antes da admissão, com a mesma frase do serviço',
  );

  caso([11, 1, 0, 366], [diasEntre('2025-06-10', '2025-06-20'), diasEntre('2025-06-10', '2025-06-10'), diasEntre('x', '2025-01-01'), diasEntre('2024-01-01', '2024-12-31')], 'dias com as pontas incluídas (e ano bissexto)');
  caso(['2026-06-15', '2025-03-01'], [umAnoDepois('2025-06-15'), umAnoDepois('2024-02-29')], 'um ano depois, como o PHP');
  caso(['1 dia', '10 dias', ''], [textoDosDias('2025-07-01', '2025-07-01'), textoDosDias('2025-07-01', '2025-07-10'), textoDosDias('2025-07-10', '2025-07-01')], 'texto dos dias no formulário');

  caso(['Férias', 'Licença médica', 'Em andamento', 'Concluída'], [rotuloTipoAusencia('ferias'), rotuloTipoAusencia('licenca_medica'), rotuloSituacaoAusencia('em_andamento'), rotuloSituacaoAusencia('concluida')], 'rótulos');
  caso('01/07/2025 a 10/07/2025', formatarPeriodo('2025-07-01', '2025-07-10'), 'período formatado');
  caso(
    ['De férias até 10/07/2025', 'Licença médica até 10/07/2025'],
    [textoDaAusenciaAtual({ tipo: 'ferias', data_fim: '2025-07-10' }), textoDaAusenciaAtual({ tipo: 'licenca_medica', data_fim: '2025-07-10' })],
    'aviso na linha do funcionário',
  );
  caso(
    [
      'Nenhuma férias ou afastamento em andamento ou agendado.',
      'Nenhuma férias ou afastamento registrado ainda.',
      'Nenhuma ausência encontrada com esses filtros.',
    ],
    [textoDoVazioDeAusencias({ situacao: 'atuais' }), textoDoVazioDeAusencias({ situacao: '' }), textoDoVazioDeAusencias({ situacao: 'atuais', tipo: 'ferias' })],
    'estado vazio conforme os filtros',
  );

  const pessoas = [
    { id: 1, nome: 'Ana', situacao: 'ativo' },
    { id: 2, nome: 'Bia', situacao: 'desligado' },
  ];
  caso([{ valor: '1', texto: 'Ana' }], opcoesDeFuncionario(pessoas, { incluirDesligados: false }), 'o formulário não oferece desligados');
  caso(
    [{ valor: '1', texto: 'Ana' }, { valor: '2', texto: 'Bia (desligado)' }],
    opcoesDeFuncionario(pessoas, { incluirDesligados: true }),
    'o filtro mostra todos, com desligados marcados',
  );
  caso('ausencias', telaDoHash('#ausencias'), 'aba de férias e afastamentos');
  caso('?funcionario_id=3&tipo=ferias&situacao=atuais&pagina=2', queryDasAusencias({
    funcionarioId: '3', tipo: 'ferias', situacao: 'atuais', pagina: 2,
  }), 'query da listagem de ausências');

  const pedidos = [];
  const api = criarAusenciasApi({
    baseUrl: 'http://api.teste',
    fetchImpl: async (url, opcoes) => {
      pedidos.push([opcoes.method, url]);

      if (opcoes.method === 'DELETE') {
        return { ok: true, status: 204, json: async () => null };
      }

      return { ok: true, status: 200, json: async () => ({ data: opcoes.method === 'GET' ? [] : { id: 9 }, meta: { total: 0 } }) };
    },
  });
  caso({ itens: [], meta: { total: 0 } }, await api.listar({ situacao: 'atuais' }), 'listar devolve itens e meta');
  await api.criar(3, ferias('2025-07-01', '2025-07-02'));
  await api.atualizar(9, ferias('2025-07-01', '2025-07-03'));
  await api.remover(9);
  caso(
    [
      ['GET', 'http://api.teste/ausencias?situacao=atuais'],
      ['POST', 'http://api.teste/funcionarios/3/ausencias'],
      ['PUT', 'http://api.teste/ausencias/9'],
      ['DELETE', 'http://api.teste/ausencias/9'],
    ],
    pedidos,
    'criar pelo funcionário; alterar e excluir pelo id da ausência',
  );

  const paginas = [];
  const todos = await listarTodosOsFuncionarios({
    listar: async ({ pagina, porPagina }) => {
      paginas.push([pagina, porPagina]);

      return { itens: [{ id: pagina }], meta: { total_paginas: 3 } };
    },
  });
  caso([[[1, 100], [2, 100], [3, 100]], 3], [paginas, todos.length], 'listarTodosOsFuncionarios percorre todas as páginas');

  return casos;
}
