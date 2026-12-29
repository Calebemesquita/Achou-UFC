<?php

namespace Core;

use Exception;

class Environment
{
    /**
     * Carrega as variáveis do arquivo .env para o ambiente global do PHP
     */
    public static function load(string $dir): void
    {
        $path = $dir . '/.env';

        if (!file_exists($path)) {
            throw new Exception("Arquivo .env não encontrado. Crie um baseado no .env.example.");
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        foreach ($lines as $line) {
            $line = trim($line);

            if (strpos($line, '#') === 0) {
                continue;
            }

            if (strpos($line, '=') !== false) {
                list($key, $value) = explode('=', $line, 2);

                $key = trim($key);
                $value = trim($value);

                if (getenv($key) !== false || array_key_exists($key, $_ENV)) {
                    continue;
                }

                $value = trim($value, '"\'');

                putenv(sprintf('%s=%s', $key, $value));
                $_ENV[$key] = $value;
            }
        }
    }
}
