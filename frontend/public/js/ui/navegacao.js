/**
 * Menu lateral: Painel, Funcionários, Departamentos, Cargos, Férias e
 * afastamentos e Usuários (os itens que o perfil não usa ficam escondidos).
 * A tela escolhida fica no endereço (#departamentos), então recarregar a
 * página ou usar o "voltar" do navegador mantém o usuário onde estava.
 */

export const TELAS = ['painel', 'funcionarios', 'departamentos', 'cargos', 'ausencias', 'usuarios'];

/** Título e subtítulo da barra do topo de cada tela. */
export const TITULOS = {
  painel: ['Painel', 'Resumo do dia: quem está na equipe, quem está ausente e o que vem pela frente.'],
  funcionarios: ['Funcionários', 'Cadastro, busca e desligamento.'],
  departamentos: ['Departamentos', 'As áreas da empresa.'],
  cargos: ['Cargos', 'Funções e faixas salariais.'],
  ausencias: ['Férias e afastamentos', 'Períodos agendados, em andamento e concluídos.'],
  usuarios: ['Usuários', 'Quem acessa o sistema e com qual perfil.'],
};

/** "#cargos" → "cargos"; qualquer outra coisa → "painel" (a tela inicial). */
export function telaDoHash(hash) {
  const nome = String(hash ?? '').replace(/^#/, '');

  return TELAS.includes(nome) ? nome : 'painel';
}

export function mostrarTela(nome) {
  document.querySelectorAll('[data-tela]').forEach((tela) => {
    tela.hidden = tela.dataset.tela !== nome;
  });

  const [titulo, subtitulo] = TITULOS[nome] ?? ['', ''];
  document.querySelector('#titulo-tela').textContent = titulo;
  document.querySelector('#subtitulo-tela').textContent = subtitulo;
  document.title = `${titulo} · Gestão de Funcionários`;
  fecharMenu();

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

/* Menu no celular: gaveta que abre sobre a página. */

export function fecharMenu() {
  document.body.classList.remove('menu-aberto');
  document.querySelector('#fundo-menu').hidden = true;
  document.querySelector('#botao-menu').setAttribute('aria-expanded', 'false');
}

function abrirMenu() {
  document.body.classList.add('menu-aberto');
  document.querySelector('#fundo-menu').hidden = false;
  document.querySelector('#botao-menu').setAttribute('aria-expanded', 'true');
  document.querySelector('#menu-lateral [data-aba]:not([hidden])')?.focus();
}

export function configurarMenu() {
  document.querySelector('#botao-menu').addEventListener('click', () => {
    if (document.body.classList.contains('menu-aberto')) {
      fecharMenu();
    } else {
      abrirMenu();
    }
  });
  document.querySelector('#fundo-menu').addEventListener('click', fecharMenu);
  document.addEventListener('keydown', (evento) => {
    if (evento.key === 'Escape' && document.body.classList.contains('menu-aberto')) {
      fecharMenu();
      document.querySelector('#botao-menu').focus();
    }
  });
}
