<?php

declare(strict_types=1);

namespace Core;

use RuntimeException;

final class LocalPhotoStorage
{
    private const PUBLIC_PREFIX = '/uploads/items/';

    public static function upload(string $content, string $filename): string
    {
        if (!preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/i', $filename)) {
            throw new RuntimeException('Nome de arquivo de foto inválido.');
        }

        $directory = self::configuredDirectory();
        if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
            throw new RuntimeException('Não foi possível criar o diretório de fotos.');
        }

        if (!is_writable($directory)) {
            throw new RuntimeException('O diretório de fotos não permite gravação.');
        }

        $path = rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $filename;
        $stream = @fopen($path, 'xb');
        if ($stream === false) {
            throw new RuntimeException('Não foi possível criar o arquivo de foto.');
        }

        try {
            $length = strlen($content);
            $offset = 0;
            while ($offset < $length) {
                $written = fwrite($stream, substr($content, $offset));
                if ($written === false || $written === 0) {
                    throw new RuntimeException('Não foi possível gravar o arquivo de foto completo.');
                }
                $offset += $written;
            }

            if (!fflush($stream)) {
                throw new RuntimeException('Não foi possível finalizar a gravação da foto.');
            }
        } catch (RuntimeException $exception) {
            fclose($stream);
            @unlink($path);
            throw $exception;
        }

        fclose($stream);
        @chmod($path, 0644);

        return self::PUBLIC_PREFIX . rawurlencode($filename);
    }

    private static function configuredDirectory(): string
    {
        $configured = $_ENV['ITEM_PHOTO_DIRECTORY'] ?? getenv('ITEM_PHOTO_DIRECTORY');
        if (is_string($configured) && trim($configured) !== '') {
            return rtrim(trim($configured), DIRECTORY_SEPARATOR);
        }

        return dirname(__DIR__, 2) . '/public/uploads/items';
    }
}
