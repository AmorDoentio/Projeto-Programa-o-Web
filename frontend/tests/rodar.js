import { testeAcesso } from './grupos/acesso.js';
import { testeApi } from './grupos/api.js';
import { testeAusencias } from './grupos/ausencias.js';
import { testeCadastros } from './grupos/cadastros.js';
import { testeCpf } from './grupos/cpf.js';
import { testeFormatos } from './grupos/formatos.js';
import { testeFormulario } from './grupos/formulario.js';
import { testePainel } from './grupos/painel.js';
import { testeTabela } from './grupos/tabela.js';
import { testeValidacao } from './grupos/validacao.js';

/**
 * Suíte do frontend: módulos puros, sem DOM real e sem rede.
 *
 *   npm test                       (ou: node tests/rodar.js)
 *   bun tests/rodar.js             (navegador não envolvido)
 *   docker compose --profile testes run --rm frontend-testes
 *
 * Cada grupo devolve quantos casos rodou; o processo sai com código != 0
 * se algum grupo falhar.
 */

const testes = [
  ['cpf', testeCpf],
  ['validação', testeValidacao],
  ['formatos', testeFormatos],
  ['api', testeApi],
  ['formulário', testeFormulario],
  ['tabela', testeTabela],
  ['departamentos e cargos', testeCadastros],
  ['férias e afastamentos', testeAusencias],
  ['login e perfis', testeAcesso],
  ['painel', testePainel],
];

const inicio = performance.now();
let falhas = 0;
let casos = 0;

for (const [nome, funcao] of testes) {
  try {
    const quantos = await funcao();
    casos += quantos;
    console.log(`ok    ${nome} (${quantos} casos)`);
  } catch (erro) {
    falhas += 1;
    console.log(`FALHA ${nome}\n      ${String(erro.message).replaceAll('\n', '\n      ')}`);
  }
}

const duracao = (performance.now() - inicio).toFixed(1).replace('.', ',');

console.log(`\n${testes.length} grupos, ${casos} casos, ${falhas} falha(s) em ${duracao} ms`);

process.exit(falhas === 0 ? 0 : 1);
