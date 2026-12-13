/**
 * Abas do topo: Funcionários, Departamentos, Cargos, Férias e afastamentos
 * e Usuários (as que o perfil não usa ficam escondidas).
 * A tela escolhida fica no endereço (#departamentos), então recarregar a
 * página ou usar o "voltar" do navegador mantém o usuário onde estava.
 */

export const TELAS = ['funcionarios', 'departamentos', 'cargos', 'ausencias', 'usuarios'];

/** "#cargos" → "cargos"; qualquer outra coisa → "funcionarios". */
export function telaDoHash(hash) {
  const nome = String(hash ?? '').replace(/^#/, '');

  return TELAS.includes(nome) ? nome : 'funcionarios';
}

export function mostrarTela(nome) {
  document.querySelectorAll('[data-tela]').forEach((tela) => {
    tela.hidden = tela.dataset.tela !== nome;
  });

  document.querySelectorAll('[data-aba]').forEach((aba) => {
    if (aba.dataset.aba === nome) {
      aba.setAttribute('aria-current', 'page');
    } else {
      aba.removeAttribute('aria-current');
    }
  });
}

export function aoTrocarDeTela(handler) {
  window.addEventListener('hashchange', () => handler(telaDoHash(window.location.hash)));
}

export function telaAtual() {
  return telaDoHash(window.location.hash);
}
