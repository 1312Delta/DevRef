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
        // Use the APP_SECRET as the JWT secret key
        $this->secretKey = $appSecret;
    }

    /**
     * Generate a JWT token for a user
     */
    public function generateToken(User $user): string
    {
        $issuedAt = time();
        $expiresAt = $issuedAt + (365 * 24 * 60 * 60); // 1 year expiration

        $payload = [
            'iat' => $issuedAt,              // Issued at
            'exp' => $expiresAt,             // Expires at
            'sub' => $user->getId(),         // Subject (user ID)
            'email' => $user->getEmail(),    // User email
            'username' => $user->getUsername(), // Username
            'roles' => $user->getRoles(),    // User roles
        ];

        return JWT::encode($payload, $this->secretKey, $this->algorithm);
    }

    /**
     * Decode and validate a JWT token
     * Returns the payload as an associative array
     */
    public function validateToken(string $token): ?array
    {
        try {
            $decoded = JWT::decode($token, new Key($this->secretKey, $this->algorithm));
            return (array) $decoded;
        } catch (\Exception $e) {
            // Token is invalid or expired
            return null;
        }
    }

    /**
     * Get user ID from token
     */
    public function getUserIdFromToken(string $token): ?int
    {
        $payload = $this->validateToken($token);
        return $payload['sub'] ?? null;
    }

    /**
     * Check if token is expired
     */
    public function isTokenExpired(string $token): bool
    {
        $payload = $this->validateToken($token);

        if (!$payload) {
            return true;
        }

        return isset($payload['exp']) && $payload['exp'] < time();
    }
}
