import { formatarCpf } from '../cpf.js';
import {
  formatarData, formatarMoeda, formatarTelefone, rotuloSituacao,
} from '../formatos.js';
import { nomeDoUsuario, rotuloPerfil, telasDoPerfil } from '../perfil.js';
import { exibirMensagem } from './mensagens.js';

/**
 * Tela de login, topo com o usuário da sessão, diálogo de troca de senha e
 * o cartão "Meus dados". Consulta o DOM sob demanda.
 */

function elemento(seletor) {
  return document.querySelector(seletor);
}

/** Erros por campo num formulário que marca as mensagens com data-erro. */
function mostrarErrosEm(form, erros) {
  form.querySelectorAll('[data-erro]').forEach((texto) => {
    texto.textContent = '';
    texto.hidden = true;
  });
  form.querySelectorAll('.campo-invalido').forEach((entrada) => {
    entrada.classList.remove('campo-invalido');
    entrada.removeAttribute('aria-invalid');
  });

  let primeiro = null;

  Object.entries(erros).forEach(([campo, mensagem]) => {
    const texto = form.querySelector(`[data-erro="${campo}"]`);
    const entrada = form.elements[campo];

    if (texto) {
      texto.textContent = mensagem;
      texto.hidden = false;
    }

    if (entrada) {
      entrada.classList.add('campo-invalido');
      entrada.setAttribute('aria-invalid', 'true');
      primeiro ??= entrada;
    }
  });

  primeiro?.focus();
}

/* ---------- Login ---------- */

export function mostrarLogin(mensagem = '', tipo = 'info') {
  elemento('#aplicacao').hidden = true;
  elemento('#tela-login').hidden = false;
  document.body.dataset.perfil = '';
  const form = elemento('#form-login');
  form.elements.senha.value = '';

  if (mensagem === '') {
    elemento('#mensagem-login').hidden = true;
  } else {
    exibirMensagem(mensagem, tipo, '#mensagem-login');
  }

  (form.elements.email.value === '' ? form.elements.email : form.elements.senha).focus();
}

export function esconderLogin() {
  elemento('#tela-login').hidden = true;
  elemento('#aplicacao').hidden = false;
}

export function obterDadosDoLogin() {
  const form = elemento('#form-login');

  return { email: form.elements.email.value.trim(), senha: form.elements.senha.value };
}

export function mostrarErrosDoLogin(erros) {
  mostrarErrosEm(elemento('#form-login'), erros);
}

export function avisarNoLogin(texto, tipo = 'erro') {
  exibirMensagem(texto, tipo, '#mensagem-login');
}

export function definirLoginEmAndamento(emAndamento) {
  const botao = elemento('#form-login [data-botao="entrar"]');
  botao.disabled = emAndamento;
  botao.setAttribute('aria-busy', String(emAndamento));
  botao.textContent = emAndamento ? 'Entrando...' : 'Entrar';
}

export function aoEntrar(handler) {
  elemento('#form-login').addEventListener('submit', (evento) => {
    evento.preventDefault();
    handler();
  });
}

/* ---------- Perfil na interface ---------- */

/**
 * Ajusta a página ao perfil: o atributo data-perfil do body esconde pelo
 * CSS o que o perfil não usa; as abas sem permissão somem; quem não é RH
 * não busca por CPF nem filtra desligados (a API também não deixa).
 */
export function aplicarPerfil(usuario) {
  document.body.dataset.perfil = usuario.perfil;
  elemento('#usuario-nome').textContent = nomeDoUsuario(usuario);
  elemento('#usuario-iniciais').textContent = iniciais(nomeDoUsuario(usuario));
  elemento('#usuario-perfil').textContent = `Perfil: ${rotuloPerfil(usuario.perfil)}`;

  const telas = telasDoPerfil(usuario.perfil);
  document.querySelectorAll('[data-aba]').forEach((aba) => {
    aba.hidden = !telas.includes(aba.dataset.aba);
  });

  const rh = usuario.perfil === 'rh';
  elemento('#rotulo-busca').textContent = rh ? 'Buscar por nome ou CPF' : 'Buscar por nome';
  elemento('#filtro-busca').placeholder = rh ? 'Ex.: Maria ou 529.982' : 'Ex.: Maria';

  const opcaoDesligados = elemento('#filtro-situacao option[value="desligado"]');

  if (opcaoDesligados && !rh) {
    opcaoDesligados.remove();
  }

  elemento('#titulo-listagem').textContent = rh ? 'Funcionários' : 'Colegas';
}

