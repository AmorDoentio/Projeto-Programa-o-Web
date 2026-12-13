import { cpfValido, somenteDigitos } from './cpf.js';
import { formatarData, hojeIso } from './formatos.js';

/**
 * Validação no navegador: as mesmas regras e as mesmas mensagens de
 * backend/src/Domain/FuncionarioValidator.php. Serve para dar retorno rápido;
 * a fonte da verdade continua sendo a API.
 */

const NOME_MINIMO = 3;
const NOME_MAXIMO = 120;
const RG_MINIMO = 4;
const RG_MAXIMO = 20;
const EMAIL_MAXIMO = 254;
const IDADE_MINIMA = 14;
const SALARIO_MAXIMO_CENTAVOS = 100_000_000;
const NASCIMENTO_MINIMO = '1900-01-01';

// Mesmo padrão do backend: palavras de letras separadas por um único espaço,
// hífen ou apóstrofo; cada palavra pode terminar em ponto (abreviação).
const PADRAO_NOME = /^\p{L}[\p{L}\p{M}]*\.?(?:[ '-]\p{L}[\p{L}\p{M}]*\.?)*$/u;
const PADRAO_RG = /^[A-Za-z0-9./\- ]+$/;
const PADRAO_MASCARA_CPF = /[^0-9.\-\s]/;
const PADRAO_MASCARA_TELEFONE = /[^0-9()\-\s]/;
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

/** Salário em texto com ponto decimal ("3500.50"), como o formulário envia. */
function validarSalario(valor) {
  const texto = String(valor ?? '').trim();

  if (texto === '') {
    return 'O salário é obrigatório.';
  }

  if (/^-\d/.test(texto)) {
    return 'O salário deve ser maior que zero.';
  }

  if (/^\d+\.\d{3,}$/.test(texto)) {
    return 'O salário deve ter no máximo duas casas decimais.';
  }

  const partes = /^(\d{1,12})(?:\.(\d{1,2}))?$/.exec(texto);

  if (!partes) {
    return 'O salário deve ser um número, como 3500.00.';
  }

  const centavos = Number(partes[1]) * 100 + Number((partes[2] ?? '0').padEnd(2, '0'));

  if (centavos <= 0) {
    return 'O salário deve ser maior que zero.';
  }

  if (centavos > SALARIO_MAXIMO_CENTAVOS) {
    return 'O salário deve ser de no máximo R$ 1.000.000,00.';
  }

  return null;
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
 */
export function validarFuncionario(dados, hoje = hojeIso()) {
  const nascimento = String(dados.data_nascimento ?? '').trim();
  const admissao = String(dados.data_admissao ?? '').trim();
  const situacao = String(dados.situacao ?? '').trim() || 'ativo';

  const validacoes = {
    nome: validarNome(normalizar(dados.nome)),
    cpf: validarCpf(dados.cpf),
    rg: validarRg(normalizar(dados.rg)),
    data_nascimento: validarNascimento(nascimento, hoje),
    email: validarEmail(String(dados.email ?? '').trim().toLowerCase()),
    telefone: validarTelefone(dados.telefone),
    salario: validarSalario(dados.salario),
    data_admissao: validarData(admissao, 'A data de admissão', hoje),
    situacao: validarSituacao(situacao),
  };

  if (validacoes.data_nascimento === null && validacoes.data_admissao === null
    && anosEntre(nascimento, admissao) < IDADE_MINIMA) {
    validacoes.data_nascimento = `O funcionário deve ter pelo menos ${IDADE_MINIMA} anos na data de admissão.`;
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
