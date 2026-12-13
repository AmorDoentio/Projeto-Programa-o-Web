import { textoDaPagina, textoDoContador, textoDoEstadoVazio } from '../../public/js/ui/tabela.js';
import { aguardarPausa, filtrando } from '../../public/js/ui/filtros.js';
import { API_BASE_URL } from '../../public/js/config.js';
import { afirmarIgual } from '../assertivas.js';

/**
 * Textos da listagem, filtros e endereço da API.
 */
export function testeTabela() {
  let casos = 0;

  // Defeito 9 da Fase 1: com a lista vazia, só o aviso aparece.
  afirmarIgual('', textoDoContador(0), 'lista vazia não mostra "0 funcionários"');
  casos += 1;
  afirmarIgual('1 funcionário encontrado.', textoDoContador(1), 'singular com um cadastro');
  casos += 1;
  afirmarIgual('23 funcionários encontrados.', textoDoContador(23), 'plural conta o total, não só a página');
  casos += 1;
  afirmarIgual('Página 2 de 3', textoDaPagina({ pagina: 2, total_paginas: 3 }), 'indicador de página');
  casos += 1;
  afirmarIgual(
    'Nenhum funcionário encontrado com esses filtros.',
    textoDoEstadoVazio(true),
    'lista vazia por causa do filtro diz que é o filtro',
  );
  casos += 1;
  afirmarIgual(
    true,
    textoDoEstadoVazio(false).startsWith('Nenhum funcionário cadastrado'),
    'e sem filtro convida a cadastrar',
  );
  casos += 1;

  afirmarIgual(false, filtrando({ busca: '', situacao: '' }), 'sem busca e sem situação não está filtrando');
  casos += 1;
  afirmarIgual(true, filtrando({ busca: '', situacao: 'afastado' }), 'com situação está filtrando');
  casos += 1;

  // A busca espera o usuário parar de digitar: só o último disparo chama a API.
  const pendentes = new Map();
  let proximo = 1;
  const relogio = {
    setTimeout: (funcao) => {
      pendentes.set(proximo, funcao);
      proximo += 1;

      return proximo - 1;
    },
    clearTimeout: (id) => pendentes.delete(id),
  };
  const chamadas = [];
  const buscar = aguardarPausa((texto) => chamadas.push(texto), 300, relogio);
  buscar('M');
  buscar('Ma');
  buscar('Mar');
  pendentes.forEach((funcao) => funcao());
  afirmarIgual(['Mar'], chamadas, 'três teclas rápidas geram uma só busca, com o texto final');
  casos += 1;

  // Defeito 8 da Fase 1: endereço relativo, servido pelo proxy do frontend.
  afirmarIgual('/api', API_BASE_URL, 'a API é chamada pelo mesmo host do frontend (/api)');
  casos += 1;

  return casos;
}
