import {
  ApiError, ausenciasApi, authApi, cargosApi, painelApi, departamentosApi, funcionariosApi, listarTodosOsFuncionarios,
  quandoASessaoExpirar, usuariosApi,
} from './api.js';
import {
  funcionariosDoFiltroDeAusencias, funcionariosParaAusencias, podeGerenciarAusencia, telaPermitida,
} from './perfil.js';
import {
  validarAusencia, validarCargo, validarDepartamento, validarDesligamento, validarFuncionario,
  validarLogin, validarTrocaDeSenha, validarUsuario,
} from './validador.js';
import * as ui from './ui.js';

/** Usuário da sessão (GET /auth/me ou a resposta do login). */
let usuario = null;

/** As telas só são ligadas uma vez, no primeiro login da página. */
let telas = null;

/**
 * Trava de envio: a validação roda no cliente, mas o envio é assíncrono,
 * e dois toques no botão (ou Enter repetido) disparariam dois POSTs.
 * Enquanto um envio está em curso, os seguintes são ignorados — não
 * enfileirados — e o botão fica desabilitado para o usuário ver o estado.
 */
let enviando = false;

/**
 * Ações em curso por id (desligar, excluir): o segundo clique não dispara
 * outra requisição que voltaria com 404 ou 409.
 */
const emAndamento = new Set();

/** Página atual da listagem; volta para 1 quando a busca ou o filtro mudam. */
let paginaAtual = 1;
let totalPaginas = 1;

/**
 * Cada carregamento ganha um número. Se o usuário digita rápido, uma resposta
 * antiga pode chegar depois da nova: só a do último pedido é desenhada.
 */
let ultimoCarregamento = 0;

/** Cargos da API: o formulário confere a faixa salarial antes de enviar. */
let cargos = [];

const acoesDaTabela = {
  aoEditar: iniciarEdicao,
  aoDesligar: abrirDesligamento,
  aoRemover: excluirFuncionario,
};

/**
 * `destacarCampos` só faz sentido quando o erro veio do formulário: um erro
 * ao carregar a lista não pode apagar os erros que o usuário está corrigindo.
 */
function tratarErro(erro, mensagemPadrao, { destacarCampos = false } = {}) {
  if (erro instanceof ApiError) {
    if (destacarCampos) {
      ui.mostrarErros(erro.fields);
    }

    ui.exibirMensagem(erro.message, 'erro');
    return;
  }

  console.error(erro);
  ui.exibirMensagem(mensagemPadrao, 'erro');
}

async function carregarFuncionarios() {
  const numero = ++ultimoCarregamento;
  const filtros = ui.obterFiltros();
  ui.exibirCarregando();

  try {
    let { itens, meta } = await funcionariosApi.listar({ ...filtros, pagina: paginaAtual });

    // Excluir o último da última página deixa a página vazia: volta uma.
    if (itens.length === 0 && meta.total > 0 && paginaAtual > meta.total_paginas) {
      paginaAtual = meta.total_paginas;
      ({ itens, meta } = await funcionariosApi.listar({ ...filtros, pagina: paginaAtual }));
    }

    if (numero !== ultimoCarregamento) {
      return;
    }

    totalPaginas = meta.total_paginas;
    ui.renderizarTabela(itens, meta, acoesDaTabela, { filtrando: ui.filtrando(filtros) });
  } catch (erro) {
    if (numero !== ultimoCarregamento) {
      return;
    }

    ui.renderizarTabela([], { total: 0, pagina: 1, total_paginas: 1 }, acoesDaTabela, { filtrando: ui.filtrando(filtros) });
    tratarErro(erro, 'Não foi possível carregar os funcionários.');
  }
}

/**
 * Departamentos e cargos para os selects do formulário e dos filtros.
 * Se um filtro escolhido sumiu (o item foi excluído), a lista recarrega.
 */
async function carregarVinculos() {
  try {
    const [listaDeDepartamentos, listaDeCargos] = await Promise.all([
      departamentosApi.listar(),
      cargosApi.listar(),
    ]);

    cargos = listaDeCargos;
    ui.definirOpcoesDeVinculo(listaDeDepartamentos, listaDeCargos);

    if (ui.definirOpcoesDosFiltros(listaDeDepartamentos, listaDeCargos)) {
      paginaAtual = 1;
      await carregarFuncionarios();
    }
  } catch (erro) {
    tratarErro(erro, 'Não foi possível carregar os departamentos e cargos.');
  }
}

