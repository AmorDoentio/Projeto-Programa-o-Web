import {
  formatarData, formatarMoeda, formatarTelefone, hojeIso, rotuloSituacao, salarioParaApi, salarioParaCampo,
} from '../../public/js/formatos.js';
import { afirmarIgual } from '../assertivas.js';

/** Formatação de exibição e conversão do salário digitado. */
export function testeFormatos() {
  let casos = 0;

  const telefones = [
    ['31987654321', '(31) 98765-4321', 'celular'],
    ['1134567890', '(11) 3456-7890', 'fixo'],
    ['31', '(31', 'só o DDD'],
    ['319876', '(31) 9876', 'número pela metade'],
    ['', '', 'vazio'],
    ['3198765432199', '(31) 98765-4321', 'dígitos a mais são descartados'],
  ];
  telefones.forEach(([entrada, saida, descricao]) => {
    afirmarIgual(saida, formatarTelefone(entrada), `telefone ${descricao}`);
    casos += 1;
  });

  afirmarIgual('15/01/2020', formatarData('2020-01-15'), 'data ISO vira dd/mm/aaaa');
  casos += 1;
  afirmarIgual('R$ 4.500,50', formatarMoeda(4500.5), 'salário em reais com milhar e centavos');
  casos += 1;

  const salarios = [
    ['4.500,50', '4500.50'],
    ['4500,5', '4500.5'],
    ['4500.50', '4500.50'],
    ['R$ 1.412,00', '1412.00'],
    ['  3500 ', '3500'],
  ];
  salarios.forEach(([digitado, enviado]) => {
    afirmarIgual(enviado, salarioParaApi(digitado), `salário digitado "${digitado}" vai como "${enviado}"`);
    casos += 1;
  });
  afirmarIgual('4500,50', salarioParaCampo(4500.5), 'na edição, o salário volta com vírgula e centavos');
  casos += 1;

  afirmarIgual('Afastado', rotuloSituacao('afastado'), 'rótulo da situação');
  casos += 1;
  afirmarIgual('2025-03-07', hojeIso(new Date(2025, 2, 7, 23, 59)), 'hoje no fuso local, com zeros à esquerda');
  casos += 1;

  return casos;
}
