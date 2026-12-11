<?php

declare(strict_types=1);

namespace App\Utils;

use flight\Session;

final class CsrfToken
{
    /** @var Session */
    private $session;

    public function __construct(Session $session)
    {
        $this->session = $session;
    }

    public function get(): string
    {
        $token = $this->session->get('csrf_token');
        if (is_string($token) && preg_match('/^[a-f0-9]{64}$/', $token) === 1) {
            return $token;
        }

        return $this->rotate();
    }

    public function isValid(string $token): bool
    {
        $expected = $this->session->get('csrf_token');

        return is_string($expected)
            && $token !== ''
            && hash_equals($expected, $token);
    }

    public function rotate(): string
    {
        $token = bin2hex(random_bytes(32));
        $this->session->set('csrf_token', $token);

        return $token;
    }
}
