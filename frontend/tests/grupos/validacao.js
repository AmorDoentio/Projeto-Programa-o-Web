import {
  anosEntre, dataValida, normalizar, validarDesligamento, validarFuncionario,
} from '../../public/js/validador.js';
import { afirmarIgual } from '../assertivas.js';

/** "Hoje" fixo, o mesmo da suíte do backend (tests/grupos/validacao.php). */
const HOJE = '2025-06-15';

function dadosValidos(troca = {}) {
  return {
    nome: 'Maria da Silva',
    cpf: '111.444.777-35',
    rg: 'MG-1234',
    data_nascimento: '1990-05-10',
    email: 'maria@empresa.com.br',
    telefone: '(31) 98765-4321',
    departamento_id: '1',
    cargo_id: '1',
    salario: '4500.50',
    data_admissao: '2020-01-15',
    situacao: 'ativo',
    ...troca,
  };
}

function validar(troca) {
  return validarFuncionario(dadosValidos(troca), HOJE);
}

/**
 * Validação do formulário: mesmas regras e mesmas mensagens do backend.
 * Se as duas camadas divergirem, o usuário vê o erro só depois do POST.
 * Os casos são os mesmos de backend/tests/grupos/validacao.php.
 */
export function testeValidacao() {
  let casos = 0;

  afirmarIgual({}, validar({}), 'aceita um cadastro completo e válido');
  casos += 1;
  afirmarIgual({}, validar({ nome: '  Maria   da   Silva  ', email: ' Maria@Empresa.COM.br ' }), 'tolera espaços e e-mail em maiúsculas');
  casos += 1;
  afirmarIgual({}, validar({ situacao: '' }), 'situação vazia vale "ativo", como no backend');
  casos += 1;

  const recusas = [
    ['nome vazio', { nome: '' }, 'nome', 'O nome é obrigatório.'],
    ['nome curto', { nome: 'Jo' }, 'nome', 'O nome deve ter no mínimo 3 caracteres.'],
    ['nome com número', { nome: 'Maria 2' }, 'nome', 'O nome contém caracteres inválidos.'],
    ['nome longo demais', { nome: 'a'.repeat(121) }, 'nome', 'O nome deve ter no máximo 120 caracteres.'],
    ['nome só com pontuação', { nome: 'Ana ---...' }, 'nome', 'O nome contém caracteres inválidos.'],
    ['nome com hífen sobrando', { nome: 'Ana- Maria' }, 'nome', 'O nome contém caracteres inválidos.'],
    ['cpf vazio', { cpf: '' }, 'cpf', 'O CPF é obrigatório.'],
    ['cpf curto', { cpf: '123' }, 'cpf', 'O CPF deve conter 11 dígitos.'],
    ['cpf com verificador errado', { cpf: '111.444.777-36' }, 'cpf', 'O CPF informado é inválido.'],
    ['cpf com letras', { cpf: 'abc111.444.777-35' }, 'cpf', 'O CPF deve conter apenas números, pontos e hífen.'],
    ['cpf só com máscara', { cpf: '...-' }, 'cpf', 'O CPF deve conter 11 dígitos.'],
    ['rg vazio', { rg: '' }, 'rg', 'O RG é obrigatório.'],
    ['rg curto', { rg: '123' }, 'rg', 'O RG deve ter entre 4 e 20 caracteres.'],
    ['rg com símbolo', { rg: 'MG@1234' }, 'rg', 'O RG contém caracteres inválidos.'],
    ['rg sem números', { rg: '....' }, 'rg', 'O RG deve conter números.'],

    ['nascimento vazio', { data_nascimento: '' }, 'data_nascimento', 'A data de nascimento é obrigatória.'],
    ['nascimento em formato brasileiro', { data_nascimento: '10/05/1990' }, 'data_nascimento', 'A data de nascimento é inválida. Use o formato AAAA-MM-DD.'],
    ['nascimento em 30 de fevereiro', { data_nascimento: '1990-02-30' }, 'data_nascimento', 'A data de nascimento é inválida. Use o formato AAAA-MM-DD.'],
    ['nascimento no futuro', { data_nascimento: '2025-06-16' }, 'data_nascimento', 'A data de nascimento não pode estar no futuro.'],
    ['nascimento antes de 1900', { data_nascimento: '1899-12-31' }, 'data_nascimento', 'A data de nascimento deve ser posterior a 01/01/1900.'],
    ['menor de 14 anos na admissão', { data_nascimento: '2006-01-16', data_admissao: '2020-01-15' }, 'data_nascimento', 'O funcionário deve ter pelo menos 14 anos na data de admissão.'],

    ['e-mail vazio', { email: '' }, 'email', 'O e-mail é obrigatório.'],
    ['e-mail sem arroba', { email: 'maria.empresa.com' }, 'email', 'O e-mail informado é inválido.'],
    ['e-mail sem domínio com ponto', { email: 'maria@empresa' }, 'email', 'O e-mail informado é inválido.'],
    ['e-mail com espaço', { email: 'maria silva@empresa.com' }, 'email', 'O e-mail informado é inválido.'],
    ['e-mail longo demais', { email: `${'a'.repeat(250)}@x.com` }, 'email', 'O e-mail deve ter no máximo 254 caracteres.'],

    ['telefone vazio', { telefone: '' }, 'telefone', 'O telefone é obrigatório.'],
    ['telefone com +55', { telefone: '+55 31 98765-4321' }, 'telefone', 'O telefone deve conter apenas números, parênteses, espaços e hífen.'],
    ['telefone com letras', { telefone: '31 9876-ABCD' }, 'telefone', 'O telefone deve conter apenas números, parênteses, espaços e hífen.'],
    ['telefone sem DDD', { telefone: '98765-4321' }, 'telefone', 'O telefone deve ter DDD e número, com 10 ou 11 dígitos.'],
    ['telefone com DDD 01', { telefone: '(01) 3456-7890' }, 'telefone', 'O DDD informado é inválido.'],
    ['celular sem o 9', { telefone: '(31) 88765-4321' }, 'telefone', 'O celular deve começar com 9 depois do DDD.'],

    ['salário vazio', { salario: '' }, 'salario', 'O salário é obrigatório.'],
    ['salário zero', { salario: '0' }, 'salario', 'O salário deve ser maior que zero.'],
    ['salário negativo', { salario: '-100' }, 'salario', 'O salário deve ser maior que zero.'],
    ['salário com três casas', { salario: '100.123' }, 'salario', 'O salário deve ter no máximo duas casas decimais.'],
    ['salário com vírgula (sem conversão)', { salario: '3.500,00' }, 'salario', 'O salário deve ser um número, como 3500.00.'],
    ['salário com letras', { salario: 'R$ 3500' }, 'salario', 'O salário deve ser um número, como 3500.00.'],
    ['salário acima do teto', { salario: '1000000.01' }, 'salario', 'O salário deve ser de no máximo R$ 1.000.000,00.'],

    ['admissão vazia', { data_admissao: '' }, 'data_admissao', 'A data de admissão é obrigatória.'],
    ['admissão inválida', { data_admissao: '2020-13-01' }, 'data_admissao', 'A data de admissão é inválida. Use o formato AAAA-MM-DD.'],
    ['admissão no futuro', { data_admissao: '2025-06-16' }, 'data_admissao', 'A data de admissão não pode estar no futuro.'],

    ['situação desligado', { situacao: 'desligado' }, 'situacao', 'Para desligar um funcionário, use o desligamento, que registra a data.'],
    ['situação desconhecida', { situacao: 'férias' }, 'situacao', 'A situação deve ser "ativo" ou "afastado".'],
  ];

  recusas.forEach(([descricao, troca, campo, mensagem]) => {
    afirmarIgual({ [campo]: mensagem }, validar(troca), `recusa ${descricao}`);
    casos += 1;
  });

  const aceitos = [
    ['nascimento em 29/02 de ano bissexto', { data_nascimento: '2000-02-29', data_admissao: '2024-03-01' }],
    ['admissão hoje', { data_admissao: '2025-06-15' }],
    ['14 anos completos no dia da admissão', { data_nascimento: '2006-01-15', data_admissao: '2020-01-15' }],
    ['telefone fixo', { telefone: '(11) 3456-7890' }],
    ['telefone só com dígitos', { telefone: '11987654321' }],
    ['situação afastado', { situacao: 'afastado' }],
    ['e-mail com subdomínio e +', { email: 'maria.silva+rh@mail.empresa.com.br' }],
    ["nome com apóstrofo (D'Ávila)", { nome: "D'Ávila Souza" }],
    ['nome abreviado', { nome: 'J. R. Tolkien' }],
    ['salário com uma casa', { salario: '999.9' }],
    ['salário no teto exato', { salario: '1000000.00' }],
    // Defeito 1 da Fase 1: acento decomposto (NFD), comum no macOS e em texto colado.
    ['nome com acento decomposto (NFD)', { nome: 'José da Silva' }],
  ];

  aceitos.forEach(([descricao, troca]) => {
    afirmarIgual({}, validar(troca), `aceita ${descricao}`);
    casos += 1;
  });

  afirmarIgual('José da Silva', normalizar('  José   da Silva '), 'normalizar compõe o acento (NFC) e colapsa espaços');
  casos += 1;
  afirmarIgual(
    { nome: 'O nome deve ter no mínimo 3 caracteres.' },
    validar({ nome: 'Jó' }),
    'acento combinante não conta como caractere extra',
  );
  casos += 1;
  // Defeito 6 da Fase 1: emoji ocupa 2 unidades UTF-16 mas é um caractere só.
  afirmarIgual(
    { rg: 'O RG deve ter entre 4 e 20 caracteres.' },
    validar({ rg: '12\u{1F600}' }),
    'tamanho conta caracteres, não unidades UTF-16',
  );
  casos += 1;

  afirmarIgual(
    ['nome', 'cpf', 'rg', 'data_nascimento', 'email', 'telefone', 'departamento_id', 'cargo_id', 'salario', 'data_admissao'],
    Object.keys(validarFuncionario({}, HOJE)),
    'formulário vazio devolve um erro por campo obrigatório, na ordem do backend',
  );
  casos += 1;

  afirmarIgual([true, false, false], [dataValida('2024-02-29'), dataValida('2023-02-29'), dataValida('2024-2-3')], 'dataValida recusa dia inexistente e formato curto');
  casos += 1;
  afirmarIgual([13, 14], [anosEntre('2006-01-16', '2020-01-15'), anosEntre('2006-01-15', '2020-01-15')], 'anosEntre conta o aniversário no próprio dia');
  casos += 1;

  // Desligamento.
  afirmarIgual({}, validarDesligamento('2025-06-15', '2020-01-15', HOJE), 'aceita desligamento hoje');
  casos += 1;
  afirmarIgual({}, validarDesligamento('2020-01-15', '2020-01-15', HOJE), 'aceita desligamento no dia da admissão');
  casos += 1;

  const desligamentos = [
    ['sem data', '', 'A data de desligamento é obrigatória.'],
    ['data inválida', '2025-02-29', 'A data de desligamento é inválida. Use o formato AAAA-MM-DD.'],
    ['no futuro', '2025-06-16', 'A data de desligamento não pode estar no futuro.'],
    ['antes da admissão', '2020-01-14', 'A data de desligamento não pode ser anterior à admissão (15/01/2020).'],
  ];
  desligamentos.forEach(([descricao, data, mensagem]) => {
    afirmarIgual({ data_desligamento: mensagem }, validarDesligamento(data, '2020-01-15', HOJE), `recusa desligamento ${descricao}`);
    casos += 1;
  });

  return casos;
}
