<?php

declare(strict_types=1);

namespace App\Http;

use App\Domain\Usuario;

/** Usuário em JSON. O hash da senha nunca sai. */
final class UsuarioPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function toArray(Usuario $usuario): array
    {
        return [
            'id' => $usuario->id,
            'email' => $usuario->email,
            'perfil' => $usuario->perfil->value,
            'perfil_rotulo' => $usuario->perfil->rotulo(),
            'funcionario' => $usuario->funcionarioId === null ? null : [
                'id' => $usuario->funcionarioId,
                'nome' => $usuario->funcionarioNome,
                'departamento_id' => $usuario->departamentoId,
                'desligado' => $usuario->funcionarioDesligado,
            ],
            'ativo' => $usuario->ativo,
        ];
    }
}
