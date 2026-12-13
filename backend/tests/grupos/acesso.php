<?php

declare(strict_types=1);

use App\Domain\Acesso;
use App\Domain\Perfil;
use App\Domain\Senha;
use App\Domain\Situacao;
use App\Domain\Usuario;
use App\Exception\ConflitoException;
use App\Exception\HttpException;
use App\Exception\ValidationException;
use App\Http\FuncionarioPresenter;
use App\Repository\FiltroFuncionarios;
use App\Repository\PdoFuncionarioRepository;
use App\Repository\PdoSessaoRepository;
use App\Repository\PdoUsuarioRepository;
use App\Service\AuthService;
use App\Service\UsuarioService;

/**
 * Login e perfis: regra de senha, quem vê o quê (Acesso e as visões do
 * presenter), sessão e tentativas (AuthService com relógio fixo) e o
 * cadastro de usuários (UsuarioService), contra o SQLite em memória.
 */
function testeAcesso(): int
{
    $casos = 0;
    $caso = static function (mixed $esperado, mixed $recebido, string $descricao) use (&$casos): void {
        afirmarIgual($esperado, $recebido, $descricao);
        $casos++;
    };
    $campos = static fn (Throwable $erro): array => $erro instanceof ValidationException ? $erro->fields() : [];
    $codigo = static fn (Throwable $erro): string => match (true) {
        $erro instanceof HttpException => $erro->status() . ' ' . $erro->errorCode(),
        $erro instanceof ConflitoException => '409 ' . $erro->codigo(),
        default => $erro::class,
    };

    // --- senha
    $caso(
        [
            'A senha é obrigatória.',
            'A senha deve ter pelo menos 8 caracteres.',
            'A senha deve ter letras e números.',
            'A senha deve ter letras e números.',
            'A senha deve ter no máximo 72 bytes.',
            null,
        ],
        [Senha::erro(''), Senha::erro('abc12'), Senha::erro('abcdefgh'), Senha::erro('12345678'), Senha::erro(str_repeat('a1', 37)), Senha::erro('Senha123')],
        'regra de senha: 8+ caracteres, letras e números, até 72 bytes (limite do bcrypt)',
    );
    $hash = Senha::hash('Senha123');
    $caso([true, false, false], [Senha::confere('Senha123', $hash), Senha::confere('senha123', $hash), str_contains($hash, 'Senha123')], 'hash confere e não guarda a senha');

    // --- Acesso: gestor do departamento 1 (funcionário 10), funcionário 20 do departamento 1
    $rh = new Acesso(new Usuario(1, 'rh@x.com', '', Perfil::Rh));
    $gestor = new Acesso(new Usuario(2, 'g@x.com', '', Perfil::Gestor, 10, true, 'Gil', 1));
    $func = new Acesso(new Usuario(3, 'f@x.com', '', Perfil::Funcionario, 20, true, 'Fabi', 1));
    $caso(
        ['completa', 'completa', 'profissional', 'diretorio', 'completa', 'diretorio'],
        [
            $rh->visaoDoFuncionario(99, 5),
            $gestor->visaoDoFuncionario(10, 1),
            $gestor->visaoDoFuncionario(20, 1),
            $gestor->visaoDoFuncionario(30, 2),
            $func->visaoDoFuncionario(20, 1),
            $func->visaoDoFuncionario(10, 1),
        ],
        'visões: RH tudo; o próprio cadastro completo; gestor vê a equipe; o resto é diretório',
    );
    $caso(
        [true, true, false, true, false],
        [
            $gestor->podeVerAusenciasDe(20, 1),
            $gestor->podeVerAusenciasDe(10, 1),
            $gestor->podeVerAusenciasDe(30, 2),
            $func->podeVerAusenciasDe(20, 1),
            $func->podeVerAusenciasDe(10, 1),
        ],
        'ausências: gestor vê a equipe e as próprias; funcionário só as próprias',
    );
    $caso(
        [true, true, false, false, false],
        [
            $rh->podeGerenciarAusenciasDe(10, 1),
            $gestor->podeGerenciarAusenciasDe(20, 1),
            $gestor->podeGerenciarAusenciasDe(10, 1),
            $gestor->podeGerenciarAusenciasDe(30, 2),
            $func->podeGerenciarAusenciasDe(20, 1),
        ],
        'registrar ausência: RH; gestor para a equipe, mas não para si',
    );
    $caso('403 acesso_negado', $codigo(capturar(static fn () => $gestor->exigirRh())), 'só o RH altera cadastros');

    // --- presenter: o que não pode ser visto nem é enviado
    $maria = funcionarioDeTeste(['id' => 7]);
    $rotulos = ['departamentos' => [1 => 'Financeiro'], 'cargos' => [1 => 'Analista']];
    $chaves = static fn (string $visao): array => array_keys(FuncionarioPresenter::toArray($maria, $rotulos, null, $visao));
    $caso(
        [
            ['visao', 'id', 'nome', 'cpf', 'rg', 'data_nascimento', 'email', 'telefone', 'departamento', 'cargo', 'salario', 'data_admissao', 'situacao', 'data_desligamento', 'ausencia_atual'],
            ['visao', 'id', 'nome', 'email', 'telefone', 'departamento', 'cargo', 'data_admissao', 'situacao', 'data_desligamento', 'ausencia_atual'],
            ['visao', 'id', 'nome', 'email', 'telefone', 'departamento', 'cargo'],
        ],
        [$chaves(Acesso::COMPLETA), $chaves(Acesso::PROFISSIONAL), $chaves(Acesso::DIRETORIO)],
        'visões completa, profissional (sem salário e documentos) e diretório',
    );
    $caso($chaves(Acesso::DIRETORIO), $chaves('qualquer'), 'visão desconhecida cai no diretório, nunca na completa');

    // --- filtro restrito
    $pdo = bancoEmMemoria();
    $funcionarios = new PdoFuncionarioRepository($pdo);
    $gil = $funcionarios->criar(funcionarioDeTeste(['nome' => 'Gil Souza']));
    $fabi = $funcionarios->criar(funcionarioDeTeste(['nome' => 'Fabi Lima', 'cpf' => '529.982.247-25', 'email' => 'fabi@empresa.com.br']));
    $funcionarios->criar(funcionarioDeTeste([
        'nome' => 'Ex Colega', 'cpf' => '390.533.447-05', 'email' => 'ex@empresa.com.br',
        'situacao' => Situacao::Desligado, 'data_desligamento' => '2024-01-01',
    ]));
    $nomes = static fn (FiltroFuncionarios $f): array => array_map(static fn ($x) => $x->nome(), $funcionarios->listar($f)->itens);
    $caso(['Ex Colega', 'Fabi Lima', 'Gil Souza'], $nomes(new FiltroFuncionarios()), 'RH vê todos, desligados inclusive');
    $caso(['Fabi Lima', 'Gil Souza'], $nomes((new FiltroFuncionarios())->restrito()), 'fora do RH, desligados não aparecem');
    $caso([['Fabi Lima'], []], [$nomes(new FiltroFuncionarios('52998')), $nomes((new FiltroFuncionarios('52998'))->restrito())], 'e a busca por CPF não funciona');
    $caso([], $nomes((new FiltroFuncionarios('', Situacao::Desligado))->restrito()), 'nem pedindo só os desligados');

    // --- usuários
    $usuarios = new PdoUsuarioRepository($pdo);
    $sessoes = new PdoSessaoRepository($pdo);
    $servico = new UsuarioService($usuarios, $funcionarios, $sessoes);
    $admin = $servico->criar(['email' => ' RH@Empresa.com.br ', 'senha' => 'Admin1234', 'perfil' => 'rh']);
    $caso(['rh@empresa.com.br', Perfil::Rh, null, true], [$admin->email, $admin->perfil, $admin->funcionarioId, $admin->ativo], 'cria RH sem funcionário, e-mail em minúsculas');
    $caso(
        [
            'email' => 'O e-mail informado é inválido.',
            'senha' => 'A senha deve ter letras e números.',
            'perfil' => 'O perfil deve ser "rh", "gestor" ou "funcionario".',
        ],
        $campos(capturar(static fn () => $servico->criar(['email' => 'x@', 'senha' => 'abcdefghi', 'perfil' => 'chefe']))),
        'e-mail, senha e perfil inválidos',
    );
    $caso(
        ['funcionario_id' => 'Selecione o funcionário ligado a este acesso.'],
        $campos(capturar(static fn () => $servico->criar(['email' => 'g@x.com', 'senha' => 'Gestor123', 'perfil' => 'gestor']))),
        'gestor precisa de funcionário ligado',
    );
    $gestorUsuario = $servico->criar(['email' => 'gil@x.com', 'senha' => 'Gestor123', 'perfil' => 'gestor', 'funcionario_id' => $gil->id()]);
    $caso(['Gil Souza', 1], [$gestorUsuario->funcionarioNome, $gestorUsuario->departamentoId], 'o usuário traz o nome e o departamento do funcionário');
    $caso(
        [
            'email' => 'Já existe um usuário com este e-mail.',
            'funcionario_id' => 'Este funcionário já tem um acesso: gil@x.com.',
        ],
        $campos(capturar(static fn () => $servico->criar(['email' => 'GIL@x.com', 'senha' => 'Outra1234', 'perfil' => 'funcionario', 'funcionario_id' => $gil->id()]))),
        'e-mail e funcionário não se repetem',
    );
    $caso(
        ['funcionario_id' => 'Funcionário desligado não pode receber acesso.'],
        $campos(capturar(static fn () => $servico->criar(['email' => 'ex@x.com', 'senha' => 'Exx12345', 'perfil' => 'funcionario', 'funcionario_id' => 3]))),
        'desligado não recebe acesso',
    );
    $caso(
        '409 proprio_usuario',
        $codigo(capturar(static fn () => $servico->atualizar((int) $admin->id, ['email' => 'rh@empresa.com.br', 'perfil' => 'rh', 'ativo' => false], $admin))),
        'ninguém desativa o próprio acesso',
    );
    $caso('409 proprio_usuario', $codigo(capturar(static fn () => $servico->remover((int) $admin->id, $admin))), 'nem o exclui');
    $mesmaSenha = $servico->atualizar((int) $gestorUsuario->id, ['email' => 'gil@x.com', 'perfil' => 'gestor', 'funcionario_id' => (string) $gil->id()], $admin);
    $caso($gestorUsuario->senhaHash, $mesmaSenha->senhaHash, 'senha vazia na edição mantém a atual');

    // --- login e sessão, com relógio fixo
    $relogio = static fn (string $quando): AuthService => new AuthService($usuarios, $sessoes, new DateTimeImmutable($quando));
    $auth = $relogio('2025-06-15T12:00:00Z');
    $caso(['email' => 'Informe o e-mail.', 'senha' => 'Informe a senha.'], $campos(capturar(static fn () => $auth->entrar([]))), 'login vazio');
    $caso('401 credenciais_invalidas', $codigo(capturar(static fn () => $auth->entrar(['email' => 'gil@x.com', 'senha' => 'Errada123']))), 'senha errada');
    $caso('401 credenciais_invalidas', $codigo(capturar(static fn () => $auth->entrar(['email' => 'ninguem@x.com', 'senha' => 'Errada123']))), 'e-mail inexistente: mesma resposta');
    [$token, $entrou] = $auth->entrar(['email' => 'GIL@X.COM', 'senha' => 'Gestor123']);
    $caso([64, 'gil@x.com'], [strlen($token), $entrou->email], 'login devolve token de 256 bits');
    $caso(
        [0, 1],
        [
            (int) $pdo->query("SELECT COUNT(*) FROM sessoes WHERE token_hash = " . $pdo->quote($token))->fetchColumn(),
            (int) $pdo->query("SELECT COUNT(*) FROM sessoes WHERE token_hash = " . $pdo->quote(AuthService::hashDoToken($token)))->fetchColumn(),
        ],
        'o banco guarda só o hash do token',
    );
    $caso('gil@x.com', $auth->usuarioDaSessao($token)?->email, 'a sessão identifica o usuário');
    $caso([null, null], [$auth->usuarioDaSessao(null), $auth->usuarioDaSessao(str_repeat('0', 64))], 'sem token ou com token desconhecido, ninguém');
    $caso('gil@x.com', $relogio('2025-06-15T19:59:59Z')->usuarioDaSessao($token)?->email, 'a sessão vale por 8 horas');
    $caso(null, $relogio('2025-06-15T20:00:00Z')->usuarioDaSessao($token), 'e expira depois disso');

    $funcionarios->atualizar($gil->desligar('2025-06-15'));
    $caso(null, $auth->usuarioDaSessao($token), 'desligar o funcionário derruba a sessão dele');
    $caso('403 usuario_inativo', $codigo(capturar(static fn () => $auth->entrar(['email' => 'gil@x.com', 'senha' => 'Gestor123']))), 'e impede novo login');

    // Tentativas: depois de 5 erros em 15 minutos, nem a senha certa entra.
    $servico->criar(['email' => 'fabi@x.com', 'senha' => 'Func1234', 'perfil' => 'funcionario', 'funcionario_id' => $fabi->id()]);
    for ($i = 0; $i < 5; $i++) {
        capturar(static fn () => $auth->entrar(['email' => 'fabi@x.com', 'senha' => 'Errada123']));
    }
    $caso('429 muitas_tentativas', $codigo(capturar(static fn () => $auth->entrar(['email' => 'fabi@x.com', 'senha' => 'Func1234']))), '5 erros bloqueiam o login');
    [$tokenFabi, $fabiUsuario] = $relogio('2025-06-15T12:15:01Z')->entrar(['email' => 'fabi@x.com', 'senha' => 'Func1234']);
    $caso('fabi@x.com', $fabiUsuario->email, 'passados 15 minutos, volta a entrar');

    // Troca de senha: confere a atual e derruba as outras sessões.
    [$outroToken] = $auth->entrar(['email' => 'fabi@x.com', 'senha' => 'Func1234']);
    $caso(
        ['senha_atual' => 'A senha atual está incorreta.', 'nova_senha' => 'A nova senha deve ter pelo menos 8 caracteres.'],
        $campos(capturar(static fn () => $auth->trocarSenha($fabiUsuario, $tokenFabi, ['senha_atual' => 'x', 'nova_senha' => 'a1']))),
        'troca de senha confere a atual e a regra',
    );
    $auth->trocarSenha($fabiUsuario, $tokenFabi, ['senha_atual' => 'Func1234', 'nova_senha' => 'Nova12345']);
    $caso(
        ['fabi@x.com', null],
        [$auth->usuarioDaSessao($tokenFabi)?->email, $auth->usuarioDaSessao($outroToken)],
        'a sessão atual continua; as outras caem',
    );
    $auth->sair($tokenFabi);
    $caso(null, $auth->usuarioDaSessao($tokenFabi), 'sair encerra a sessão');

    return $casos;
}