async function iniciarEdicao(id) {
  try {
    const funcionario = await funcionariosApi.buscar(id);
    ui.iniciarEdicao(funcionario);
    ui.exibirMensagem(`Editando o cadastro de ${funcionario.nome}.`, 'info');
  } catch (erro) {
    tratarErro(erro, 'Não foi possível carregar o cadastro.');
  }
}

async function salvar(evento) {
  evento.preventDefault();

  if (enviando) {
    return;
  }

  const dados = ui.obterDadosFormulario();
  const erros = validarFuncionario(dados, undefined, cargos);

  if (Object.keys(erros).length > 0) {
    ui.mostrarErros(erros);
    ui.exibirMensagem('Revise os campos destacados antes de enviar.', 'erro');
    return;
  }

  ui.limparErros();
  const id = ui.obterIdEmEdicao();

  enviando = true;
  ui.definirEnvioEmAndamento(true);

  try {
    if (id === null) {
      const criado = await funcionariosApi.criar(dados);
      ui.exibirMensagem(`${criado.nome} foi cadastrado(a) com sucesso.`, 'sucesso');
    } else {
      await funcionariosApi.atualizar(id, dados);
      ui.exibirMensagem('Cadastro atualizado com sucesso.', 'sucesso');
    }

    ui.limparFormulario();
    await carregarFuncionarios();
  } catch (erro) {
    // Editando um cadastro que outra aba excluiu (404) ou desligou (409):
    // sai do modo edição e atualiza a lista, em vez de deixar o formulário
    // preso num cadastro que não pode mais ser salvo.
    if (id !== null && erro instanceof ApiError && (erro.status === 404 || erro.code === 'funcionario_desligado')) {
      ui.limparFormulario();
      await carregarFuncionarios();
      ui.exibirMensagem(
        erro.status === 404
          ? 'Este cadastro foi excluído e não pode mais ser editado.'
          : erro.message,
        'erro',
      );
      return;
    }

    tratarErro(erro, 'Não foi possível salvar o cadastro.', { destacarCampos: true });
  } finally {
    enviando = false;
    ui.definirEnvioEmAndamento(false);
  }
}

function abrirDesligamento(funcionario) {
  if (emAndamento.has(funcionario.id)) {
    return;
  }

  ui.abrirDesligamento(funcionario, (data) => confirmarDesligamento(funcionario, data));
}

async function confirmarDesligamento(funcionario, data) {
  if (emAndamento.has(funcionario.id)) {
    return;
  }

  const erro = validarDesligamento(data, funcionario.data_admissao);

  if (erro.data_desligamento) {
    ui.mostrarErroDesligamento(erro.data_desligamento);
    return;
  }

  emAndamento.add(funcionario.id);
  ui.definirDesligamentoEmAndamento(true);
  ui.definirAcaoEmAndamento(funcionario.id, true);

  try {
    await funcionariosApi.desligar(funcionario.id, data);
    ui.fecharDesligamento();

    if (ui.obterIdEmEdicao() === funcionario.id) {
      ui.limparFormulario();
    }

    ui.exibirMensagem(`${funcionario.nome} foi desligado(a). O cadastro fica no histórico.`, 'sucesso');
    await carregarFuncionarios();
  } catch (falha) {
    if (falha instanceof ApiError && falha.fields.data_desligamento) {
      ui.mostrarErroDesligamento(falha.fields.data_desligamento);
    } else {
      ui.fecharDesligamento();
      tratarErro(falha, 'Não foi possível desligar o funcionário.');
      await carregarFuncionarios();
    }

    ui.definirAcaoEmAndamento(funcionario.id, false);
  } finally {
    emAndamento.delete(funcionario.id);
    ui.definirDesligamentoEmAndamento(false);
  }
}

