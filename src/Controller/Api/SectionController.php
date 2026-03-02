<?php

namespace App\Controller\Api;

use App\Entity\Section;
use App\Repository\LanguageRepository;
use App\Repository\SectionRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/languages/{languageId}/sections')]
class SectionController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private SectionRepository $sectionRepository,
        private LanguageRepository $languageRepository
    ) {}

    #[Route('', name: 'api_sections_index', methods: ['GET'])]
    public function index(int $languageId): JsonResponse
    {
        $language = $this->languageRepository->find($languageId);

        if (!$language) {
            return $this->json(['error' => 'Language not found'], Response::HTTP_NOT_FOUND);
        }

        $sections = $this->sectionRepository->findBy(
            ['language' => $languageId],
            ['sortOrder' => 'ASC']
        );

        $data = array_map(function (Section $section) {
            return $this->serializeSection($section);
        }, $sections);

        return $this->json($data);
    }

    #[Route('/{id}', name: 'api_sections_show', methods: ['GET'])]
    public function show(int $languageId, int $id): JsonResponse
    {
        $language = $this->languageRepository->find($languageId);

        if (!$language) {
            return $this->json(['error' => 'Language not found'], Response::HTTP_NOT_FOUND);
        }

        $section = $this->sectionRepository->findOneBy([
            'id' => $id,
            'language' => $languageId
        ]);

        if (!$section) {
            return $this->json(['error' => 'Section not found'], Response::HTTP_NOT_FOUND);
        }

        return $this->json($this->serializeSection($section, true));
    }

    #[Route('', name: 'api_sections_create', methods: ['POST'])]
    public function create(int $languageId, Request $request): JsonResponse
    {
        // Only contributors and admins can create
        $this->denyAccessUnlessGranted('ROLE_CONTRIBUTOR');

        $language = $this->languageRepository->find($languageId);

        if (!$language) {
            return $this->json(['error' => 'Language not found'], Response::HTTP_NOT_FOUND);
        }

        $data = json_decode($request->getContent(), true);

        if (!isset($data['name'], $data['slug'])) {
            return $this->json(['error' => 'Name and slug are required'], Response::HTTP_BAD_REQUEST);
        }

        $section = new Section();
        $section->setName($data['name']);
        $section->setSlug($data['slug']);
        $section->setSortOrder($data['sort_order'] ?? 0);
        $section->setLanguage($language);

        $this->entityManager->persist($section);
        $this->entityManager->flush();

        return $this->json(
            $this->serializeSection($section),
            Response::HTTP_CREATED
        );
    }

    #[Route('/{id}', name: 'api_sections_update', methods: ['PUT', 'PATCH'])]
    public function update(int $languageId, int $id, Request $request): JsonResponse
    {
        // Only contributors and admins can update
        $this->denyAccessUnlessGranted('ROLE_CONTRIBUTOR');

        $language = $this->languageRepository->find($languageId);

        if (!$language) {
            return $this->json(['error' => 'Language not found'], Response::HTTP_NOT_FOUND);
        }

        $section = $this->sectionRepository->findOneBy([
            'id' => $id,
            'language' => $languageId
        ]);

        if (!$section) {
            return $this->json(['error' => 'Section not found'], Response::HTTP_NOT_FOUND);
        }

        $data = json_decode($request->getContent(), true);

        if (isset($data['name'])) {
            $section->setName($data['name']);
        }
        if (isset($data['slug'])) {
            $section->setSlug($data['slug']);
        }
        if (isset($data['sort_order'])) {
            $section->setSortOrder($data['sort_order']);
        }

        $this->entityManager->flush();

        return $this->json($this->serializeSection($section));
    }

    #[Route('/{id}', name: 'api_sections_delete', methods: ['DELETE'])]
    public function delete(int $languageId, int $id): JsonResponse
    {
        // Only admins can delete
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $language = $this->languageRepository->find($languageId);

        if (!$language) {
            return $this->json(['error' => 'Language not found'], Response::HTTP_NOT_FOUND);
        }

        $section = $this->sectionRepository->findOneBy([
            'id' => $id,
            'language' => $languageId
        ]);

        if (!$section) {
            return $this->json(['error' => 'Section not found'], Response::HTTP_NOT_FOUND);
        }

        $this->entityManager->remove($section);
        $this->entityManager->flush();

        return $this->json(['message' => 'Section deleted successfully'], Response::HTTP_OK);
    }

    private function serializeSection(Section $section, bool $includeContents = false): array
    {
        $data = [
            'id' => $section->getId(),
            'name' => $section->getName(),
            'slug' => $section->getSlug(),
            'sort_order' => $section->getSortOrder(),
            'language_id' => $section->getLanguage()?->getId(),
        ];

        if ($includeContents) {
            $data['contents'] = array_map(function ($content) {
                return [
                    'id' => $content->getId(),
                    'title' => $content->getTitle(),
                    'type' => $content->getType()->value,
                    'sort_order' => $content->getSortOrder(),
                ];
            }, $section->getContents()->toArray());
        }

        return $data;
    }
}
