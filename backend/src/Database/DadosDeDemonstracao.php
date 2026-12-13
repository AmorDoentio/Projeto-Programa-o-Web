<?php

declare(strict_types=1);

namespace App\Database;

use App\Domain\FuncionarioValidator;
use App\Repository\PdoAusenciaRepository;
use App\Repository\PdoCargoRepository;
use App\Repository\PdoDepartamentoRepository;
use App\Repository\PdoFuncionarioRepository;
use App\Repository\PdoSessaoRepository;
use App\Repository\PdoUsuarioRepository;
use App\Service\AusenciaService;
use App\Service\CargoService;
use App\Service\DepartamentoService;
use App\Service\FuncionarioService;
use App\Service\UsuarioService;
use DateTimeImmutable;
use PDO;

/**
 * Dados de demonstração: departamentos, cargos, funcionários fictícios,
 * férias e afastamentos e um acesso de cada perfil.
 *
 * Tudo passa pelos serviços, com as mesmas validações da API: se uma regra
 * mudar e um dado daqui deixar de valer, a carga falha em vez de gravar
 * algo que a tela não aceitaria.
 *
 * Nomes, CPFs, e-mails e telefones são inventados. Os CPFs são gerados a
 * partir de uma sequência (com dígitos verificadores válidos) só para
 * passar na validação; não correspondem a pessoas reais de propósito.
 *
 * As férias são marcadas em relação a hoje, para que o painel sempre tenha
 * alguém ausente, algo agendado e histórico concluído.
 */
final class DadosDeDemonstracao
{
    /** Senhas dos acessos de demonstração (o RH é o administrador inicial). */
    public const ACESSOS = [
        ['email' => 'gestor@empresa.com.br', 'senha' => 'Gestor123', 'perfil' => 'gestor', 'funcionario' => 'Ricardo Almeida'],
        ['email' => 'funcionario@empresa.com.br', 'senha' => 'Funcionario123', 'perfil' => 'funcionario', 'funcionario' => 'Beatriz Fontes'],
        ['email' => 'rh@empresa.com.br', 'senha' => 'Rh12345678', 'perfil' => 'rh', 'funcionario' => 'Juliana Prates'],
    ];

    private const DEPARTAMENTOS = [
        ['Recursos Humanos', 'Admissões, folha, benefícios e treinamentos.'],
        ['Tecnologia', 'Sistemas internos, infraestrutura e suporte.'],
        ['Financeiro', 'Contas a pagar e a receber, orçamento e contabilidade.'],
        ['Comercial', 'Vendas, atendimento a clientes e parcerias.'],
        ['Operações', 'Logística, compras e manutenção.'],
    ];

    /** Nome, salário mínimo e máximo (R$). */
    private const CARGOS = [
        ['Estagiário', '1200.00', '2000.00'],
        ['Assistente', '2000.00', '3500.00'],
        ['Analista', '3500.00', '7000.00'],
        ['Desenvolvedor', '4500.00', '12000.00'],
        ['Analista Sênior', '6500.00', '11000.00'],
        ['Coordenador', '8000.00', '14000.00'],
        ['Gerente', '12000.00', '22000.00'],
    ];

