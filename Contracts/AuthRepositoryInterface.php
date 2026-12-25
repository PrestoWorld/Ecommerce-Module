<?php

declare(strict_types=1);

namespace PrestoWorld\Modules\Ecommerce\Contracts;

interface AuthRepositoryInterface
{
    public function findApplication(string $appId): ?array;

    public function findToken(string $appId, string $businessId, string $token): ?array;

    public function saveToken(string $appId, string $businessId, string $token, int $expiresAt): void;

    public function touchToken(string $appId, string $businessId, int $now): void;

    public function saveApplication(string $appId, string $secretKey, string $name): void;

    /**
     * Validate and consume a one-time access code for an app.
     * Returns the code record (business_id/permissions/...) or null.
     *
     * @return array<string,mixed>|null
     */
    public function consumeAccessCode(string $appId, string $accessCode): ?array;
}
