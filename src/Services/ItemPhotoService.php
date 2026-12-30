<?php

declare(strict_types=1);

namespace Services;

use Core\LocalPhotoStorage;
use InvalidArgumentException;

final class ItemPhotoService
{
    private const MAX_BYTES = 5242880;
    private const MAX_DIMENSION = 8000;
    private const MIME_TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    private const ALLOWED_DOMAINS = [
        'images.unsplash.com',
        'plus.unsplash.com',
        'raw.githubusercontent.com',
        'githubusercontent.com',
        'i.imgur.com',
        'imgur.com',
        'placehold.co',
        'picsum.photos',
    ];

    public function resolve(array $data): ?string
    {
        $hasFile = isset($data['foto_base64']) && is_array($data['foto_base64']);
        $hasUrl = is_string($data['foto_url'] ?? null) && trim($data['foto_url']) !== '';

        if ($hasFile && $hasUrl) {
            throw new InvalidArgumentException('Envie uma foto por arquivo ou por URL, não os dois.');
        }

        if ($hasFile) {
            return $this->uploadBase64($data['foto_base64']);
        }

        $photoUrl = $this->validateUrl($data['foto_url'] ?? null);
        if ($photoUrl === false) {
            throw new InvalidArgumentException('A URL da foto é inválida ou o domínio não é permitido.');
        }

        return $photoUrl;
    }

    private function validateUrl(?string $rawUrl): string|null|false
    {
        if (empty($rawUrl)) {
            return null;
        }

        $cleanUrl = trim($rawUrl);
        if (preg_match('~\A/uploads/items/[a-f0-9]{32}\.(?:jpg|png|webp)\z~i', $cleanUrl)) {
            return $cleanUrl;
        }

        $cleanUrl = filter_var($cleanUrl, FILTER_SANITIZE_URL);
        if (!filter_var($cleanUrl, FILTER_VALIDATE_URL)) {
            return false;
        }

        $scheme = strtolower(parse_url($cleanUrl, PHP_URL_SCHEME) ?? '');
        if (!in_array($scheme, ['http', 'https'], true) || strlen($cleanUrl) > 2048) {
            return false;
        }

        $host = strtolower(parse_url($cleanUrl, PHP_URL_HOST) ?? '');
        $allowed = false;
        foreach (self::ALLOWED_DOMAINS as $domain) {
            if ($host === $domain || str_ends_with($host, '.' . $domain)) {
                $allowed = true;
                break;
            }
        }

        if (!$allowed) {
            return false;
        }

        $ip = gethostbyname($host);
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }

        return $cleanUrl;
    }

    private function uploadBase64(array $photo): string
    {
        $content = $photo['conteudo'] ?? '';
        if (!is_string($content) || trim($content) === '') {
            throw new InvalidArgumentException('Arquivo de foto inválido.');
        }

        if (preg_match('/^data:(?<mime>[-\w.]+\/[\w.+-]+);base64,(?<data>.+)$/s', $content, $matches)) {
            $content = $matches['data'];
        }

        $content = preg_replace('/\s+/', '', $content) ?? '';
        if ($content === '' || strlen($content) > (int) ceil(self::MAX_BYTES * 1.37)) {
            throw new InvalidArgumentException('A foto deve ter no máximo 5MB.');
        }

        $binary = base64_decode($content, true);
        if ($binary === false || strlen($binary) > self::MAX_BYTES) {
            throw new InvalidArgumentException('Arquivo de foto inválido ou maior que 5MB.');
        }

        $mimeType = (new \finfo(FILEINFO_MIME_TYPE))->buffer($binary) ?: '';
        if (!array_key_exists($mimeType, self::MIME_TYPES)) {
            throw new InvalidArgumentException('Formato de foto inválido. Use PNG, JPEG ou WebP.');
        }

        $dimensions = @getimagesizefromstring($binary);
        if ($dimensions === false || ($dimensions['mime'] ?? '') !== $mimeType) {
            throw new InvalidArgumentException('Arquivo de foto inválido.');
        }

        if ($dimensions[0] < 1 || $dimensions[1] < 1
            || $dimensions[0] > self::MAX_DIMENSION
            || $dimensions[1] > self::MAX_DIMENSION) {
            throw new InvalidArgumentException('Dimensões da foto inválidas.');
        }

        $extension = self::MIME_TYPES[$mimeType];
        $filename = bin2hex(random_bytes(16)) . '.' . $extension;

        return LocalPhotoStorage::upload($binary, $filename);
    }
}
