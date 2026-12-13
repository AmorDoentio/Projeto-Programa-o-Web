import { cpfValido, somenteDigitos } from './cpf.js';
import { formatarData, formatarReais, hojeIso } from './formatos.js';

/**
 * Validação no navegador: as mesmas regras e as mesmas mensagens de
 * backend/src/Domain/FuncionarioValidator.php e CadastroValidator.php.
 * Serve para dar retorno rápido; a fonte da verdade continua sendo a API.
 */

const NOME_MINIMO = 3;
const NOME_MAXIMO = 120;
const RG_MINIMO = 4;
const RG_MAXIMO = 20;
const EMAIL_MAXIMO = 254;
const IDADE_MINIMA = 14;
const SALARIO_MAXIMO_CENTAVOS = 100_000_000;
const NASCIMENTO_MINIMO = '1900-01-01';
const CADASTRO_NOME_MINIMO = 2;
const CADASTRO_NOME_MAXIMO = 80;
const DESCRICAO_MAXIMO = 255;
const OBSERVACAO_MAXIMO = 255;
const FERIAS_MAXIMO_DIAS = 30;
const AFASTAMENTO_MAXIMO_DIAS = 365;
const TIPOS_AUSENCIA = ['ferias', 'licenca_medica', 'licenca_maternidade', 'licenca_paternidade', 'outro'];

