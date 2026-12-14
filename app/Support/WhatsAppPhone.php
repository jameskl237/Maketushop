<?php

namespace App\Support;

/**
 * Validation légère d'un numéro WhatsApp.
 *
 * WhatsApp exige un numéro mobile au format international. On vérifie un E.164
 * plausible (8 à 15 chiffres) plutôt qu'un pattern pays par pays : la liste
 * de pays du sélecteur côté front couvre déjà l'indicatif.
 */
class WhatsAppPhone
{
    public static function normalize(?string $phone, ?string $defaultCountry = null): string
    {
        $e164 = PhoneNumber::toE164($phone, $defaultCountry);

        return $e164 === '' ? '' : $e164;
    }

    public static function isValid(?string $phone, ?string $defaultCountry = null): bool
    {
        $e164 = self::normalize($phone, $defaultCountry);

        return $e164 !== '' && preg_match('/^\+[1-9]\d{7,14}$/', $e164) === 1;
    }
}
