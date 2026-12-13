import { preencherSelect } from './formulario.js';

/**
 * Busca e filtros (situação, departamento e cargo) da listagem.
 * A busca espera o usuário parar de digitar (300 ms) antes de consultar a API.
 */

const ESPERA_DA_BUSCA_MS = 300;

function elemento(seletor) {
  return document.querySelector(seletor);
}

export function obterFiltros() {
  return {
    busca: elemento('#filtro-busca').value.trim(),
    situacao: elemento('#filtro-situacao').value,
    departamentoId: elemento('#filtro-departamento').value,
    cargoId: elemento('#filtro-cargo').value,
  };
}

export function filtrando({
  busca = '', situacao = '', departamentoId = '', cargoId = '',
}) {
  return busca !== '' || situacao !== '' || departamentoId !== '' || cargoId !== '';
}

/**
 * Opções dos filtros de departamento e cargo. Devolve true se um filtro
 * escolhido deixou de existir (foi excluído) e a lista precisa recarregar.
 */
export function definirOpcoesDosFiltros(departamentos, cargos) {
  const antes = [elemento('#filtro-departamento').value, elemento('#filtro-cargo').value];

  preencherSelect(elemento('#filtro-departamento'), departamentos, 'Todos');
  preencherSelect(elemento('#filtro-cargo'), cargos, 'Todos');

  return antes[0] !== elemento('#filtro-departamento').value || antes[1] !== elemento('#filtro-cargo').value;
}

/**
 * Atrasa a chamada até `espera` ms depois do último disparo.
 * `relogio` entra por parâmetro para o teste não depender do tempo real.
 */
export function aguardarPausa(funcao, espera = ESPERA_DA_BUSCA_MS, relogio = globalThis) {
  let temporizador = null;

  return (...argumentos) => {
    relogio.clearTimeout(temporizador);
    temporizador = relogio.setTimeout(() => funcao(...argumentos), espera);
  };
}

export function aoMudarFiltros(handler) {
  const buscaAtrasada = aguardarPausa(handler);

  elemento('#filtro-busca').addEventListener('input', buscaAtrasada);
  elemento('#filtro-situacao').addEventListener('change', handler);
  elemento('#filtro-departamento').addEventListener('change', handler);
  elemento('#filtro-cargo').addEventListener('change', handler);

  // Enter na busca não recarrega a página.
  elemento('#form-filtros').addEventListener('submit', (evento) => {
    evento.preventDefault();
    handler();
  });
}
