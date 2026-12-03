<?php

declare(strict_types=1);

namespace Core\Mail;

/**
 * Mailable générique : pour les envois simples/ponctuels qui ne justifient pas
 * une classe dédiée. build() ne fait rien de spécial, tout est déjà configuré
 * via le constructeur (voir MailFactory).
 */
final class GenericMailable extends Mailable
{
    public function build(): void
    {
        // Rien à faire : from/to/subject/view/html/text sont déjà appliqués
        // par MailFactory avant que ce Mailable ne soit envoyé.
    }
}