<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use Validators\ItemValidator;

final class ItemValidatorTest extends TestCase
{
    public function test_rejects_array_values_for_string_fields(): void
    {
        self::assertSame(
            "O campo 'titulo' deve ser uma string.",
            ItemValidator::validatePayload(['titulo' => ['invalid']])
        );
    }

    public function test_accepts_plain_text_and_valid_references(): void
    {
        $payload = [
            'titulo' => "Copo d'água",
            'descricao' => 'Garrafa encontrada perto da biblioteca.',
            'categoria_id' => 1,
            'local_id' => 1,
        ];

        self::assertNull(ItemValidator::validatePayload($payload));
        self::assertNull(ItemValidator::validateTextFields($payload));
    }

    public function test_rejects_titles_that_are_empty_after_tag_removal(): void
    {
        $payload = [
            'titulo' => '<b>x</b>',
            'categoria_id' => 1,
            'local_id' => 1,
        ];

        self::assertSame(
            'O título deve ter entre 3 e 255 caracteres.',
            ItemValidator::validateTextFields($payload)
        );
    }

    public function test_reports_non_string_text_fields_without_throwing(): void
    {
        self::assertSame(
            "O campo 'titulo' deve ser uma string.",
            ItemValidator::validateTextFields([
                'titulo' => ['invalid'],
                'categoria_id' => 1,
                'local_id' => 1,
            ])
        );
    }
}
