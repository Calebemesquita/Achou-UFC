<?php

namespace Core;

final class Texto
{
    public static function limpar(string $valor): string
    {
        $valor = strip_tags($valor);

        return trim(preg_replace('/\s+/u', ' ', $valor) ?? '');
    }
}
