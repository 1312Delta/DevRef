<?php

namespace App\Controller;

use App\Repository\UserRepository;
use App\Service\MailService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class VerificationController extends AbstractController
{
    public function __construct(
        private UserRepository $userRepository,
        private EntityManagerInterface $entityManager,
        private MailService $mailService
    ) {}

    #[Route('/verify-email/{token}', name: 'app_verify_email')]
    public function verifyEmail(string $token): Response
    {
        $user = $this->userRepository->findOneBy(['verificationToken' => $token]);

        if (!$user) {
            $this->addFlash('error', 'Invalid or expired verification link.');
            return $this->redirectToRoute('app_login');
        }

        if ($user->isVerified()) {
            $this->addFlash('info', 'Your email is already verified. You can log in.');
            return $this->redirectToRoute('app_login');
        }

        // Verify the user
        $user->setIsVerified(true);
        $user->setVerificationToken(null); // Clear the token

        $this->entityManager->flush();

        $this->addFlash('success', 'Email verified successfully! You can now log in.');
        return $this->redirectToRoute('app_login');
    }

    #[Route('/resend-verification', name: 'app_resend_verification')]
    public function resendVerification(Request $request): Response
    {
        if ($request->isMethod('POST')) {
            $email = $request->request->get('email');
            $user = $this->userRepository->findOneBy(['email' => $email]);

            if (!$user) {
                // Don't reveal if email exists or not for security
                $this->addFlash('success', 'If an account exists with that email, a verification link has been sent.');
                return $this->redirectToRoute('app_login');
            }

            if ($user->isVerified()) {
                $this->addFlash('info', 'This account is already verified. You can log in.');
                return $this->redirectToRoute('app_login');
            }

            // Regenerate verification token
            $user->generateVerificationToken();
            $this->entityManager->flush();

            // Send verification email
            try {
                $this->mailService->sendVerificationEmail(
                    $user->getEmail(),
                    $user->getUsername(),
                    $user->getVerificationToken()
                );
                $this->addFlash('success', 'Verification email has been resent. Please check your inbox.');
            } catch (\Exception $e) {
                $this->addFlash('error', 'Failed to send verification email. Please try again later.');
            }

            return $this->redirectToRoute('app_login');
        }

        return $this->render('security/resend_verification.html.twig');
    }
}
