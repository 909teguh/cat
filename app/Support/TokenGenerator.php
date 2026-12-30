<?php

namespace App\Support;

final class TokenGenerator
{
    public function token(): string
    {
        $alphabet = (string) config('exam.token_alphabet');
        $length = (int) config('exam.token_length');
        $token = '';

        for ($i = 0; $i < $length; $i++) {
            $token .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $token;
    }

    public function pin(): string
    {
        $length = (int) config('exam.pin_length');
        $pin = '';

        for ($i = 0; $i < $length; $i++) {
            $pin .= (string) random_int(0, 9);
        }

        return $pin;
    }

    public function normalizeToken(string $token): string
    {
        return strtoupper(trim($token));
    }

    public function hashToken(string $token): string
    {
        return hash_hmac('sha256', $this->normalizeToken($token), (string) config('app.key'));
    }
}
