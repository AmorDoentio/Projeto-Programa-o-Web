/**
 * Busca e filtro de situação da listagem.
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
  };
}

export function filtrando({ busca, situacao }) {
  return busca !== '' || situacao !== '';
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

  // Enter na busca não recarrega a página.
  elemento('#form-filtros').addEventListener('submit', (evento) => {
    evento.preventDefault();
    handler();
  });
}
