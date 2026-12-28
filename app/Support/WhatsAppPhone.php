<?php

namespace App\Support;

class WhatsAppPhone
{
    public static function normalize(?string $phone): ?string
    {
        $number = preg_replace('/[\s()\-]/', '', $phone ?? '');

        if (preg_match('/^(?:809|829|849)[0-9]{7}$/D', $number)) {
            return '1'.$number;
        }

        if (preg_match('/^1(?:809|829|849)[0-9]{7}$/D', $number)) {
            return $number;
        }

        return preg_match('/^\+[1-9][0-9]{7,14}$/D', $number) ? substr($number, 1) : null;
    }
}