    /**
     * Nome, departamento, cargo, nascimento, admissão, salário, situação.
     * "desligado:AAAA-MM-DD" desliga depois de criar.
     */
    private const FUNCIONARIOS = [
        ['Juliana Prates', 'Recursos Humanos', 'Coordenador', '1985-03-14', '2016-02-01', '11500.00', 'ativo'],
        ['Marcos Vieira', 'Recursos Humanos', 'Analista', '1992-07-22', '2019-05-13', '5200.00', 'ativo'],
        ['Larissa Cunha', 'Recursos Humanos', 'Assistente', '1999-11-03', '2022-08-01', '2800.00', 'ativo'],
        ['Ricardo Almeida', 'Tecnologia', 'Gerente', '1980-01-30', '2015-03-02', '18500.00', 'ativo'],
        ['Beatriz Fontes', 'Tecnologia', 'Desenvolvedor', '1994-09-09', '2020-01-06', '8700.00', 'ativo'],
        ['Thiago Moreira', 'Tecnologia', 'Desenvolvedor', '1996-04-18', '2021-07-19', '7400.00', 'ativo'],
        ['Camila Rezende', 'Tecnologia', 'Analista Sênior', '1988-12-01', '2017-10-02', '9800.00', 'ativo'],
        ['Felipe Andrade', 'Tecnologia', 'Estagiário', '2003-06-25', '2025-02-03', '1600.00', 'ativo'],
        ['Natália Barros', 'Tecnologia', 'Analista', '1993-02-11', '2018-04-16', '6100.00', 'afastado'],
        ['Eduardo Pacheco', 'Financeiro', 'Gerente', '1979-08-05', '2014-06-02', '17200.00', 'ativo'],
        ['Patrícia Lemos', 'Financeiro', 'Analista Sênior', '1987-05-27', '2016-11-07', '8900.00', 'ativo'],
        ['Gustavo Teixeira', 'Financeiro', 'Assistente', '1998-10-15', '2021-03-01', '3100.00', 'ativo'],
        ['Renata Duarte', 'Comercial', 'Coordenador', '1986-02-19', '2017-01-09', '10400.00', 'ativo'],
        ['André Carvalho', 'Comercial', 'Analista', '1995-07-07', '2020-09-14', '4800.00', 'ativo'],
        ['Vanessa Ribeiro', 'Comercial', 'Assistente', '2000-03-30', '2023-02-06', '2600.00', 'ativo'],
        ['Rodrigo Siqueira', 'Comercial', 'Analista', '1991-12-12', '2019-08-05', '5600.00', 'ativo'],
        ['Aline Castro', 'Operações', 'Coordenador', '1984-04-02', '2015-09-01', '9500.00', 'ativo'],
        ['Bruno Tavares', 'Operações', 'Assistente', '1997-01-21', '2022-01-10', '2900.00', 'ativo'],
        ['Simone Azevedo', 'Operações', 'Analista', '1990-06-16', '2018-02-19', '5000.00', 'desligado:2024-11-29'],
        ['Leonardo Pinto', 'Comercial', 'Assistente', '1996-09-01', '2020-03-02', '2700.00', 'desligado:2025-06-30'],
    ];

    /**
     * Ausências: funcionário, tipo, início e fim em dias a partir de hoje
     * (negativo = passado) ou numa data fixa (para quem foi desligado) e
     * observação.
     */
    private const AUSENCIAS = [
        ['Thiago Moreira', 'ferias', -3, 11, 'Primeiro período de férias do ano'],
        ['Natália Barros', 'licenca_medica', -10, 20, 'Recuperação de cirurgia'],
        ['Gustavo Teixeira', 'ferias', -1, 13, ''],
        ['Beatriz Fontes', 'ferias', 25, 39, 'Viagem programada'],
        ['Camila Rezende', 'ferias', 45, 59, ''],
        ['André Carvalho', 'licenca_paternidade', 8, 27, ''],
        ['Patrícia Lemos', 'ferias', 70, 89, ''],
        ['Larissa Cunha', 'outro', 5, 5, 'Doação de sangue'],
        ['Beatriz Fontes', 'ferias', -200, -186, ''],
        ['Renata Duarte', 'ferias', -120, -101, ''],
        ['Marcos Vieira', 'licenca_medica', -60, -58, ''],
        ['Simone Azevedo', 'ferias', '2024-07-01', '2024-07-15', 'Antes do desligamento'],
    ];

    public function __construct(
        private readonly DepartamentoService $departamentos,
        private readonly CargoService $cargos,
        private readonly FuncionarioService $funcionarios,
        private readonly AusenciaService $ausencias,
        private readonly UsuarioService $usuarios,
        private readonly DateTimeImmutable $hoje = new DateTimeImmutable('today'),
    ) {
    }

    /** Monta os serviços sobre uma conexão (init-db e testes). */
    public static function noBanco(PDO $pdo): self
    {
        $funcionarios = new PdoFuncionarioRepository($pdo);
        $ausencias = new PdoAusenciaRepository($pdo);

        return new self(
            new DepartamentoService(new PdoDepartamentoRepository($pdo)),
            new CargoService(new PdoCargoRepository($pdo)),
            new FuncionarioService($funcionarios, new FuncionarioValidator(), new PdoDepartamentoRepository($pdo), new PdoCargoRepository($pdo), $ausencias),
            new AusenciaService($ausencias, $funcionarios),
            new UsuarioService(new PdoUsuarioRepository($pdo), $funcionarios, new PdoSessaoRepository($pdo)),
        );
    }

