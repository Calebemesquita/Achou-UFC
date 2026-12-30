<?php

namespace Core;

class Environment
{
    public static function load(string $dir): void
    {
        $processEnvironment = getenv();
        if (is_array($processEnvironment)) {
            foreach ($processEnvironment as $key => $value) {
                if (is_string($key) && is_string($value)) {
                    $_ENV[$key] = $value;
                }
            }
        }

        $path = $dir . '/.env';

        if (!file_exists($path)) {
            return;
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

                if (array_key_exists($key, $_ENV)) {
                    continue;
                }

                $value = trim($value, '"\'');

                putenv(sprintf('%s=%s', $key, $value));
                $_ENV[$key] = $value;
            }
        }
    }
}
