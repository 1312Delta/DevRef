<?php

namespace App\Controller;

use App\Form\ProfileFormType;
use App\Repository\FavoriteRepository;
use App\Repository\UserRepository;
use App\Service\JwtService;
use App\Service\MailService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\String\Slugger\SluggerInterface;

class ProfileController extends AbstractController
{
    public function __construct(
        private JwtService $jwtService,
        private FavoriteRepository $favoriteRepository
    ) {}
    #[Route('/profile', name: 'app_profile')]
    public function index(): Response
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');

        $user = $this->getUser();

        return $this->render('profile/index.html.twig', [
            'user' => $user,
        ]);
    }

    #[Route('/profile/edit', name: 'app_profile_edit')]
    public function edit(
        Request $request,
        EntityManagerInterface $entityManager,
        SluggerInterface $slugger,
        MailService $mailService,
        UserRepository $userRepository
    ): Response {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');

        $user = $this->getUser();
        $originalEmail = $user->getEmail();
        $form = $this->createForm(ProfileFormType::class, $user, [
            'original_email' => $originalEmail
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && !$form->isValid()) {
            // Return 422 status code for Turbo to render validation errors
            return $this->render('profile/edit.html.twig', [
                'profileForm' => $form->createView(),
                'user' => $user,
            ], new Response(null, Response::HTTP_UNPROCESSABLE_ENTITY));
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $newEmail = $form->get('email')->getData();

            // Ensure email stays as original (since email field is unmapped)
            $user->setEmail($originalEmail);

            // Check if email has changed
            if ($newEmail !== $originalEmail) {
                // Store the new email as pending and generate verification token
                $user->setPendingEmail($newEmail);
                $user->generateEmailChangeToken();

                // Send verification email to the new address
                $mailService->sendEmailChangeConfirmation(
                    $newEmail,
                    $user->getUsername(),
                    $user->getEmailChangeToken()
                );

                $this->addFlash('success', 'A verification email has been sent to your new email address. Please check your inbox to confirm the change.');
            }

            $profilePictureFile = $form->get('profilePictureFile')->getData();

            if ($profilePictureFile) {
                $originalFilename = pathinfo($profilePictureFile->getClientOriginalName(), PATHINFO_FILENAME);
                $safeFilename = $slugger->slug($originalFilename);
                $newFilename = $safeFilename.'-'.uniqid().'.'.$profilePictureFile->guessExtension();

                try {
                    $profilePictureFile->move(
                        $this->getParameter('profile_pictures_directory'),
                        $newFilename
                    );

                    // Delete old profile picture if exists
                    if ($user->getProfilePicture()) {
                        $oldPicturePath = $this->getParameter('profile_pictures_directory').'/'.$user->getProfilePicture();
                        if (file_exists($oldPicturePath)) {
                            unlink($oldPicturePath);
                        }
                    }

                    $user->setProfilePicture($newFilename);
                } catch (FileException $e) {
                    $this->addFlash('error', 'Error uploading the image. Please try again.');
                }
            }

            $entityManager->flush();

            if ($newEmail === $originalEmail) {
                $this->addFlash('success', 'Profile updated successfully.');
            }

            return $this->redirectToRoute('app_profile');
        }

        return $this->render('profile/edit.html.twig', [
            'profileForm' => $form->createView(),
            'user' => $user,
        ]);
    }

    #[Route('/profile/regenerate-token', name: 'app_profile_regenerate_token', methods: ['POST'])]
    public function regenerateToken(EntityManagerInterface $entityManager): Response
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');

        $user = $this->getUser();

        // Generate JWT token
        $jwtToken = $this->jwtService->generateToken($user);

        // Store the JWT token in the user's apiToken field
        $user->setApiToken($jwtToken);
        $entityManager->flush();

        $this->addFlash('success', 'API Token regenerated successfully.');

        return $this->redirectToRoute('app_profile');
    }

    #[Route('/profile/verify-email-change/{token}', name: 'app_profile_verify_email_change')]
    public function verifyEmailChange(
        string $token,
        EntityManagerInterface $entityManager,
        UserRepository $userRepository
    ): Response {
        $user = $userRepository->findOneBy(['emailChangeToken' => $token]);

        if (!$user) {
            $this->addFlash('error', 'Invalid or expired email change verification link.');
            return $this->redirectToRoute('app_main');
        }

        $pendingEmail = $user->getPendingEmail();

        // Check if the pending email is already in use by another user
        $existingUser = $userRepository->findOneBy(['email' => $pendingEmail]);
        if ($existingUser && $existingUser->getId() !== $user->getId()) {
            // Clear the pending email request since it's no longer valid
            $user->setPendingEmail(null);
            $user->setEmailChangeToken(null);
            $entityManager->flush();

            $this->addFlash('error', 'This email address is already in use by another account. Please request a new email change.');
            return $this->redirectToRoute('app_profile');
        }

        // Update email to the pending email
        $user->setEmail($pendingEmail);
        $user->setPendingEmail(null);
        $user->setEmailChangeToken(null);

        $entityManager->flush();

        $this->addFlash('success', 'Your email address has been updated successfully.');

        return $this->redirectToRoute('app_profile');
    }

    #[Route('/profile/favorites', name: 'app_profile_favorites')]
    public function favorites(): Response
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');

        $user = $this->getUser();
        $favorites = $this->favoriteRepository->findBy(
            ['user' => $user],
            ['id' => 'DESC']
        );

        return $this->render('profile/favorites.html.twig', [
            'user' => $user,
            'favorites' => $favorites,
        ]);
    }

    #[Route('/profile/favorites/remove/{id}', name: 'app_profile_favorites_remove', methods: ['DELETE'])]
    public function removeFavorite(int $id, EntityManagerInterface $entityManager): JsonResponse
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');

        $user = $this->getUser();
        $favorite = $this->favoriteRepository->findOneBy([
            'id' => $id,
            'user' => $user
        ]);

        if (!$favorite) {
            return $this->json([
                'success' => false,
                'error' => 'Favorite not found'
            ], JsonResponse::HTTP_NOT_FOUND);
        }

        $entityManager->remove($favorite);
        $entityManager->flush();

        return $this->json([
            'success' => true,
            'message' => 'Favorite removed successfully'
        ]);
    }
}
