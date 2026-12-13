import { somenteDigitos } from './cpf.js';

/**
 * Formatação para exibição: telefone, datas, dinheiro e situação.
 * Funções puras, testadas no Node sem DOM.
 */

/** "31987654321" → "(31) 98765-4321"; "1134567890" → "(11) 3456-7890". */
export function formatarTelefone(valor) {
  const digitos = somenteDigitos(valor).slice(0, 11);

  if (digitos.length <= 2) {
    return digitos.length === 0 ? '' : `(${digitos}`;
  }

  const ddd = digitos.slice(0, 2);
  const numero = digitos.slice(2);

  if (numero.length <= 4) {
    return `(${ddd}) ${numero}`;
  }

  // Fixo tem 8 dígitos (4 + 4); celular tem 9 (5 + 4).
  const corte = numero.length === 9 ? 5 : 4;

  return `(${ddd}) ${numero.slice(0, corte)}-${numero.slice(corte)}`;
}

/** "2020-01-15" → "15/01/2020". Valor fora do padrão volta como veio. */
export function formatarData(iso) {
  const partes = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(iso ?? ''));

  return partes ? `${partes[3]}/${partes[2]}/${partes[1]}` : String(iso ?? '');
}

const MOEDA = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });

/** 4500.5 → "R$ 4.500,50" (com o espaço especial que o Intl usa). */
export function formatarMoeda(valor) {
  return MOEDA.format(Number(valor));
}

/**
 * 450050 centavos → "R$ 4.500,50", com espaço comum: o mesmo texto que o
 * backend (Dinheiro::formatar) usa nas mensagens, para as duas baterem.
 */
export function formatarReais(centavos) {
  const inteiro = Math.trunc(Number(centavos) / 100);
  const resto = String(Math.abs(Number(centavos) % 100)).padStart(2, '0');

  return `R$ ${String(inteiro).replace(/\B(?=(\d{3})+(?!\d))/g, '.')},${resto}`;
}

/** Cargo da API (faixa em reais) → "R$ 3.000,00 a R$ 6.000,00". */
export function textoDaFaixa(cargo) {
  return `${formatarReais(Math.round(cargo.salario_minimo * 100))} a ${formatarReais(Math.round(cargo.salario_maximo * 100))}`;
}

/**
 * Salário digitado como no Brasil ("4.500,50") ou como na API ("4500.50")
 * vira o formato da API. Com vírgula, o ponto é separador de milhar.
 */
export function salarioParaApi(texto) {
  const valor = String(texto ?? '').trim().replace(/^R\$\s*/, '');

  if (valor.includes(',')) {
    return valor.replace(/\./g, '').replace(',', '.');
  }

  return valor;
}

/** 4500.5 → "4500,50", para preencher o campo na edição. */
export function salarioParaCampo(valor) {
  return Number(valor).toFixed(2).replace('.', ',');
}

const ROTULOS_SITUACAO = {
  ativo: 'Ativo',
  afastado: 'Afastado',
  desligado: 'Desligado',
};

export function rotuloSituacao(situacao) {
  return ROTULOS_SITUACAO[situacao] ?? situacao;
}

/** Data de hoje no fuso do navegador, no formato AAAA-MM-DD. */
export function hojeIso(agora = new Date()) {
  const mes = String(agora.getMonth() + 1).padStart(2, '0');
  const dia = String(agora.getDate()).padStart(2, '0');

  return `${agora.getFullYear()}-${mes}-${dia}`;
}

const ROTULOS_TIPO_AUSENCIA = {
  ferias: 'Férias',
  licenca_medica: 'Licença médica',
  licenca_maternidade: 'Licença-maternidade',
  licenca_paternidade: 'Licença-paternidade',
  outro: 'Outro afastamento',
};

/** Tipos na ordem em que aparecem nos selects. */
export const TIPOS_AUSENCIA = Object.keys(ROTULOS_TIPO_AUSENCIA);

export function rotuloTipoAusencia(tipo) {
  return ROTULOS_TIPO_AUSENCIA[tipo] ?? tipo;
}

const ROTULOS_SITUACAO_AUSENCIA = {
  agendada: 'Agendada',
  em_andamento: 'Em andamento',
  concluida: 'Concluída',
};

export function rotuloSituacaoAusencia(situacao) {
  return ROTULOS_SITUACAO_AUSENCIA[situacao] ?? situacao;
}

/** "2025-07-01", "2025-07-10" → "01/07/2025 a 10/07/2025". */
export function formatarPeriodo(inicio, fim) {
  return `${formatarData(inicio)} a ${formatarData(fim)}`;
}

/** "De férias até 10/07/2025", para a linha do funcionário. */
export function textoDaAusenciaAtual(ausencia) {
  const ate = formatarData(ausencia.data_fim);

  return ausencia.tipo === 'ferias' ? `De férias até ${ate}` : `${rotuloTipoAusencia(ausencia.tipo)} até ${ate}`;
}
