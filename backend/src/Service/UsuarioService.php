<?php

declare(strict_types=1);

namespace App\Service;

use App\Domain\Perfil;
use App\Domain\Senha;
use App\Domain\Usuario;
use App\Exception\ConflitoException;
use App\Exception\NotFoundException;
use App\Exception\ValidationException;
use App\Repository\FuncionarioRepository;
use App\Repository\SessaoRepository;
use App\Repository\UsuarioRepository;

/**
 * Cadastro de usuários, feito pelo RH.
 *
 * Gestor e funcionário são ligados a um cadastro de funcionário (um usuário
 * por funcionário, nunca um desligado). Quem está logado não muda o próprio
 * perfil, não se desativa e não se exclui: assim sempre sobra um RH.
 * Mudar perfil, senha ou desativar encerra as sessões abertas do usuário.
 */
final class UsuarioService
{
    public const MENSAGEM_NAO_ENCONTRADO = 'Usuário não encontrado.';
    public const EMAIL_MAXIMO = 254;

    public function __construct(
        private readonly UsuarioRepository $repository,
        private readonly FuncionarioRepository $funcionarios,
        private readonly SessaoRepository $sessoes,
    ) {
    }

    /** @return Usuario[] */
    public function listar(): array
    {
        return $this->repository->todos();
    }

    public function buscar(int $id): Usuario
    {
        return $this->repository->buscar($id) ?? throw new NotFoundException(self::MENSAGEM_NAO_ENCONTRADO);
    }

    /**
     * @param array<string, mixed> $dados email, senha, perfil, funcionario_id, ativo
     */
    public function criar(array $dados): Usuario
    {
        return $this->repository->criar($this->validar($dados, null));
    }

    /**
     * @param array<string, mixed> $dados como em criar; senha vazia mantém a atual
     */
    public function atualizar(int $id, array $dados, Usuario $quemAltera): Usuario
    {
        $atual = $this->buscar($id);
        $novo = $this->validar($dados, $atual)->comId($id);

        if ($id === $quemAltera->id && ($novo->perfil !== $atual->perfil || !$novo->ativo)) {
            throw new ConflitoException(
                'proprio_usuario',
                'Você não pode mudar o próprio perfil nem desativar o próprio acesso. Peça a outra pessoa do RH.',
            );
        }

        if (!$this->repository->atualizar($novo)) {
            throw new NotFoundException(self::MENSAGEM_NAO_ENCONTRADO);
        }

        $mudouAcesso = $novo->perfil !== $atual->perfil
            || $novo->ativo !== $atual->ativo
            || $novo->senhaHash !== $atual->senhaHash
            || $novo->funcionarioId !== $atual->funcionarioId;

        if ($mudouAcesso && $id !== $quemAltera->id) {
            $this->sessoes->removerDoUsuario($id);
        }

        return $this->buscar($id);
    }

    public function remover(int $id, Usuario $quemRemove): void
    {
        $this->buscar($id);

        if ($id === $quemRemove->id) {
            throw new ConflitoException('proprio_usuario', 'Você não pode excluir o próprio acesso.');
        }

        if (!$this->repository->remover($id)) {
            throw new NotFoundException(self::MENSAGEM_NAO_ENCONTRADO);
        }
    }

    /**
     * @param array<string, mixed> $dados
     */
    private function validar(array $dados, ?Usuario $atual): Usuario
    {
        $erros = [];

        $email = is_string($dados['email'] ?? null) ? strtolower(trim($dados['email'])) : '';
        if ($email === '') {
            $erros['email'] = 'O e-mail é obrigatório.';
        } elseif (strlen($email) > self::EMAIL_MAXIMO || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $erros['email'] = 'O e-mail informado é inválido.';
        } else {
            $dono = $this->repository->buscarPorEmail($email);
            if ($dono !== null && $dono->id !== $atual?->id) {
                $erros['email'] = 'Já existe um usuário com este e-mail.';
            }
        }

        $senha = $dados['senha'] ?? '';
        $hash = $atual?->senhaHash ?? '';
        if ($atual === null || $senha !== '') {
            $erroSenha = Senha::erro($senha);
            if ($erroSenha !== null) {
                $erros['senha'] = $erroSenha;
            } else {
                $hash = Senha::hash((string) $senha);
            }
        }

        $perfilInformado = $dados['perfil'] ?? '';
        $perfil = is_string($perfilInformado) ? Perfil::tryFrom($perfilInformado) : null;
        if ($perfilInformado === '' || $perfilInformado === null) {
            $erros['perfil'] = 'Selecione o perfil.';
        } elseif ($perfil === null) {
            $erros['perfil'] = 'O perfil deve ser "rh", "gestor" ou "funcionario".';
        }

        $funcionarioId = $this->idDoFuncionario($dados['funcionario_id'] ?? null, $perfil, $atual, $erros);

        $ativo = $dados['ativo'] ?? true;
        if (!is_bool($ativo)) {
            $erros['ativo'] = 'O campo ativo deve ser verdadeiro ou falso.';
        }

        if ($erros !== []) {
            throw new ValidationException($erros);
        }

        return new Usuario(null, $email, $hash, $perfil, $funcionarioId, (bool) $ativo);
    }

    /**
     * @param array<string, string> $erros
     */
    private function idDoFuncionario(mixed $valor, ?Perfil $perfil, ?Usuario $atual, array &$erros): ?int
    {
        if ($valor === null || $valor === '') {
            if ($perfil?->exigeFuncionario() === true) {
                $erros['funcionario_id'] = 'Selecione o funcionário ligado a este acesso.';
            }

            return null;
        }

        $id = is_int($valor) ? $valor : (is_string($valor) && preg_match('/^\d{1,9}$/', $valor) === 1 ? (int) $valor : 0);

        if ($id < 1) {
            $erros['funcionario_id'] = 'O funcionário informado é inválido.';

            return null;
        }

        $funcionario = $this->funcionarios->buscar($id);

        if ($funcionario === null) {
            $erros['funcionario_id'] = 'O funcionário selecionado não existe.';
        } elseif ($funcionario->desligado() && $atual?->funcionarioId !== $id) {
            $erros['funcionario_id'] = 'Funcionário desligado não pode receber acesso.';
        } else {
            $dono = $this->repository->buscarPorFuncionario($id);
            if ($dono !== null && $dono->id !== $atual?->id) {
                $erros['funcionario_id'] = 'Este funcionário já tem um acesso: ' . $dono->email . '.';
            }
        }

        return $id;
    }
}
