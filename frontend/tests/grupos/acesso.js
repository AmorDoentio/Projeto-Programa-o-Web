import { ApiError, criarAuthApi, criarFuncionariosApi, quandoASessaoExpirar } from '../../public/js/api.js';
import {
  funcionariosDoFiltroDeAusencias, funcionariosParaAusencias, nomeDoUsuario, podeGerenciarAusencia,
  podeRegistrarAusencias, rotuloPerfil, telaPermitida, telasDoPerfil,
} from '../../public/js/perfil.js';
import {
  erroDeSenha, validarLogin, validarTrocaDeSenha, validarUsuario,
} from '../../public/js/validador.js';
import { celulasDeUsuario } from '../../public/js/ui/cadastro.js';
import { textoOuTraco } from '../../public/js/ui/tabela.js';
import { telaDoHash } from '../../public/js/ui/navegacao.js';
import { afirmar, afirmarIgual, capturar } from '../assertivas.js';

const BASE = 'http://api.teste';

function resposta(payload, status = 200) {
  return { ok: status >= 200 && status < 300, status, json: async () => payload };
}

const RH = { id: 1, perfil: 'rh', email: 'admin@empresa.com.br', funcionario: null };
const GESTOR = { id: 2, perfil: 'gestor', email: 'gestor@empresa.com.br', funcionario: { id: 10, nome: 'Carla Gestora' } };
const FUNCIONARIO = { id: 3, perfil: 'funcionario', email: 'ana@empresa.com.br', funcionario: { id: 11, nome: 'Ana' } };

/**
 * Login e perfis no navegador: as mesmas mensagens de Senha.php,
 * AuthService.php e UsuarioService.php, o aviso de sessão perdida (401) e
 * o que cada perfil vê na interface.
 */
