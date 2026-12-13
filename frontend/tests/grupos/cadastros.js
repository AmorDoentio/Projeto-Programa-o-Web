import { criarCadastroApi, queryDaListagem } from '../../public/js/api.js';
import {
  lerCentavos, mensagemDeFaixa, validarCargo, validarDepartamento, validarFuncionario,
} from '../../public/js/validador.js';
import { formatarReais, textoDaFaixa } from '../../public/js/formatos.js';
import { celulasDeCargo, celulasDeDepartamento } from '../../public/js/ui/cadastro.js';
import { filtrando } from '../../public/js/ui/filtros.js';
import { telaDoHash } from '../../public/js/ui/navegacao.js';
import { afirmarIgual } from '../assertivas.js';

const HOJE = '2025-06-15';

/** Os mesmos cargos de backend/tests/grupos/servico.php. */
const CARGOS = [
  { id: 1, nome: 'Analista', salario_minimo: 3000, salario_maximo: 6000 },
  { id: 2, nome: 'Gerente', salario_minimo: 8000, salario_maximo: 15000 },
];

function funcionario(troca = {}) {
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

/**
 * Departamentos e cargos no navegador: validação (mesmas mensagens de
 * CadastroValidator.php), faixa salarial, cliente da API e textos das telas.
 */
export async function testeCadastros() {
  let casos = 0;
  const caso = (esperado, recebido, descricao) => {
    afirmarIgual(esperado, recebido, descricao);
    casos += 1;
  };

  // Vínculos do funcionário.
  caso(
    { departamento_id: 'Selecione o departamento.', cargo_id: 'Selecione o cargo.' },
    validarFuncionario(funcionario({ departamento_id: '', cargo_id: '' }), HOJE),
    'departamento e cargo são obrigatórios',
  );
  caso(
    { departamento_id: 'O departamento informado é inválido.', cargo_id: 'O cargo informado é inválido.' },
    validarFuncionario(funcionario({ departamento_id: 'abc', cargo_id: '0' }), HOJE),
    'e precisam ser ids válidos',
  );

  // Faixa salarial do cargo escolhido.
  caso({}, validarFuncionario(funcionario(), HOJE, CARGOS), 'salário dentro da faixa');
  caso({}, validarFuncionario(funcionario({ salario: '6000.00' }), HOJE, CARGOS), 'limite da faixa conta como dentro');
  caso(
    { salario: 'Para o cargo Gerente, o salário deve estar entre R$ 8.000,00 e R$ 15.000,00.' },
    validarFuncionario(funcionario({ cargo_id: '2' }), HOJE, CARGOS),
    'fora da faixa: mesma frase do backend',
  );
  caso(
    { salario: 'O salário é obrigatório.' },
    validarFuncionario(funcionario({ cargo_id: '2', salario: '' }), HOJE, CARGOS),
    'salário vazio mostra o erro de obrigatório, não o da faixa',
  );
  caso({}, validarFuncionario(funcionario({ cargo_id: '9' }), HOJE, CARGOS), 'cargo desconhecido fica para a API conferir');
  caso(
    'Para o cargo Analista, o salário deve estar entre R$ 3.000,00 e R$ 6.000,00.',
    mensagemDeFaixa(CARGOS[0]),
    'mensagemDeFaixa',
  );

  // Departamento.
  caso({ nome: 'O nome do departamento é obrigatório.' }, validarDepartamento({ nome: '  ' }), 'departamento sem nome');
  caso(
    { nome: 'O nome do departamento deve ter entre 2 e 80 caracteres.' },
    validarDepartamento({ nome: 'A' }),
    'departamento com nome curto',
  );
  caso(
    { nome: 'O nome do departamento contém caracteres inválidos.' },
    validarDepartamento({ nome: 'RH <script>' }),
    'departamento com caracteres inválidos',
  );
  caso(
    { descricao: 'A descrição deve ter no máximo 255 caracteres.' },
    validarDepartamento({ nome: 'Financeiro', descricao: 'a'.repeat(256) }),
    'descrição longa demais',
  );
  caso({}, validarDepartamento({ nome: 'P&D / Inovação (Sul)', descricao: '' }), 'pontuação comum em nomes de setor');

  // Cargo.
  caso(
    {
      nome: 'O nome do cargo é obrigatório.',
      salario_minimo: 'O salário mínimo é obrigatório.',
      salario_maximo: 'O salário máximo é obrigatório.',
    },
    validarCargo({}),
    'cargo vazio aponta os três campos',
  );
  caso(
    { salario_maximo: 'O salário máximo não pode ser menor que o mínimo.' },
    validarCargo({ nome: 'Analista', salario_minimo: '5000', salario_maximo: '4999.99' }),
    'faixa invertida',
  );
  caso(
    { salario_minimo: 'O salário mínimo deve ter no máximo duas casas decimais.' },
    validarCargo({ nome: 'Analista', salario_minimo: '10.555', salario_maximo: '20' }),
    'salário mínimo com três casas',
  );
  caso({}, validarCargo({ nome: 'Analista', salario_minimo: '3500', salario_maximo: '3500' }), 'faixa de um valor só');
  caso({ centavos: 450050, erro: null }, lerCentavos('4500.50'), 'lerCentavos converte sem ponto flutuante');

  // Formatação.
  caso(
    ['R$ 4.500,50', 'R$ 0,05', 'R$ 1.000.000,00'],
    [formatarReais(450050), formatarReais(5), formatarReais(100000000)],
    'formatarReais com espaço comum, igual a Dinheiro::formatar',
  );
  caso('R$ 3.000,00 a R$ 6.000,00', textoDaFaixa(CARGOS[0]), 'texto da faixa');
  caso(
    ['Financeiro', '—', '3'],
    celulasDeDepartamento({ nome: 'Financeiro', descricao: '', funcionarios_ativos: 3 }),
    'células do departamento (descrição vazia vira travessão)',
  );
  caso(
    ['Analista', 'R$ 3.000,00 a R$ 6.000,00', '0'],
    celulasDeCargo({ ...CARGOS[0], funcionarios_ativos: 0 }),
    'células do cargo',
  );

  // Filtros e abas.
  caso(
    '?departamento_id=2&cargo_id=1',
    queryDaListagem({ departamentoId: '2', cargoId: '1' }),
    'filtros de departamento e cargo na query',
  );
  caso([false, true], [filtrando({ departamentoId: '', cargoId: '' }), filtrando({ cargoId: '1' })], 'filtrar por cargo conta como filtro');
  caso(
    ['cargos', 'departamentos', 'funcionarios', 'funcionarios'],
    [telaDoHash('#cargos'), telaDoHash('departamentos'), telaDoHash(''), telaDoHash('#outra')],
    'aba a partir do endereço, com Funcionários como padrão',
  );

  // Cliente HTTP.
  const pedidos = [];
  const api = criarCadastroApi('cargos', {
    baseUrl: 'http://api.teste',
    fetchImpl: async (url, opcoes) => {
      pedidos.push([opcoes.method, url, opcoes.body ?? null]);

      return opcoes.method === 'DELETE'
        ? { ok: true, status: 204, json: async () => null }
        : { ok: true, status: 200, json: async () => ({ data: opcoes.method === 'GET' ? [{ id: 1 }] : { id: 1 } }) };
    },
  });
  caso([{ id: 1 }], await api.listar(), 'listar devolve o array de data');
  await api.criar({ nome: 'X' });
  await api.atualizar(1, { nome: 'Y' });
  caso(null, await api.remover(1), 'remover com 204 devolve null');
  caso(
    [
      ['GET', 'http://api.teste/cargos', null],
      ['POST', 'http://api.teste/cargos', '{"nome":"X"}'],
      ['PUT', 'http://api.teste/cargos/1', '{"nome":"Y"}'],
      ['DELETE', 'http://api.teste/cargos/1', null],
    ],
    pedidos,
    'métodos e caminhos do cadastro',
  );

  return casos;
}