// Mesmo padrão do backend: palavras de letras separadas por um único espaço,
// hífen ou apóstrofo; cada palavra pode terminar em ponto (abreviação).
const PADRAO_NOME = /^\p{L}[\p{L}\p{M}]*\.?(?:[ '-]\p{L}[\p{L}\p{M}]*\.?)*$/u;
const PADRAO_RG = /^[A-Za-z0-9./\- ]+$/;
const PADRAO_MASCARA_CPF = /[^0-9.\-\s]/;
const PADRAO_MASCARA_TELEFONE = /[^0-9()\-\s]/;
// Departamento e cargo: começa com letra ou número; aceita "P&D", "TI / Suporte".
const PADRAO_NOME_CADASTRO = /^[\p{L}\p{N}][\p{L}\p{M}\p{N} &/.,()'-]*$/u;
const PADRAO_EMAIL = /^[a-z0-9._%+-]+@(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}$/;

/**
 * Texto aparado, com espaços colapsados e em Unicode NFC — "e" + acento
 * combinante vira "é", como o backend faz.
 */
export function normalizar(valor) {
  return String(valor ?? '').normalize('NFC').trim().replace(/\s+/g, ' ');
}

/**
 * Tamanho em caracteres visíveis: conta pontos de código (não unidades
 * UTF-16, como `length`) e ignora acentos combinantes — mesma regra do
 * mb_strlen do backend.
 */
function tamanho(valor) {
  return [...valor.replace(/\p{M}/gu, '')].length;
}

/** Data ISO real (nada de 30/02), como Data::ler() do backend. */
export function dataValida(valor) {
  const partes = /^(\d{4})-(\d{2})-(\d{2})$/.exec(valor);

  if (!partes) {
    return false;
  }

  const [ano, mes, dia] = partes.slice(1).map(Number);
  const data = new Date(Date.UTC(ano, mes - 1, dia));

  return data.getUTCFullYear() === ano && data.getUTCMonth() === mes - 1 && data.getUTCDate() === dia;
}

/** Anos completos entre duas datas ISO: o aniversário conta no próprio dia. */
export function anosEntre(inicio, fim) {
  const [anoInicio, mesInicio, diaInicio] = inicio.split('-').map(Number);
  const [anoFim, mesFim, diaFim] = fim.split('-').map(Number);
  let anos = anoFim - anoInicio;

  if (mesFim < mesInicio || (mesFim === mesInicio && diaFim < diaInicio)) {
    anos -= 1;
  }

  return Math.max(0, anos);
}

function validarNome(valor) {
  if (valor === '') {
    return 'O nome é obrigatório.';
  }

  if (tamanho(valor) < NOME_MINIMO) {
    return `O nome deve ter no mínimo ${NOME_MINIMO} caracteres.`;
  }

  if (tamanho(valor) > NOME_MAXIMO) {
    return `O nome deve ter no máximo ${NOME_MAXIMO} caracteres.`;
  }

  if (!PADRAO_NOME.test(valor)) {
    return 'O nome contém caracteres inválidos.';
  }

  return null;
}

function validarCpf(valor) {
  const texto = String(valor ?? '').trim();

  if (texto === '') {
    return 'O CPF é obrigatório.';
  }

  if (PADRAO_MASCARA_CPF.test(texto)) {
    return 'O CPF deve conter apenas números, pontos e hífen.';
  }

  if (somenteDigitos(texto).length !== 11) {
    return 'O CPF deve conter 11 dígitos.';
  }

  if (!cpfValido(texto)) {
    return 'O CPF informado é inválido.';
  }

  return null;
}

function validarRg(valor) {
  if (valor === '') {
    return 'O RG é obrigatório.';
  }

  if (tamanho(valor) < RG_MINIMO || tamanho(valor) > RG_MAXIMO) {
    return `O RG deve ter entre ${RG_MINIMO} e ${RG_MAXIMO} caracteres.`;
  }

  if (!PADRAO_RG.test(valor)) {
    return 'O RG contém caracteres inválidos.';
  }

  if (!/\d/.test(valor)) {
    return 'O RG deve conter números.';
  }

  return null;
}

/** `rotulo` já vem com o artigo: "A data de admissão". */
function validarData(valor, rotulo, hoje) {
  if (valor === '') {
    return `${rotulo} é obrigatória.`;
  }

  if (!dataValida(valor)) {
    return `${rotulo} é inválida. Use o formato AAAA-MM-DD.`;
  }

  // Datas ISO de mesmo tamanho comparam corretamente como texto.
  if (valor > hoje) {
    return `${rotulo} não pode estar no futuro.`;
  }

  return null;
}

function validarNascimento(valor, hoje) {
  const erro = validarData(valor, 'A data de nascimento', hoje);

  if (erro === null && valor < NASCIMENTO_MINIMO) {
    return 'A data de nascimento deve ser posterior a 01/01/1900.';
  }

  return erro;
}

function validarEmail(valor) {
  if (valor === '') {
    return 'O e-mail é obrigatório.';
  }

  if (new TextEncoder().encode(valor).length > EMAIL_MAXIMO) {
    return `O e-mail deve ter no máximo ${EMAIL_MAXIMO} caracteres.`;
  }

  if (!PADRAO_EMAIL.test(valor)) {
    return 'O e-mail informado é inválido.';
  }

  return null;
}

function validarTelefone(valor) {
  const texto = String(valor ?? '').trim();
  const digitos = somenteDigitos(texto);

  if (texto === '') {
    return 'O telefone é obrigatório.';
  }

  if (PADRAO_MASCARA_TELEFONE.test(texto)) {
    return 'O telefone deve conter apenas números, parênteses, espaços e hífen.';
  }

  if (digitos.length !== 10 && digitos.length !== 11) {
    return 'O telefone deve ter DDD e número, com 10 ou 11 dígitos.';
  }

  if (digitos.slice(0, 2).includes('0')) {
    return 'O DDD informado é inválido.';
  }

  if (digitos.length === 11 && digitos[2] !== '9') {
    return 'O celular deve começar com 9 depois do DDD.';
  }

  return null;
}

/**
 * Valor em dinheiro em texto com ponto decimal ("3500.50"), como o formulário
 * envia. Devolve { centavos, erro }, como Dinheiro::lerCentavos() do backend.
 * `rotulo` já vem com o artigo: "O salário", "O salário mínimo".
 */
export function lerCentavos(valor, rotulo = 'O salário') {
  const texto = String(valor ?? '').trim();
  const falha = (erro) => ({ centavos: 0, erro: `${rotulo} ${erro}` });

  if (texto === '') {
    return falha('é obrigatório.');
  }

  if (/^-\d/.test(texto)) {
    return falha('deve ser maior que zero.');
  }

  if (/^\d+\.\d{3,}$/.test(texto)) {
    return falha('deve ter no máximo duas casas decimais.');
  }

  const partes = /^(\d{1,12})(?:\.(\d{1,2}))?$/.exec(texto);

  if (!partes) {
    return falha('deve ser um número, como 3500.00.');
  }

  const centavos = Number(partes[1]) * 100 + Number((partes[2] ?? '0').padEnd(2, '0'));

  if (centavos <= 0) {
    return falha('deve ser maior que zero.');
  }

  if (centavos > SALARIO_MAXIMO_CENTAVOS) {
    return falha('deve ser de no máximo R$ 1.000.000,00.');
  }

  return { centavos, erro: null };
}

/** Departamento ou cargo escolhido no select: id inteiro positivo. */
function validarVinculo(valor, obrigatorio, invalido) {
  const texto = String(valor ?? '').trim();

  if (texto === '') {
    return obrigatorio;
  }

  return /^\d{1,9}$/.test(texto) && Number(texto) > 0 ? null : invalido;
}

/** Mesma frase de Cargo::mensagemDeFaixa() no backend. */
export function mensagemDeFaixa(cargo) {
  return `Para o cargo ${cargo.nome}, o salário deve estar entre `
    + `${formatarReais(Math.round(cargo.salario_minimo * 100))} e ${formatarReais(Math.round(cargo.salario_maximo * 100))}.`;
}

function validarSituacao(valor) {
  if (valor === 'desligado') {
    return 'Para desligar um funcionário, use o desligamento, que registra a data.';
  }

  if (valor !== 'ativo' && valor !== 'afastado') {
    return 'A situação deve ser "ativo" ou "afastado".';
  }

  return null;
}

/**
 * Valida o formulário no navegador.
 * Devolve um objeto { campo: mensagem } — o mesmo formato usado pela API.
 * `hoje` (AAAA-MM-DD) entra por parâmetro para os testes não dependerem do relógio.
 * `cargos` (os da API, com salario_minimo/salario_maximo em reais) permite
 * conferir a faixa salarial antes de enviar; sem eles, só a API confere.
 */
export function validarFuncionario(dados, hoje = hojeIso(), cargos = []) {
  const nascimento = String(dados.data_nascimento ?? '').trim();
  const admissao = String(dados.data_admissao ?? '').trim();
  const situacao = String(dados.situacao ?? '').trim() || 'ativo';
  const salario = lerCentavos(dados.salario, 'O salário');

  const validacoes = {
    nome: validarNome(normalizar(dados.nome)),
    cpf: validarCpf(dados.cpf),
    rg: validarRg(normalizar(dados.rg)),
    data_nascimento: validarNascimento(nascimento, hoje),
    email: validarEmail(String(dados.email ?? '').trim().toLowerCase()),
    telefone: validarTelefone(dados.telefone),
    departamento_id: validarVinculo(dados.departamento_id, 'Selecione o departamento.', 'O departamento informado é inválido.'),
    cargo_id: validarVinculo(dados.cargo_id, 'Selecione o cargo.', 'O cargo informado é inválido.'),
    salario: salario.erro,
    data_admissao: validarData(admissao, 'A data de admissão', hoje),
    situacao: validarSituacao(situacao),
  };

  if (validacoes.data_nascimento === null && validacoes.data_admissao === null
    && anosEntre(nascimento, admissao) < IDADE_MINIMA) {
    validacoes.data_nascimento = `O funcionário deve ter pelo menos ${IDADE_MINIMA} anos na data de admissão.`;
  }

  const cargo = cargos.find((item) => String(item.id) === String(dados.cargo_id ?? '').trim());

  if (cargo && validacoes.salario === null) {
    const minimo = Math.round(cargo.salario_minimo * 100);
    const maximo = Math.round(cargo.salario_maximo * 100);

    if (salario.centavos < minimo || salario.centavos > maximo) {
      validacoes.salario = mensagemDeFaixa(cargo);
    }
  }

  return Object.fromEntries(Object.entries(validacoes).filter(([, mensagem]) => mensagem !== null));
}

/** Data do desligamento: obrigatória, até hoje e não antes da admissão. */
export function validarDesligamento(data, dataAdmissao, hoje = hojeIso()) {
  const valor = String(data ?? '').trim();
  const erro = validarData(valor, 'A data de desligamento', hoje);

  if (erro !== null) {
    return { data_desligamento: erro };
  }

  if (valor < dataAdmissao) {
    return {
      data_desligamento: `A data de desligamento não pode ser anterior à admissão (${formatarData(dataAdmissao)}).`,
    };
  }

  return {};
}

function texto(valor) {
  return typeof valor === 'string' ? normalizar(valor) : '';
}

function validarNomeDeCadastro(nome, rotulo) {
  if (nome === '') {
    return `${rotulo} é obrigatório.`;
  }

  if (tamanho(nome) < CADASTRO_NOME_MINIMO || tamanho(nome) > CADASTRO_NOME_MAXIMO) {
    return `${rotulo} deve ter entre ${CADASTRO_NOME_MINIMO} e ${CADASTRO_NOME_MAXIMO} caracteres.`;
  }

  if (!PADRAO_NOME_CADASTRO.test(nome)) {
    return `${rotulo} contém caracteres inválidos.`;
  }

  return null;
}

function semNulos(validacoes) {
  return Object.fromEntries(Object.entries(validacoes).filter(([, mensagem]) => mensagem !== null));
}

/** Departamento: nome de 2 a 80 caracteres e descrição opcional de até 255. */
export function validarDepartamento(dados) {
  return semNulos({
    nome: validarNomeDeCadastro(texto(dados.nome), 'O nome do departamento'),
    descricao: tamanho(texto(dados.descricao)) > DESCRICAO_MAXIMO
      ? `A descrição deve ter no máximo ${DESCRICAO_MAXIMO} caracteres.`
      : null,
  });
}

/** Cargo: nome e faixa salarial, com o máximo não menor que o mínimo. */
export function validarCargo(dados) {
  const minimo = lerCentavos(dados.salario_minimo, 'O salário mínimo');
  const maximo = lerCentavos(dados.salario_maximo, 'O salário máximo');
  let erroMaximo = maximo.erro;

  if (minimo.erro === null && maximo.erro === null && maximo.centavos < minimo.centavos) {
    erroMaximo = 'O salário máximo não pode ser menor que o mínimo.';
  }

  return semNulos({
    nome: validarNomeDeCadastro(texto(dados.nome), 'O nome do cargo'),
    salario_minimo: minimo.erro,
    salario_maximo: erroMaximo,
  });
}

/** Dias de um período com as duas pontas incluídas (01/07 a 10/07 = 10). */
export function diasEntre(inicio, fim) {
  if (!dataValida(inicio) || !dataValida(fim)) {
    return 0;
  }

  const [a, b] = [inicio, fim].map((iso) => {
    const [ano, mes, dia] = iso.split('-').map(Number);

    return Date.UTC(ano, mes - 1, dia);
  });

  return Math.round((b - a) / 86_400_000) + 1;
}

/** Hoje + 1 ano, como o "+1 year" do PHP (29/02 vira 01/03). */
export function umAnoDepois(hoje) {
  const [ano, mes, dia] = hoje.split('-').map(Number);
  const data = new Date(Date.UTC(ano + 1, mes - 1, dia));

  return data.toISOString().slice(0, 10);
}

function validarDataDeAusencia(valor, rotulo) {
  if (valor === '') {
    return `${rotulo} é obrigatória.`;
  }

  return dataValida(valor) ? null : `${rotulo} é inválida. Use o formato AAAA-MM-DD.`;
}

/**
 * Férias ou afastamento: mesmas regras de AusenciaValidator.php. Com
 * `dataAdmissao`, confere também que não começa antes dela, como o serviço.
 * A sobreposição com outra ausência só a API confere.
 */
export function validarAusencia(dados, hoje = hojeIso(), dataAdmissao = '') {
  const tipo = normalizar(dados.tipo);
  const inicio = normalizar(dados.data_inicio);
  const fim = normalizar(dados.data_fim);
  const observacao = normalizar(dados.observacao);

  const erros = {
    tipo: null,
    data_inicio: validarDataDeAusencia(inicio, 'A data de início'),
    data_fim: validarDataDeAusencia(fim, 'A data de fim'),
    observacao: tamanho(observacao) > OBSERVACAO_MAXIMO
      ? `A observação deve ter no máximo ${OBSERVACAO_MAXIMO} caracteres.`
      : null,
  };

  if (tipo === '') {
    erros.tipo = 'Selecione o tipo de ausência.';
  } else if (!TIPOS_AUSENCIA.includes(tipo)) {
    erros.tipo = `O tipo deve ser "${TIPOS_AUSENCIA.join('", "')}".`;
  }

  if (erros.data_inicio === null && inicio > umAnoDepois(hoje)) {
    erros.data_inicio = 'A data de início pode ser de no máximo um ano a partir de hoje.';
  }

  if (erros.data_inicio === null && erros.data_fim === null) {
    const dias = diasEntre(inicio, fim);

    if (dias < 1) {
      erros.data_fim = 'A data de fim não pode ser anterior à data de início.';
    } else if (tipo === 'ferias' && dias > FERIAS_MAXIMO_DIAS) {
      erros.data_fim = `As férias podem ter no máximo ${FERIAS_MAXIMO_DIAS} dias por período (este tem ${dias}).`;
    } else if (TIPOS_AUSENCIA.includes(tipo) && tipo !== 'ferias' && dias > AFASTAMENTO_MAXIMO_DIAS) {
      erros.data_fim = `Um afastamento pode ter no máximo ${AFASTAMENTO_MAXIMO_DIAS} dias por registro (este tem ${dias}).`;
    }
  }

  if (erros.data_inicio === null && dataAdmissao !== '' && inicio < dataAdmissao) {
    erros.data_inicio = `A ausência não pode começar antes da admissão (${formatarData(dataAdmissao)}).`;
  }

  return semNulos(erros);
}

const SENHA_MINIMA = 8;
const SENHA_MAXIMO_BYTES = 72;
const PERFIS = ['rh', 'gestor', 'funcionario'];

/**
 * Regra de senha de backend/src/Domain/Senha.php: 8 caracteres ou mais, até
 * 72 bytes (limite do bcrypt) e com letras e números. `rotulo` leva o artigo.
 */
export function erroDeSenha(senha, rotulo = 'A senha') {
  const valor = String(senha ?? '');

  if (valor === '') {
    return `${rotulo} é obrigatória.`;
  }

  if ([...valor].length < SENHA_MINIMA) {
    return `${rotulo} deve ter pelo menos ${SENHA_MINIMA} caracteres.`;
  }

  if (new TextEncoder().encode(valor).length > SENHA_MAXIMO_BYTES) {
    return `${rotulo} deve ter no máximo ${SENHA_MAXIMO_BYTES} bytes.`;
  }

  if (!/\p{L}/u.test(valor) || !/\d/.test(valor)) {
    return `${rotulo} deve ter letras e números.`;
  }

  return null;
}

/** Login: só confere se os dois campos vieram; a API diz se estão certos. */
export function validarLogin({ email = '', senha = '' } = {}) {
  return semNulos({
    email: String(email).trim() === '' ? 'Informe o e-mail.' : null,
    senha: String(senha) === '' ? 'Informe a senha.' : null,
  });
}

/** Troca da própria senha, com a confirmação (que só existe no navegador). */
export function validarTrocaDeSenha({ senha_atual: atual = '', nova_senha: nova = '', confirmacao = '' } = {}) {
  let erroNova = erroDeSenha(nova, 'A nova senha');

  if (erroNova === null && nova === atual) {
    erroNova = 'A nova senha deve ser diferente da atual.';
  }

  return semNulos({
    senha_atual: String(atual) === '' ? 'Informe a senha atual.' : null,
    nova_senha: erroNova,
    confirmacao: erroNova === null && confirmacao !== nova ? 'A confirmação não confere com a nova senha.' : null,
  });
}

/**
 * Acesso ao sistema (tela Usuários). Na edição, senha vazia mantém a atual.
 * Gestor e funcionário precisam de um funcionário ligado; RH é opcional.
 */
export function validarUsuario(dados, { editando = false } = {}) {
  const email = String(dados.email ?? '').trim().toLowerCase();
  const perfil = String(dados.perfil ?? '');
  const senha = String(dados.senha ?? '');
  let erroEmail = null;

  if (email === '') {
    erroEmail = 'O e-mail é obrigatório.';
  } else if (new TextEncoder().encode(email).length > EMAIL_MAXIMO || !PADRAO_EMAIL.test(email)) {
    erroEmail = 'O e-mail informado é inválido.';
  }

  let erroPerfil = null;

  if (perfil === '') {
    erroPerfil = 'Selecione o perfil.';
  } else if (!PERFIS.includes(perfil)) {
    erroPerfil = 'O perfil deve ser "rh", "gestor" ou "funcionario".';
  }

  const semFuncionario = dados.funcionario_id === null || dados.funcionario_id === undefined || dados.funcionario_id === '';

  return semNulos({
    email: erroEmail,
    perfil: erroPerfil,
    funcionario_id: semFuncionario && (perfil === 'gestor' || perfil === 'funcionario')
      ? 'Selecione o funcionário ligado a este acesso.'
      : null,
    senha: editando && senha === '' ? null : erroDeSenha(senha),
  });
}