export async function testeAcesso() {
  let casos = 0;
  const caso = (esperado, recebido, descricao) => {
    afirmarIgual(esperado, recebido, descricao);
    casos += 1;
  };

  // Senha: mesma regra do backend.
  caso('A senha é obrigatória.', erroDeSenha(''), 'senha vazia');
  caso('A senha deve ter pelo menos 8 caracteres.', erroDeSenha('abc123'), 'senha curta');
  caso('A senha deve ter letras e números.', erroDeSenha('abcdefgh'), 'senha só com letras');
  caso('A senha deve ter letras e números.', erroDeSenha('12345678'), 'senha só com números');
  caso('A senha deve ter no máximo 72 bytes.', erroDeSenha(`a1${'é'.repeat(36)}`), 'limite do bcrypt conta bytes');
  caso(null, erroDeSenha('Ação2025'), 'letras acentuadas contam como letras');
  caso('A nova senha deve ter pelo menos 8 caracteres.', erroDeSenha('a1', 'A nova senha'), 'rótulo da mensagem');

  caso({ email: 'Informe o e-mail.', senha: 'Informe a senha.' }, validarLogin({ email: '  ', senha: '' }), 'login vazio');
  caso({}, validarLogin({ email: 'a@b.com', senha: 'x' }), 'login preenchido passa (a API confere)');

  caso(
    { senha_atual: 'Informe a senha atual.', nova_senha: 'A nova senha é obrigatória.' },
    validarTrocaDeSenha({}),
    'troca de senha vazia',
  );
  caso(
    { nova_senha: 'A nova senha deve ser diferente da atual.' },
    validarTrocaDeSenha({ senha_atual: 'Senha123', nova_senha: 'Senha123', confirmacao: 'Senha123' }),
    'nova igual à atual',
  );
  caso(
    { confirmacao: 'A confirmação não confere com a nova senha.' },
    validarTrocaDeSenha({ senha_atual: 'Senha123', nova_senha: 'Nova12345', confirmacao: 'Nova1234' }),
    'confirmação diferente',
  );

  // Usuário (tela do RH).
  caso(
    {
      email: 'O e-mail é obrigatório.',
      perfil: 'Selecione o perfil.',
      senha: 'A senha é obrigatória.',
    },
    validarUsuario({ email: '', perfil: '', funcionario_id: null, senha: '' }),
    'usuário vazio',
  );
  caso(
    { email: 'O e-mail informado é inválido.', funcionario_id: 'Selecione o funcionário ligado a este acesso.' },
    validarUsuario({ email: 'sem-arroba', perfil: 'gestor', funcionario_id: null, senha: 'Senha123' }),
    'gestor exige funcionário',
  );
  caso(
    {},
    validarUsuario({ email: 'rh2@empresa.com.br', perfil: 'rh', funcionario_id: null, senha: 'Senha123' }),
    'RH sem funcionário é válido',
  );
  caso(
    {},
    validarUsuario({ email: 'ana@empresa.com.br', perfil: 'funcionario', funcionario_id: 11, senha: '' }, { editando: true }),
    'na edição, senha vazia mantém a atual',
  );
  caso(
    { perfil: 'O perfil deve ser "rh", "gestor" ou "funcionario".' },
    validarUsuario({ email: 'x@empresa.com.br', perfil: 'admin', funcionario_id: null, senha: 'Senha123' }),
    'perfil desconhecido',
  );
  caso(
    ['ana@empresa.com.br', 'Funcionário', 'Ana', 'Inativo'],
    celulasDeUsuario({ email: 'ana@empresa.com.br', perfil: 'funcionario', funcionario: { id: 11, nome: 'Ana' }, ativo: false }),
    'células da tabela de usuários',
  );
  caso(['admin@empresa.com.br', 'RH', '—', 'Ativo'], celulasDeUsuario({ ...RH, ativo: true }), 'RH sem funcionário mostra traço');

  // Perfis na interface.
  caso(['painel', 'funcionarios', 'departamentos', 'cargos', 'ausencias', 'usuarios'], telasDoPerfil('rh'), 'RH vê todas as telas');
  caso(['painel', 'funcionarios', 'ausencias'], telasDoPerfil('gestor'), 'gestor vê painel, funcionários e férias');
  caso('painel', telaPermitida('funcionario', 'usuarios'), 'tela sem permissão volta para o painel');
  caso('ausencias', telaPermitida('gestor', 'ausencias'), 'tela permitida é mantida');
  caso('usuarios', telaDoHash('#usuarios'), 'aba de usuários no endereço');
  caso('Gestor', rotuloPerfil('gestor'), 'rótulo do perfil');
  caso('admin@empresa.com.br', nomeDoUsuario(RH), 'RH sem cadastro aparece pelo e-mail');
  caso('Carla Gestora', nomeDoUsuario(GESTOR), 'usuário com cadastro aparece pelo nome');
  caso(false, podeRegistrarAusencias(FUNCIONARIO), 'funcionário só consulta as férias');

  const daEquipe = { funcionario: { id: 12, nome: 'Bruno' } };
  const doGestor = { funcionario: { id: 10, nome: 'Carla Gestora' } };
  caso(true, podeGerenciarAusencia(GESTOR, daEquipe), 'gestor gerencia as férias da equipe');
  caso(false, podeGerenciarAusencia(GESTOR, doGestor), 'gestor não gerencia as próprias férias');
  caso(true, podeGerenciarAusencia(RH, doGestor), 'RH gerencia todas');
  caso(false, podeGerenciarAusencia(FUNCIONARIO, daEquipe), 'funcionário não gerencia nenhuma');

  const lista = [
    { id: 10, nome: 'Carla Gestora', visao: 'completa' },
    { id: 12, nome: 'Bruno', visao: 'profissional' },
    { id: 20, nome: 'Outro depto', visao: 'diretorio' },
  ];
  caso([12], funcionariosParaAusencias(GESTOR, lista).map((f) => f.id), 'formulário do gestor: só a equipe, sem ele');
  caso([10, 12], funcionariosDoFiltroDeAusencias(GESTOR, lista).map((f) => f.id), 'filtro do gestor: equipe e ele');
  caso([], funcionariosParaAusencias(FUNCIONARIO, lista), 'funcionário não tem formulário');
  caso(3, funcionariosParaAusencias(RH, lista).length, 'RH escolhe qualquer um');
  caso('—', textoOuTraco(undefined), 'campo que o perfil não recebe vira traço');
  caso('R$ 10', textoOuTraco(10, (v) => `R$ ${v}`), 'campo presente é formatado');

  // Cliente de autenticação.
  let pedido;
  const auth = criarAuthApi({
    baseUrl: BASE,
    fetchImpl: async (url, opcoes) => {
      pedido = { url, ...opcoes };

      return resposta({ data: RH });
    },
  });
  caso(RH, await auth.entrar('admin@empresa.com.br', 'Admin1234'), 'login devolve o usuário');
  caso(`${BASE}/auth/login`, pedido.url, 'login vai para /auth/login');
  caso('POST', pedido.method, 'login é POST');
  caso('same-origin', pedido.credentials, 'o cookie de sessão acompanha o pedido');
  caso({ email: 'admin@empresa.com.br', senha: 'Admin1234' }, JSON.parse(pedido.body), 'corpo do login');

  const semCorpo = criarAuthApi({
    baseUrl: BASE,
    fetchImpl: async (url, opcoes) => {
      pedido = { url, ...opcoes };

      return { ok: true, status: 204, json: async () => null };
    },
  });
  caso(null, await semCorpo.trocarSenha('Velha123', 'Nova12345'), 'troca de senha responde 204');
  caso({ senha_atual: 'Velha123', nova_senha: 'Nova12345' }, JSON.parse(pedido.body), 'corpo da troca de senha');
  caso('PUT', pedido.method, 'troca de senha é PUT');

  // 401: avisa a aplicação, exceto no próprio login (lá é senha errada).
  let avisos = 0;
  quandoASessaoExpirar(() => { avisos += 1; });
  const negado = resposta({ error: { code: 'nao_autenticado', message: 'Faça login.' } }, 401);
  const funcionarios = criarFuncionariosApi({ baseUrl: BASE, fetchImpl: async () => negado });
  const erro = await capturar(() => funcionarios.listar());
  afirmar('401 vira ApiError', erro instanceof ApiError && erro.status === 401);
  casos += 1;
  caso(1, avisos, '401 numa tela avisa que a sessão terminou');

  const loginErrado = criarAuthApi({
    baseUrl: BASE,
    fetchImpl: async () => resposta({ error: { code: 'credenciais_invalidas', message: 'E-mail ou senha incorretos.' } }, 401),
  });
  const erroDeLogin = await capturar(() => loginErrado.entrar('a@b.com', 'x'));
  caso('E-mail ou senha incorretos.', erroDeLogin.message, 'mensagem do login errado');
  caso(1, avisos, '401 no login não conta como sessão perdida');
  quandoASessaoExpirar(() => {});

  return casos;
}
