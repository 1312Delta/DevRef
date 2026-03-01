<?php

namespace App\Controller;

use App\Entity\Favorite;
use App\Repository\ContentRepository;
use App\Repository\FavoriteRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class FavoriteController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private FavoriteRepository $favoriteRepository,
        private ContentRepository $contentRepository
    ) {}

    #[Route('/favorite/toggle/{contentId}', name: 'app_favorite_toggle', methods: ['POST'])]
    public function toggle(int $contentId): JsonResponse
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');

        $user = $this->getUser();
        $content = $this->contentRepository->find($contentId);

        if (!$content) {
            return $this->json([
                'success' => false,
                'error' => 'Content not found'
            ], Response::HTTP_NOT_FOUND);
        }

        // Check if already favorited
        $existingFavorite = $this->favoriteRepository->findOneBy([
            'user' => $user,
            'content' => $content
        ]);

        if ($existingFavorite) {
            // Remove favorite
            $this->entityManager->remove($existingFavorite);
            $this->entityManager->flush();

            return $this->json([
                'success' => true,
                'action' => 'removed',
                'isFavorite' => false
            ]);
        } else {
            // Add favorite
            $favorite = new Favorite();
            $favorite->setUser($user);
            $favorite->setContent($content);
            $favorite->setCreatedAt(new \DateTimeImmutable());

            $this->entityManager->persist($favorite);
            $this->entityManager->flush();

            return $this->json([
                'success' => true,
                'action' => 'added',
                'isFavorite' => true
            ]);
        }
    }
}
