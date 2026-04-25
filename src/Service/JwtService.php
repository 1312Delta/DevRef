<?php

namespace App\Service;

use App\Entity\User;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;

class JwtService
{
    private string $secretKey;
    private string $algorithm = 'HS256';

    public function __construct(string $appSecret)
    {
        $this->secretKey = $appSecret;
    }

    public function generateToken(User $user): string
    {
        $issuedAt = time();
        $expiresAt = $issuedAt + (365 * 24 * 60 * 60);

        $payload = [
            'iat' => $issuedAt,
            'exp' => $expiresAt,
            'sub' => $user->getId(),
            'email' => $user->getEmail(),
            'username' => $user->getUsername(),
            'roles' => $user->getRoles(),
        ];

        return JWT::encode($payload, $this->secretKey, $this->algorithm);
    }

    public function validateToken(string $token): ?array
    {
        try {
            $decoded = JWT::decode($token, new Key($this->secretKey, $this->algorithm));
            return (array) $decoded;
        } catch (\Exception $e) {
            return null;
        }
    }

    public function getUserIdFromToken(string $token): ?int
    {
        $payload = $this->validateToken($token);
        return $payload['sub'] ?? null;
    }

    public function isTokenExpired(string $token): bool
    {
        $payload = $this->validateToken($token);

        if (!$payload) {
            return true;
        }

        return isset($payload['exp']) && $payload['exp'] < time();
    }
}