    /**
     * @return array<string, int> quantos itens de cada tipo foram criados
     */
    public function carregar(): array
    {
        $departamentos = [];
        foreach (self::DEPARTAMENTOS as [$nome, $descricao]) {
            $departamentos[$nome] = $this->departamentos->criar(['nome' => $nome, 'descricao' => $descricao])->id;
        }

        $cargos = [];
        foreach (self::CARGOS as [$nome, $minimo, $maximo]) {
            $cargos[$nome] = $this->cargos->criar(['nome' => $nome, 'salario_minimo' => $minimo, 'salario_maximo' => $maximo])->id;
        }

        $funcionarios = [];
        $desligamentos = [];
        foreach (self::FUNCIONARIOS as $indice => [$nome, $departamento, $cargo, $nascimento, $admissao, $salario, $situacao]) {
            $desligado = str_starts_with($situacao, 'desligado:');
            $criado = $this->funcionarios->criar([
                'nome' => $nome,
                'cpf' => self::cpf($indice),
                'rg' => sprintf('MG-%02d.%03d.%03d', 10 + $indice, 100 + $indice * 37 % 900, 200 + $indice * 53 % 800),
                'data_nascimento' => $nascimento,
                'email' => self::email($nome),
                'telefone' => sprintf('(31) 9%04d-%04d', 8100 + $indice * 17, 1000 + $indice * 311 % 9000),
                'departamento_id' => $departamentos[$departamento],
                'cargo_id' => $cargos[$cargo],
                'salario' => $salario,
                'data_admissao' => $admissao,
                'situacao' => $desligado ? 'ativo' : $situacao,
            ]);
            $funcionarios[$nome] = (int) $criado->id();

            if ($desligado) {
                $desligamentos[(int) $criado->id()] = substr($situacao, strlen('desligado:'));
            }
        }

        // Antes dos desligamentos: desligado não recebe ausência nova.
        foreach (self::AUSENCIAS as [$nome, $tipo, $inicio, $fim, $observacao]) {
            $this->ausencias->criar($funcionarios[$nome], [
                'tipo' => $tipo,
                'data_inicio' => $this->dia($inicio),
                'data_fim' => $this->dia($fim),
                'observacao' => $observacao,
            ]);
        }

        foreach ($desligamentos as $id => $data) {
            $this->funcionarios->desligar($id, ['data_desligamento' => $data]);
        }

        foreach (self::ACESSOS as $acesso) {
            $this->usuarios->criar([
                'email' => $acesso['email'],
                'senha' => $acesso['senha'],
                'perfil' => $acesso['perfil'],
                'funcionario_id' => $funcionarios[$acesso['funcionario']],
                'ativo' => true,
            ]);
        }

        return [
            'departamentos' => count($departamentos),
            'cargos' => count($cargos),
            'funcionarios' => count($funcionarios),
            'ausencias' => count(self::AUSENCIAS),
            'usuarios' => count(self::ACESSOS),
        ];
    }

    private function dia(int|string $deslocamento): string
    {
        if (is_string($deslocamento)) {
            return $deslocamento;
        }

        return $this->hoje->modify(sprintf('%+d days', $deslocamento))->format('Y-m-d');
    }

    /** "Patrícia Lemos" → "patricia.lemos@empresa.com.br". */
    private static function email(string $nome): string
    {
        $semAcento = strtr(mb_strtolower($nome), ['á' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'ú' => 'u', 'ç' => 'c']);

        return str_replace(' ', '.', $semAcento) . '@empresa.com.br';
    }

    /** CPF de uma sequência fixa, com os dois dígitos verificadores calculados. */
    public static function cpf(int $indice): string
    {
        $base = sprintf('%09d', 123456000 + $indice * 7919);

        foreach ([9, 10] as $comprimento) {
            $soma = 0;
            for ($i = 0; $i < $comprimento; $i++) {
                $soma += (int) $base[$i] * ($comprimento + 1 - $i);
            }
            $resto = $soma % 11;
            $base .= (string) ($resto < 2 ? 0 : 11 - $resto);
        }

        return $base;
    }
}
