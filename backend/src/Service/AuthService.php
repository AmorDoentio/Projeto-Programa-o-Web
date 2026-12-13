<?php

declare(strict_types=1);

namespace App\Service;

use App\Domain\Senha;
use App\Domain\Usuario;
use App\Exception\HttpException;
use App\Exception\ValidationException;
use App\Repository\SessaoRepository;
use App\Repository\UsuarioRepository;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Login, sessão e troca da própria senha.
 *
 * A sessão é um token de 256 bits aleatórios. O navegador o guarda num
 * cookie HttpOnly (o JavaScript da página não o lê); o banco guarda só o
 * SHA-256, então uma cópia do arquivo do banco não dá acesso a ninguém.
 */
final class AuthService
{
    public const DURACAO_SESSAO = 'PT8H';
    public const FALHAS_PERMITIDAS = 5;
    public const JANELA_DE_FALHAS = 'PT15M';
    public const MENSAGEM_CREDENCIAIS = 'E-mail ou senha incorretos.';

    private readonly DateTimeImmutable $agora;

    public function __construct(
        private readonly UsuarioRepository $usuarios,
        private readonly SessaoRepository $sessoes,
        ?DateTimeImmutable $agora = null,
    ) {
        $this->agora = ($agora ?? new DateTimeImmutable())->setTimezone(new DateTimeZone('UTC'));
    }

    public static function hashDoToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * @param array<string, mixed> $dados email, senha
     * @return array{0: string, 1: Usuario} token (para o cookie) e usuário
     */
    public function entrar(array $dados): array
    {
        $email = is_string($dados['email'] ?? null) ? strtolower(trim($dados['email'])) : '';
        $senha = is_string($dados['senha'] ?? null) ? $dados['senha'] : '';

        $erros = array_filter([
            'email' => $email === '' ? 'Informe o e-mail.' : null,
            'senha' => $senha === '' ? 'Informe a senha.' : null,
        ]);

        if ($erros !== []) {
            throw new ValidationException($erros);
        }

        if ($this->sessoes->contarFalhas($email, $this->instante($this->agora->sub(new \DateInterval(self::JANELA_DE_FALHAS))))
            >= self::FALHAS_PERMITIDAS) {
            throw new HttpException(
                429,
                'muitas_tentativas',
                'Muitas tentativas com senha errada. Espere 15 minutos e tente de novo.',
            );
        }

        $usuario = $this->usuarios->buscarPorEmail($email);

        // Sem usuário, compara com um hash qualquer mesmo assim: o tempo de
        // resposta não revela se o e-mail existe.
        $confere = Senha::confere($senha, $usuario?->senhaHash ?? '$2y$10$abcdefghijklmnopqrstuuAbCdEfGhIjKlMnOpQrStUvWxYz01234');

        if ($usuario === null || !$confere) {
            $this->sessoes->registrarFalha($email, $this->instante($this->agora));

            throw new HttpException(401, 'credenciais_invalidas', self::MENSAGEM_CREDENCIAIS);
        }

        if (!$usuario->podeEntrar()) {
            throw new HttpException(403, 'usuario_inativo', 'Este acesso está desativado. Procure o RH.');
        }

        $this->sessoes->limparFalhas($email);
        $this->sessoes->removerExpiradas($this->instante($this->agora));

        if (password_needs_rehash($usuario->senhaHash, PASSWORD_DEFAULT)) {
            $this->usuarios->atualizar($usuario->comSenha(Senha::hash($senha)));
        }

        $token = bin2hex(random_bytes(32));
        $this->sessoes->criar(
            self::hashDoToken($token),
            (int) $usuario->id,
            $this->instante($this->agora->add(new \DateInterval(self::DURACAO_SESSAO))),
        );

        return [$token, $usuario];
    }

    /** O usuário dono do token, ou null (sem token, expirado, desativado ou desligado). */
    public function usuarioDaSessao(?string $token): ?Usuario
    {
        if ($token === null || preg_match('/^[0-9a-f]{64}$/', $token) !== 1) {
            return null;
        }

        $usuario = $this->sessoes->usuario(self::hashDoToken($token), $this->instante($this->agora));

        return $usuario !== null && $usuario->podeEntrar() ? $usuario : null;
    }

    public function sair(?string $token): void
    {
        if ($token !== null && $token !== '') {
            $this->sessoes->remover(self::hashDoToken($token));
        }
    }

    /**
     * Troca a própria senha. As outras sessões do usuário são encerradas
     * (quem descobriu a senha antiga perde o acesso); a atual continua.
     *
     * @param array<string, mixed> $dados senha_atual, nova_senha
     */
    public function trocarSenha(Usuario $usuario, ?string $token, array $dados): void
    {
        $atual = $dados['senha_atual'] ?? '';
        $nova = $dados['nova_senha'] ?? '';
        $erros = [];

        if (!is_string($atual) || $atual === '') {
            $erros['senha_atual'] = 'Informe a senha atual.';
        } elseif (!Senha::confere($atual, $usuario->senhaHash)) {
            $erros['senha_atual'] = 'A senha atual está incorreta.';
        }

        $erroNova = Senha::erro($nova, 'A nova senha');

        if ($erroNova === null && $nova === $atual) {
            $erroNova = 'A nova senha deve ser diferente da atual.';
        }

        if ($erroNova !== null) {
            $erros['nova_senha'] = $erroNova;
        }

        if ($erros !== []) {
            throw new ValidationException($erros);
        }

        $this->usuarios->atualizar($usuario->comSenha(Senha::hash((string) $nova)));
        $this->sessoes->removerDoUsuario((int) $usuario->id, $token === null ? null : self::hashDoToken($token));
    }

    private function instante(DateTimeImmutable $momento): string
    {
        return $momento->format('Y-m-d\TH:i:s\Z');
    }
}
