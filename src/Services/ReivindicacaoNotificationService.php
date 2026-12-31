<?php

declare(strict_types=1);

namespace Services;

use Core\Mailer;
use Models\Usuario;

final class ReivindicacaoNotificationService
{
    public function notifyReview(int $studentId, string $status): void
    {
        $student = (new Usuario())->findById($studentId);
        if (!$student) {
            return;
        }

        $safeName = htmlspecialchars($student['nome'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $statusText = $status === 'aprovado' ? 'aprovada' : 'recusada';
        $pickupInstructions = $status === 'aprovado'
            ? '<p>Compareça à Recepção do Campus UFC Quixadá com um documento com foto e informe seu nome e o número do pedido. Você tem 4 horas, contadas a partir desta aprovação, para retirar o item.</p>'
            : '';

        Mailer::enviar(
            $student['email'],
            $student['nome'],
            'Sua reivindicação foi ' . $statusText,
            "<p>Olá, {$safeName}.</p><p>Sua reivindicação foi <strong>{$statusText}</strong>.</p>{$pickupInstructions}"
        );
    }
}
