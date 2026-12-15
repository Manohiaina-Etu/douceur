<?php

declare(strict_types=1);

namespace App\api;

use flight\Engine;

class Reponse
{
    /** @var Engine */
    private $app;

    public function __construct(Engine $app)
    {
        $this->app = $app;
    }

    /**
     * @param array<array-key,mixed> $data
     */
    public function ok(array $data, int $code = 200): void
    {
        $this->app->json($data, $code, true, 'utf-8', JSON_PRETTY_PRINT);
    }

    public function erreur(string $message, int $code): void
    {
        $this->ok(['erreur' => $message], $code);
    }
}