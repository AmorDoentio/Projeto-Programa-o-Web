<?php

declare(strict_types=1);

namespace App\Http;

use App\Exception\HttpException;
use JsonException;

/**
 * Encapsula os dados da requisição HTTP, evitando uso direto de $_SERVER
 * e php://input espalhado pelo código.
 */
final class Request
{
    /**
     * @param array<string, string> $headers
     * @param array<string, mixed>  $query
     */
    private function __construct(
        private readonly string $method,
        private readonly string $path,
        private readonly array $headers,
        private readonly string $rawBody,
        private readonly array $query = [],
    ) {
    }

    public static function fromGlobals(): self
    {
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = (string) (parse_url($uri, PHP_URL_PATH) ?: '/');
        parse_str((string) (parse_url($uri, PHP_URL_QUERY) ?? ''), $query);

        return new self(
            strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')),
            $path === '/' ? $path : rtrim($path, '/'),
            self::headersFromServer($_SERVER),
            (string) file_get_contents('php://input'),
            $query,
        );
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    /**
     * Parâmetros da query string (?busca=ana&pagina=2). Um parâmetro repetido
     * com colchetes (?pagina[]=1) chega como lista, e quem lê decide recusar.
     *
     * @return array<string, mixed>
     */
    public function query(): array
    {
        return $this->query;
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    /** Valor de um cookie, lido do cabeçalho Cookie. */
    public function cookie(string $nome): ?string
    {
        foreach (explode(';', $this->header('cookie') ?? '') as $par) {
            [$chave, $valor] = array_pad(explode('=', trim($par), 2), 2, '');

            if ($chave === $nome) {
                return rawurldecode($valor);
            }
        }

        return null;
    }

    /** HTTPS de verdade ou atrás de um proxy que avisa (X-Forwarded-Proto). */
    public function seguro(): bool
    {
        return strtolower((string) $this->header('x-forwarded-proto')) === 'https'
            || (($_SERVER['HTTPS'] ?? '') !== '' && ($_SERVER['HTTPS'] ?? '') !== 'off');
    }

    /**
     * @return array<string, mixed>
     */
    public function json(): array
    {
        $this->exigirJson();

        if (trim($this->rawBody) === '') {
            return [];
        }

        try {
            // Decodifica sem "assoc" para distinguir objeto ({}) de lista ([]):
            // com assoc=true os dois viram array e uma lista passaria como
            // "objeto sem campos".
            $decoded = json_decode($this->rawBody, false, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new HttpException(400, 'invalid_json', 'O corpo da requisição não é um JSON válido.');
        }

        if (!$decoded instanceof \stdClass) {
            throw new HttpException(400, 'invalid_json', 'O corpo da requisição deve ser um objeto JSON.');
        }

        return json_decode($this->rawBody, true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * Recusa corpo que não foi anunciado como JSON.
     * 415 e não 400: o texto pode estar perfeito, o tipo é que não foi dito.
     */
    private function exigirJson(): void
    {
        $tipo = $this->headers['content-type'] ?? '';

        if (stripos($tipo, 'application/json') === false) {
            throw new HttpException(
                415,
                'unsupported_media_type',
                'Envie o corpo com Content-Type: application/json.',
            );
        }
    }

    /**
     * @param array<string, mixed> $server
     * @return array<string, string>
     */
    private static function headersFromServer(array $server): array
    {
        $headers = [];

        foreach ($server as $key => $value) {
            if (!str_starts_with($key, 'HTTP_')) {
                continue;
            }

            $name = strtolower(str_replace('_', '-', substr($key, 5)));
            $headers[$name] = (string) $value;
        }

        if (isset($server['CONTENT_TYPE'])) {
            $headers['content-type'] = (string) $server['CONTENT_TYPE'];
        }

        return $headers;
    }
}
