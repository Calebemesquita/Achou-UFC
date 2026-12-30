<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use Services\ItemPhotoService;

final class ItemPhotoServiceTest extends TestCase
{
    public function test_allows_an_item_without_a_photo(): void
    {
        self::assertNull((new ItemPhotoService())->resolve([]));
    }

    public function test_rejects_an_unapproved_photo_domain(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new ItemPhotoService())->resolve(['foto_url' => 'https://example.com/image.png']);
    }

    public function test_rejects_a_payload_with_both_photo_sources(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new ItemPhotoService())->resolve([
            'foto_base64' => ['conteudo' => 'invalid'],
            'foto_url' => 'https://images.unsplash.com/photo.png',
        ]);
    }
}
