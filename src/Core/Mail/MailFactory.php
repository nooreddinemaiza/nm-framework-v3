<?php

declare(strict_types=1);

namespace Core\Mail;

/**
 * Factory pour construire un email à la volée sans créer de classe Mailable dédiée.
 * Usage typique : emails simples, ponctuels, ou dont le contenu est décidé au runtime.
 *
 * Pour un email récurrent avec une vraie logique métier (facture, relance...),
 * préférer une classe Mailable dédiée — plus lisible et testable.
 */
final class MailFactory
{
    public static function make(): GenericMailable
    {
        return new GenericMailable();
    }
}