async function excluirFuncionario(funcionario) {
  if (emAndamento.has(funcionario.id)) {
    return;
  }

  const confirmado = window.confirm(
    `Excluir o cadastro de "${funcionario.nome}"?\n\n`
    + 'Use a exclusão só para um cadastro feito por engano: as férias e os afastamentos '
    + 'registrados para ele também são apagados. '
    + 'Para quem saiu da empresa, use "Desligar", que mantém o histórico.',
  );

  if (!confirmado) {
    return;
  }

  emAndamento.add(funcionario.id);
  ui.definirAcaoEmAndamento(funcionario.id, true);

  try {
    await funcionariosApi.remover(funcionario.id);

    if (ui.obterIdEmEdicao() === funcionario.id) {
      ui.limparFormulario();
    }

    ui.exibirMensagem('Cadastro excluído com sucesso.', 'sucesso');
    await carregarFuncionarios();
  } catch (erro) {
    tratarErro(erro, 'Não foi possível excluir o cadastro.');
    ui.definirAcaoEmAndamento(funcionario.id, false);
  } finally {
    emAndamento.delete(funcionario.id);
  }
}

function criarTelas() {
  return {
    departamentos: ui.criarTelaDeCadastro(ui.DEPARTAMENTO, {
      api: departamentosApi, validar: validarDepartamento, aoMudar: carregarVinculos, ApiError,
    }),
    cargos: ui.criarTelaDeCadastro(ui.CARGO, {
      api: cargosApi, validar: validarCargo, aoMudar: carregarVinculos, ApiError,
    }),
    ausencias: ui.criarTelaDeAusencias({
      api: ausenciasApi,
      listarFuncionarios: () => listarTodosOsFuncionarios(funcionariosApi),
      validar: (dados, dataAdmissao) => validarAusencia(dados, undefined, dataAdmissao),
      ApiError,
      podeGerenciar: (ausencia) => podeGerenciarAusencia(usuario, ausencia),
      doFormulario: (lista) => funcionariosParaAusencias(usuario, lista),
      doFiltro: (lista) => funcionariosDoFiltroDeAusencias(usuario, lista),
    }),
    usuarios: telaDeUsuarios(),
    painel: ui.criarTelaDoPainel({ api: painelApi, ApiError }),
  };
}

/** Usuários (só RH): antes da lista, o select de funcionários do formulário. */
function telaDeUsuarios() {
  const tela = ui.criarTelaDeCadastro(ui.USUARIO, { api: usuariosApi, validar: validarUsuario, ApiError });

  return {
    carregar: async () => {
      try {
        const funcionarios = await listarTodosOsFuncionarios(funcionariosApi);
        ui.preencherSelect(
          document.querySelector('#usuario-funcionario'),
          funcionarios.map((f) => ({ id: f.id, nome: f.situacao === 'desligado' ? `${f.nome} (desligado)` : f.nome })),
          'Nenhum (só para perfil RH)',
        );
      } catch (erro) {
        if (erro instanceof ApiError) {
          ui.exibirMensagem(erro.message, 'erro', '#mensagem-usuarios');
        }
      }

      return tela.carregar();
    },
  };
}

/**
 * Troca de aba. Voltar para Funcionários recarrega a lista, porque um nome
 * de departamento ou cargo (ou uma férias em andamento) pode ter mudado na
 * outra tela.
 */
function abrirTela(pedida) {
  if (usuario === null) {
    return;
  }

  // Endereço de uma aba que o perfil não tem (#usuarios para um gestor):
  // vai para a primeira permitida, sem pedir nada à API.
  const nome = telaPermitida(usuario.perfil, pedida);

  if (nome !== pedida) {
    window.history.replaceState(null, '', `#${nome}`);
  }

  ui.mostrarTela(nome);

  if (nome === 'funcionarios') {
    carregarFuncionarios();
    carregarMeusDados();
  } else {
    telas[nome].carregar();
  }
}

/** Cartão "Meus dados" de quem não é RH: o próprio cadastro completo. */
async function carregarMeusDados() {
  if (usuario.perfil === 'rh' || usuario.funcionario === null) {
    ui.mostrarMeusDados(null);
    return;
  }

  try {
    ui.mostrarMeusDados(await funcionariosApi.buscar(usuario.funcionario.id));
  } catch (erro) {
    ui.mostrarMeusDados(null);
    tratarErro(erro, 'Não foi possível carregar os seus dados.');
  }
}