/** "Carla Gestora" → "CG"; "admin@empresa.com.br" → "A". */
export function iniciais(nome) {
  const texto = String(nome ?? '').split('@')[0];
  const palavras = texto.split(/[\s._-]+/u).filter((p) => /\p{L}/u.test(p));

  if (palavras.length === 0) {
    return '?';
  }

  const primeira = [...palavras[0]][0];
  const ultima = palavras.length > 1 && !String(nome).includes('@') ? [...palavras[palavras.length - 1]][0] : '';

  return (primeira + ultima).toUpperCase();
}

/** Atalhos do painel: abrem a tela e já põem o cursor no primeiro campo. */
export function configurarAtalhos() {
  const campos = {
    'novo-funcionario': '#nome',
    'nova-ausencia': '#ausencia-funcionario',
    'novo-usuario': '#usuario-email',
  };

  document.querySelectorAll('[data-atalho]').forEach((atalho) => {
    atalho.addEventListener('click', () => {
      window.setTimeout(() => document.querySelector(campos[atalho.dataset.atalho])?.focus(), 50);
    });
  });
}

export function aoSair(handler) {
  elemento('#botao-sair').addEventListener('click', handler);
}

/* ---------- Meus dados ---------- */

/** Pares [rótulo, valor] do cartão "Meus dados" (cadastro completo). */
export function linhasDosMeusDados(f) {
  return [
    ['Nome', f.nome],
    ['CPF', formatarCpf(f.cpf)],
    ['RG', f.rg],
    ['Nascimento', formatarData(f.data_nascimento)],
    ['E-mail', f.email],
    ['Telefone', formatarTelefone(f.telefone)],
    ['Departamento', f.departamento?.nome ?? '—'],
    ['Cargo', f.cargo?.nome ?? '—'],
    ['Admissão', formatarData(f.data_admissao)],
    ['Salário', formatarMoeda(f.salario)],
    ['Situação', rotuloSituacao(f.situacao)],
  ];
}

export function mostrarMeusDados(funcionario) {
  const cartao = elemento('#meus-dados');

  if (funcionario === null) {
    cartao.hidden = true;

    return;
  }

  const lista = elemento('#lista-meus-dados');
  lista.replaceChildren(...linhasDosMeusDados(funcionario).map(([rotulo, valor]) => {
    const grupo = document.createElement('div');
    const dt = document.createElement('dt');
    const dd = document.createElement('dd');
    dt.textContent = rotulo;
    dd.textContent = valor;
    grupo.append(dt, dd);

    return grupo;
  }));
  cartao.hidden = false;
}

/* ---------- Troca de senha ---------- */

/**
 * Liga o diálogo "Trocar senha". `aoConfirmar(dados)` devolve uma promessa;
 * se rejeitar com erros por campo, eles aparecem no próprio diálogo.
 */
export function configurarTrocaDeSenha({ validar, enviar, ApiError }) {
  const dialogo = elemento('#dialogo-senha');
  const form = elemento('#form-senha');
  const botaoSalvar = form.querySelector('[data-botao="salvar"]');
  let enviando = false;

  elemento('#botao-trocar-senha').addEventListener('click', () => {
    form.reset();
    mostrarErrosEm(form, {});
    dialogo.showModal();
    form.elements.senha_atual.focus();
  });
  form.querySelector('[data-botao="cancelar"]').addEventListener('click', () => dialogo.close());

  form.addEventListener('submit', async (evento) => {
    evento.preventDefault();

    if (enviando) {
      return;
    }

    const dados = {
      senha_atual: form.elements.senha_atual.value,
      nova_senha: form.elements.nova_senha.value,
      confirmacao: form.elements.confirmacao.value,
    };
    const erros = validar(dados);

    if (Object.keys(erros).length > 0) {
      mostrarErrosEm(form, erros);
      return;
    }

    enviando = true;
    botaoSalvar.disabled = true;

    try {
      await enviar(dados.senha_atual, dados.nova_senha);
      dialogo.close();
      exibirMensagem('Senha alterada. As outras sessões deste acesso foram encerradas.', 'sucesso');
    } catch (erro) {
      if (erro instanceof ApiError && Object.keys(erro.fields).length > 0) {
        mostrarErrosEm(form, erro.fields);
      } else {
        dialogo.close();
        exibirMensagem(erro instanceof ApiError ? erro.message : 'Não foi possível trocar a senha.', 'erro');
      }
    } finally {
      enviando = false;
      botaoSalvar.disabled = false;
    }
  });
}

export function fecharDialogos() {
  document.querySelectorAll('dialog[open]').forEach((d) => d.close());
}
