import { normalizar, validarPessoa } from '../../public/js/validador.js';
import { afirmarIgual } from '../assertivas.js';

function dadosValidos(troca = {}) {
  return {
    nome: 'Maria da Silva',
    cpf: '111.444.777-35',
    rg: 'MG-1234',
    nome_genitora: 'Ana Lima',
    ...troca,
  };
}

/**
 * Validação do formulário: mesmas regras e mesmas mensagens do backend.
 * Se as duas camadas divergirem, o usuário vê o erro só depois do POST.
 */
export function testeValidacao() {
  let casos = 0;

  afirmarIgual({}, validarPessoa(dadosValidos()), 'aceita os quatro campos válidos');
  casos += 1;
  afirmarIgual({}, validarPessoa(dadosValidos({
    nome: '  Maria   da   Silva  ',
    nome_genitora: ' Ana\tLima ',
  })), 'colapsa espaços repetidos nos nomes');
  casos += 1;

  const recusas = [
    ['nome vazio', { nome: '' }, 'nome', 'O nome é obrigatório.'],
    ['nome curto', { nome: 'Jo' }, 'nome', 'O nome deve ter no mínimo 3 caracteres.'],
    ['nome com número', { nome: 'Maria 2' }, 'nome', 'O nome contém caracteres inválidos.'],
    ['nome longo demais', { nome: 'a'.repeat(121) }, 'nome', 'O nome deve ter no máximo 120 caracteres.'],
    ['cpf vazio', { cpf: '' }, 'cpf', 'O CPF é obrigatório.'],
    ['cpf curto', { cpf: '123' }, 'cpf', 'O CPF deve conter 11 dígitos.'],
    ['cpf com verificador errado', { cpf: '111.444.777-36' }, 'cpf', 'O CPF informado é inválido.'],
    ['rg vazio', { rg: '' }, 'rg', 'O RG é obrigatório.'],
    ['rg curto', { rg: '123' }, 'rg', 'O RG deve ter entre 4 e 20 caracteres.'],
    ['rg com símbolo', { rg: 'MG@1234' }, 'rg', 'O RG contém caracteres inválidos.'],
    ['genitora vazia', { nome_genitora: '' }, 'nome_genitora', 'O nome da genitora é obrigatório.'],
    ['genitora curta', { nome_genitora: 'Al' }, 'nome_genitora', 'O nome da genitora deve ter no mínimo 3 caracteres.'],
  ];

  recusas.forEach(([descricao, troca, campo, mensagem]) => {
    afirmarIgual({ [campo]: mensagem }, validarPessoa(dadosValidos(troca)), `recusa ${descricao}`);
    casos += 1;
  });

  // Defeito 1: acento decomposto (NFD), comum no macOS e em texto colado.
  afirmarIgual({}, validarPessoa(dadosValidos({ nome: 'Jose\u0301 da Silva' })), 'aceita nome com acento decomposto (NFD)');
  casos += 1;
  afirmarIgual('José da Silva', normalizar('  Jose\u0301   da Silva '), 'normalizar compõe o acento (NFC) e colapsa espaços');
  casos += 1;
  afirmarIgual(
    { nome: 'O nome deve ter no mínimo 3 caracteres.' },
    validarPessoa(dadosValidos({ nome: 'Jo\u0301' })),
    'acento combinante não conta como caractere extra',
  );
  casos += 1;
  // Defeito 6: emoji ocupa 2 unidades UTF-16 mas é um caractere só, então
  // "12😀" tem 3 caracteres (como no mb_strlen do PHP), não 4.
  afirmarIgual(
    { rg: 'O RG deve ter entre 4 e 20 caracteres.' },
    validarPessoa(dadosValidos({ rg: '12\u{1F600}' })),
    'tamanho conta caracteres, não unidades UTF-16',
  );
  casos += 1;

  ["D'Ávila Souza", 'Ana-Clara Reis', 'J. R. Tolkien', 'Maria Antônia Júnior'].forEach((nome) => {
    afirmarIgual({}, validarPessoa(dadosValidos({ nome })), `aceita o nome "${nome}"`);
    casos += 1;
  });

  const novasRecusas = [
    ['nome só com pontuação', { nome: 'Ana ---...' }, 'nome', 'O nome contém caracteres inválidos.'],
    ['nome com hífen sobrando', { nome: 'Ana- Maria' }, 'nome', 'O nome contém caracteres inválidos.'],
    ['rg sem números', { rg: '....' }, 'rg', 'O RG deve conter números.'],
    ['rg só com letras', { rg: 'ABCDE' }, 'rg', 'O RG deve conter números.'],
    ['cpf com letras', { cpf: 'abc111.444.777-35' }, 'cpf', 'O CPF deve conter apenas números, pontos e hífen.'],
    ['cpf com barra', { cpf: '111/444/777-35' }, 'cpf', 'O CPF deve conter apenas números, pontos e hífen.'],
    ['cpf só com máscara', { cpf: '...-' }, 'cpf', 'O CPF deve conter 11 dígitos.'],
  ];

  novasRecusas.forEach(([descricao, troca, campo, mensagem]) => {
    afirmarIgual({ [campo]: mensagem }, validarPessoa(dadosValidos(troca)), `recusa ${descricao}`);
    casos += 1;
  });

  const tudoErrado = validarPessoa({ nome: '', cpf: '', rg: '', nome_genitora: '' });

  afirmarIgual(
    ['nome', 'cpf', 'rg', 'nome_genitora'],
    Object.keys(tudoErrado),
    'devolve um erro por campo, todos os quatro',
  );
  casos += 1;

  return casos;
}