/** Liga os eventos das telas: uma vez por carregamento da página. */
function ligarTelas() {
  ui.limitarDatasAteHoje();
  ui.aoSubmeter(salvar);
  ui.aoCancelarEdicao(() => {
    ui.limparFormulario();
    ui.exibirMensagem('Edição cancelada.', 'info');
  });
  ui.configurarEventosDeFormulario();
  ui.configurarDesligamento();
  ui.aoMudarFiltros(() => {
    paginaAtual = 1;
    carregarFuncionarios();
  });
  ui.aoMudarDePagina((passo) => {
    const destino = paginaAtual + passo;

    if (destino >= 1 && destino <= totalPaginas) {
      paginaAtual = destino;
      carregarFuncionarios();
    }
  });
  ui.aoTrocarDeTela(abrirTela);
  ui.configurarMenu();
  ui.configurarAtalhos();
  ui.configurarTrocaDeSenha({ validar: validarTrocaDeSenha, enviar: authApi.trocarSenha, ApiError });
  ui.aoSair(sair);
  telas = criarTelas();
}

/** Depois do login (ou com uma sessão que já existia): monta a interface do perfil. */
function entrarNaAplicacao(quem) {
  usuario = quem;
  ui.aplicarPerfil(usuario);
  ui.esconderLogin();

  if (telas === null) {
    ligarTelas();
  }

  carregarVinculos();
  abrirTela(ui.telaAtual());
}

let entrando = false;

async function entrar() {
  if (entrando) {
    return;
  }

  const { email, senha } = ui.obterDadosDoLogin();
  const erros = validarLogin({ email, senha });
  ui.mostrarErrosDoLogin(erros);

  if (Object.keys(erros).length > 0) {
    return;
  }

  entrando = true;
  ui.definirLoginEmAndamento(true);

  try {
    const quem = await authApi.entrar(email, senha);

    // Outra pessoa entrando na mesma aba depois de uma sessão expirada:
    // recarrega para nenhuma tela guardar dados do usuário anterior.
    if (telas !== null && usuario !== null && quem.id !== usuario.id) {
      window.location.reload();
      return;
    }

    entrarNaAplicacao(quem);
  } catch (erro) {
    if (erro instanceof ApiError) {
      // 401 senha errada, 403 acesso desativado, 429 muitas tentativas.
      ui.mostrarErrosDoLogin(erro.status === 422 ? erro.fields : {});
      ui.avisarNoLogin(erro.message, 'erro');
    } else {
      console.error(erro);
      ui.avisarNoLogin('Não foi possível entrar. Tente de novo.', 'erro');
    }
  } finally {
    entrando = false;
    ui.definirLoginEmAndamento(false);
  }
}

async function sair() {
  try {
    await authApi.sair();
  } catch {
    // Mesmo sem resposta, a tela volta ao login; o cookie expira sozinho.
  }

  // Recarregar limpa listas, formulários e estado de todas as telas.
  window.location.hash = '';
  window.location.reload();
}

/** 401 em qualquer pedido: a sessão acabou (expirou, saiu em outra aba, senha trocada). */
function sessaoPerdida() {
  if (!document.querySelector('#tela-login').hidden) {
    return;
  }

  ui.fecharDialogos();
  ui.mostrarLogin('Sua sessão terminou. Entre novamente para continuar.', 'info');
}

async function iniciar() {
  ui.aoEntrar(entrar);

  try {
    entrarNaAplicacao(await authApi.eu());
  } catch (erro) {
    if (erro instanceof ApiError && erro.status === 401) {
      ui.mostrarLogin();
      return;
    }

    ui.mostrarLogin(
      erro instanceof ApiError ? erro.message : 'Não foi possível falar com o servidor.',
      'erro',
    );
  } finally {
    // Só depois da primeira consulta: sem sessão ao abrir a página não é
    // "sessão terminou", é só a tela de login.
    quandoASessaoExpirar(sessaoPerdida);
  }
}

iniciar();
