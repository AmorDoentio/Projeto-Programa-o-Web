import { textoDoContador } from '../../public/js/ui/tabela.js';
import { API_BASE_URL } from '../../public/js/config.js';
import { afirmarIgual } from '../assertivas.js';

/**
 * Contador da listagem e endereço da API.
 */
export function testeTabela() {
  let casos = 0;

  // Defeito 9: com a lista vazia, só o aviso de "nenhum cadastro" aparece.
  afirmarIgual('', textoDoContador(0), 'lista vazia não mostra "0 pessoas cadastradas"');
  casos += 1;
  afirmarIgual('1 pessoa cadastrada.', textoDoContador(1), 'singular com um cadastro');
  casos += 1;
  afirmarIgual('3 pessoas cadastradas.', textoDoContador(3), 'plural com vários cadastros');
  casos += 1;

  // Defeito 8: endereço relativo, servido pelo proxy do frontend.
  afirmarIgual('/api', API_BASE_URL, 'a API é chamada pelo mesmo host do frontend (/api)');
  casos += 1;

  return casos;
}
