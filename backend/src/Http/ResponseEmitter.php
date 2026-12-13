<?php

declare(strict_types=1);

namespace App\Http;

use JsonException;

final class ResponseEmitter
{
    public static function emit(Response $response): void
    {
        // Serializa ANTES de enviar qualquer cabeçalho: se o JSON falhar, ainda
        // dá tempo de trocar a resposta por um 500, em vez de mandar um 200 vazio.
        $corpo = self::serializar($response);

        if ($corpo === null) {
            $response = new Response(500, [], ['Content-Type' => 'application/json; charset=utf-8'] + $response->headers);
            $corpo = '{"error":{"code":"internal_error","message":"Erro interno do servidor."}}';
        }

        http_response_code($response->status);
        header('X-Content-Type-Options: nosniff');

        foreach ($response->headers as $name => $value) {
            header($name . ': ' . $value);
        }

        if ($response->omitirCorpo) {
            return;
        }

        echo $corpo;
    }

    /**
     * Corpo pronto para envio: string vazia para 204, null quando o JSON falha.
     */
    public static function serializar(Response $response): ?string
    {
        if ($response->status === 204) {
            return '';
        }

        try {
            return json_encode(
                $response->body,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
            );
        } catch (JsonException $exception) {
            error_log('[api] Falha ao serializar resposta: ' . $exception->getMessage());

            return null;
        }
    }
}
