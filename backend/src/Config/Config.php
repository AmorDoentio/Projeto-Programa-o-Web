<?php

declare(strict_types=1);

namespace App\Config;

final class Config
{
    /**
     * Conexão com o MariaDB, pelas variáveis de ambiente do docker-compose.
     * Os padrões servem para rodar fora do Docker com um MariaDB local.
     *
     * @return array{host: string, porta: int, banco: string, usuario: string, senha: string}
     */
    public static function banco(): array
    {
        return [
            'host' => self::env('DB_HOST', '127.0.0.1'),
            'porta' => (int) self::env('DB_PORT', '3306'),
            'banco' => self::env('DB_NAME', 'gestao_funcionarios'),
            'usuario' => self::env('DB_USER', 'gestao'),
            'senha' => self::env('DB_PASSWORD', ''),
        ];
    }

    private static function env(string $nome, string $padrao): string
    {
        $valor = getenv($nome);

        return is_string($valor) && $valor !== '' ? $valor : $padrao;
    }

    /**
     * Origens autorizadas a chamar a API pelo navegador (CORS).
     *
     * @return string[]
     */
    public static function corsAllowedOrigins(): array
    {
        $value = getenv('CORS_ALLOWED_ORIGINS');

        if (!is_string($value) || trim($value) === '') {
            return ['http://localhost:8080', 'http://127.0.0.1:8080'];
        }

        return array_values(array_filter(array_map('trim', explode(',', $value))));
    }

    /**
     * Primeiro acesso do RH, criado por bin/init-db.php quando ainda não há
     * nenhum usuário. Troque a senha depois de entrar.
     *
     * @return array{0: string, 1: string} e-mail e senha
     */
    public static function administradorInicial(): array
    {
        $email = getenv('ADMIN_EMAIL');
        $senha = getenv('ADMIN_SENHA');

        return [
            is_string($email) && $email !== '' ? $email : 'admin@empresa.com.br',
            is_string($senha) && $senha !== '' ? $senha : 'Admin1234',
        ];
    }

    /**
     * Carregar os dados de demonstração num banco novo? Ligado no
     * docker-compose (DADOS_DEMO=1); desligado por padrão, para que os testes
     * e quem rodar fora do Docker comecem com o banco vazio.
     */
    public static function dadosDeDemonstracao(): bool
    {
        $valor = getenv('DADOS_DEMO');

        return is_string($valor) && in_array(strtolower(trim($valor)), ['1', 'true', 'sim', 'yes'], true);
    }
}
