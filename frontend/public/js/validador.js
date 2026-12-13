import { cpfValido, somenteDigitos } from './cpf.js';

const NOME_MINIMO = 3;
const NOME_MAXIMO = 120;
const RG_MINIMO = 4;
const RG_MAXIMO = 20;
// Mesmo padrão do backend: palavras de letras separadas por um único espaço,
// hífen ou apóstrofo; cada palavra pode terminar em ponto (abreviação).
const PADRAO_NOME = /^\p{L}[\p{L}\p{M}]*\.?(?:[ '-]\p{L}[\p{L}\p{M}]*\.?)*$/u;
const PADRAO_RG = /^[A-Za-z0-9./\- ]+$/;
const PADRAO_MASCARA_CPF = /[^0-9.\-\s]/;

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

function validarNome(valor, rotulo) {
  if (valor === '') {
    return `O ${rotulo} é obrigatório.`;
  }

  if (tamanho(valor) < NOME_MINIMO) {
    return `O ${rotulo} deve ter no mínimo ${NOME_MINIMO} caracteres.`;
  }

  if (tamanho(valor) > NOME_MAXIMO) {
    return `O ${rotulo} deve ter no máximo ${NOME_MAXIMO} caracteres.`;
  }

  if (!PADRAO_NOME.test(valor)) {
    return `O ${rotulo} contém caracteres inválidos.`;
  }

  return null;
}

function validarCpf(valor) {
  const texto = String(valor ?? '').trim();
  const digitos = somenteDigitos(texto);

  if (texto === '') {
    return 'O CPF é obrigatório.';
  }

  if (PADRAO_MASCARA_CPF.test(texto)) {
    return 'O CPF deve conter apenas números, pontos e hífen.';
  }

  if (digitos.length !== 11) {
    return 'O CPF deve conter 11 dígitos.';
  }

  if (!cpfValido(digitos)) {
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

/**
 * Valida o formulário no navegador.
 * Devolve um objeto { campo: mensagem } — o mesmo formato usado pela API.
 */
export function validarPessoa(dados) {
  const erros = {};
  const validacoes = {
    nome: validarNome(normalizar(dados.nome), 'nome'),
    cpf: validarCpf(dados.cpf),
    rg: validarRg(normalizar(dados.rg)),
    nome_genitora: validarNome(normalizar(dados.nome_genitora), 'nome da genitora'),
  };

  Object.entries(validacoes).forEach(([campo, mensagem]) => {
    if (mensagem !== null) {
      erros[campo] = mensagem;
    }
  });

  return erros;
}
