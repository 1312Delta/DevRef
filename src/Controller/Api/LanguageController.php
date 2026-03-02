<?php

namespace App\Controller\Api;

use App\Entity\Language;
use App\Repository\LanguageRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/languages')]
class LanguageController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private LanguageRepository $languageRepository
    ) {}

    #[Route('', name: 'api_languages_index', methods: ['GET'])]
    public function index(): JsonResponse
    {
        // GET is allowed for all authenticated users
        $languages = $this->languageRepository->findAll();

        $data = array_map(function (Language $language) {
            return $this->serializeLanguage($language);
        }, $languages);

        return $this->json($data);
    }

    #[Route('/{id}', name: 'api_languages_show', methods: ['GET'])]
    public function show(int $id): JsonResponse
    {
        $language = $this->languageRepository->find($id);

        if (!$language) {
            return $this->json(['error' => 'Language not found'], Response::HTTP_NOT_FOUND);
        }

        return $this->json($this->serializeLanguage($language, true));
    }

    #[Route('', name: 'api_languages_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        // Only contributors and admins can create
        $this->denyAccessUnlessGranted('ROLE_CONTRIBUTOR');

        $data = json_decode($request->getContent(), true);

        if (!isset($data['name'], $data['slug'])) {
            return $this->json(['error' => 'Name and slug are required'], Response::HTTP_BAD_REQUEST);
        }

        $language = new Language();
        $language->setName($data['name']);
        $language->setSlug($data['slug']);
        $language->setDescription($data['description'] ?? null);
        $language->setIsActive($data['is_active'] ?? true);

        $this->entityManager->persist($language);
        $this->entityManager->flush();

        return $this->json(
            $this->serializeLanguage($language),
            Response::HTTP_CREATED
        );
    }

    #[Route('/{id}', name: 'api_languages_update', methods: ['PUT', 'PATCH'])]
    public function update(int $id, Request $request): JsonResponse
    {
        // Only contributors and admins can update
        $this->denyAccessUnlessGranted('ROLE_CONTRIBUTOR');

        $language = $this->languageRepository->find($id);

        if (!$language) {
            return $this->json(['error' => 'Language not found'], Response::HTTP_NOT_FOUND);
        }

        $data = json_decode($request->getContent(), true);

        if (isset($data['name'])) {
            $language->setName($data['name']);
        }
        if (isset($data['slug'])) {
            $language->setSlug($data['slug']);
        }
        if (isset($data['description'])) {
            $language->setDescription($data['description']);
        }
        if (isset($data['is_active'])) {
            $language->setIsActive($data['is_active']);
        }

        $this->entityManager->flush();

        return $this->json($this->serializeLanguage($language));
    }

    #[Route('/{id}', name: 'api_languages_delete', methods: ['DELETE'])]
    public function delete(int $id): JsonResponse
    {
        // Only admins can delete
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $language = $this->languageRepository->find($id);

        if (!$language) {
            return $this->json(['error' => 'Language not found'], Response::HTTP_NOT_FOUND);
        }

        $this->entityManager->remove($language);
        $this->entityManager->flush();

        return $this->json(['message' => 'Language deleted successfully'], Response::HTTP_OK);
    }

    private function serializeLanguage(Language $language, bool $includeSections = false): array
    {
        $data = [
            'id' => $language->getId(),
            'name' => $language->getName(),
            'slug' => $language->getSlug(),
            'description' => $language->getDescription(),
            'is_active' => $language->isActive(),
        ];

        if ($includeSections) {
            $data['sections'] = array_map(function ($section) {
                return [
                    'id' => $section->getId(),
                    'name' => $section->getName(),
                    'slug' => $section->getSlug(),
                    'sort_order' => $section->getSortOrder(),
                ];
            }, $language->getSections()->toArray());
        }

        return $data;
    }
}
