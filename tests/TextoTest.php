<?php

declare(strict_types=1);

use Core\Texto;
use PHPUnit\Framework\TestCase;

final class TextoTest extends TestCase
{
    public function test_preserves_apostrophes(): void
    {
        self::assertSame("Copo d'água", Texto::limpar("Copo d'água"));
    }

    public function test_removes_tags_and_normalizes_whitespace(): void
    {
        self::assertSame('Novo item', Texto::limpar("  <b>Novo</b>\n  item  "));
    }
}
