<?php

namespace App\Security;

use App\Repository\UserRepository;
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
        private UserRepository $userRepository
    ) {}

    private const PUBLIC_API_ROUTES = [
        '/api/search',
        '/api/doc',
    ];

    public function supports(Request $request): ?bool
    {
        $path = $request->getPathInfo();

        foreach (self::PUBLIC_API_ROUTES as $publicRoute) {
            if (str_starts_with($path, $publicRoute)) {
                return false;
            }
        }

        return str_starts_with($path, '/api/');
    }

    public function authenticate(Request $request): Passport
    {
        $apiToken = $request->query->get('token');

        if (null === $apiToken) {
            $authHeader = $request->headers->get('Authorization');
            if ($authHeader && str_starts_with($authHeader, 'Bearer ')) {
                $apiToken = substr($authHeader, 7);
            }
        }

        if (null === $apiToken) {
            throw new CustomUserMessageAuthenticationException('No API token provided');
        }

        $user = $this->userRepository->findOneBy(['apiToken' => $apiToken]);

        if (!$user) {
            throw new CustomUserMessageAuthenticationException('Invalid API token');
        }

        if (!$user->isVerified()) {
            throw new CustomUserMessageAuthenticationException('User account is not verified');
        }

        return new SelfValidatingPassport(
            new UserBadge($user->getUserIdentifier(), fn() => $user)
        );
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        $data = [
            'error' => 'Authentication failed',
            'message' => $exception->getMessage()
        ];

        return new JsonResponse($data, Response::HTTP_UNAUTHORIZED);
    }
}
