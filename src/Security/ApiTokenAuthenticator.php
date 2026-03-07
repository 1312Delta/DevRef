<?php

namespace App\Security;

use App\Repository\UserRepository;
use App\Service\JwtService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;

class ApiTokenAuthenticator extends AbstractAuthenticator
{
    public function __construct(
        private UserRepository $userRepository,
        private JwtService $jwtService
    ) {}

    private const PUBLIC_API_ROUTES = [
        '/api/search',
    ];

    public function supports(Request $request): ?bool
    {
        $path = $request->getPathInfo();

        // Skip authentication for public API routes
        foreach (self::PUBLIC_API_ROUTES as $publicRoute) {
            if (str_starts_with($path, $publicRoute)) {
                return false;
            }
        }

        // Only authenticate other API routes
        return str_starts_with($path, '/api/');
    }

    public function authenticate(Request $request): Passport
    {
        // Check for JWT token in Authorization header
        $authHeader = $request->headers->get('Authorization');

        if (null === $authHeader) {
            // Check for token in query parameter (fallback)
            $authHeader = $request->query->get('token');
            if ($authHeader) {
                $authHeader = 'Bearer ' . $authHeader;
            }
        }

        if (null === $authHeader) {
            throw new CustomUserMessageAuthenticationException('No API token provided');
        }

        // Remove "Bearer " prefix if present
        $jwtToken = $authHeader;
        if (str_starts_with($authHeader, 'Bearer ')) {
            $jwtToken = substr($authHeader, 7);
        }

        return new SelfValidatingPassport(
            new UserBadge($jwtToken, function ($token) {
                // Validate JWT token
                $payload = $this->jwtService->validateToken($token);

                if (!$payload) {
                    throw new CustomUserMessageAuthenticationException('Invalid or expired JWT token');
                }

                // Get user ID from token
                $userId = $payload['sub'] ?? null;

                if (!$userId) {
                    throw new CustomUserMessageAuthenticationException('Invalid token payload');
                }

                // Load user from database
                $user = $this->userRepository->find($userId);

                if (!$user) {
                    throw new CustomUserMessageAuthenticationException('User not found');
                }

                if (!$user->isVerified()) {
                    throw new CustomUserMessageAuthenticationException('User account is not verified');
                }

                return $user;
            })
        );
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        // On success, let the request continue
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        $data = [
            'error' => 'Authentication failed',
            'message' => strtr($exception->getMessageKey(), $exception->getMessageData())
        ];

        return new JsonResponse($data, Response::HTTP_UNAUTHORIZED);
    }
}
