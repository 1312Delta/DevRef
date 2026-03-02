<?php

namespace App\Controller\Api;

use App\Entity\Content;
use App\Enum\ContentType;
use App\Repository\ContentRepository;
use App\Repository\LanguageRepository;
use App\Repository\SectionRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/languages/{languageId}/content')]
class ContentController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ContentRepository $contentRepository,
        private LanguageRepository $languageRepository,
        private SectionRepository $sectionRepository
    ) {}

    #[Route('', name: 'api_content_index', methods: ['GET'])]
    public function index(int $languageId, Request $request): JsonResponse
    {
        $language = $this->languageRepository->find($languageId);

        if (!$language) {
            return $this->json(['error' => 'Language not found'], Response::HTTP_NOT_FOUND);
        }

        $sectionId = $request->query->get('section_id');

        if ($sectionId) {
            $section = $this->sectionRepository->findOneBy([
                'id' => $sectionId,
                'language' => $languageId
            ]);

            if (!$section) {
                return $this->json(['error' => 'Section not found'], Response::HTTP_NOT_FOUND);
            }

            $contents = $this->contentRepository->findBy(
                ['section' => $sectionId],
                ['sortOrder' => 'ASC']
            );
        } else {
            $sections = $this->sectionRepository->findBy(['language' => $languageId]);
            $sectionIds = array_map(fn($s) => $s->getId(), $sections);

            $contents = $this->contentRepository->createQueryBuilder('c')
                ->where('c.section IN (:sectionIds)')
                ->setParameter('sectionIds', $sectionIds)
                ->orderBy('c.sortOrder', 'ASC')
                ->getQuery()
                ->getResult();
        }

        $data = array_map(function (Content $content) {
            return $this->serializeContent($content);
        }, $contents);

        return $this->json($data);
    }

    #[Route('/{id}', name: 'api_content_show', methods: ['GET'])]
    public function show(int $languageId, int $id): JsonResponse
    {
        $language = $this->languageRepository->find($languageId);

        if (!$language) {
            return $this->json(['error' => 'Language not found'], Response::HTTP_NOT_FOUND);
        }

        $content = $this->contentRepository->find($id);

        if (!$content || $content->getSection()->getLanguage()->getId() !== $languageId) {
            return $this->json(['error' => 'Content not found'], Response::HTTP_NOT_FOUND);
        }

        return $this->json($this->serializeContent($content, true));
    }

    #[Route('', name: 'api_content_create', methods: ['POST'])]
    public function create(int $languageId, Request $request): JsonResponse
    {
        // Only contributors and admins can create
        $this->denyAccessUnlessGranted('ROLE_CONTRIBUTOR');

        $language = $this->languageRepository->find($languageId);

        if (!$language) {
            return $this->json(['error' => 'Language not found'], Response::HTTP_NOT_FOUND);
        }

        $data = json_decode($request->getContent(), true);

        if (!isset($data['title'], $data['section_id'], $data['type'])) {
            return $this->json(['error' => 'Title, section_id, and type are required'], Response::HTTP_BAD_REQUEST);
        }

        $section = $this->sectionRepository->findOneBy([
            'id' => $data['section_id'],
            'language' => $languageId
        ]);

        if (!$section) {
            return $this->json(['error' => 'Section not found'], Response::HTTP_NOT_FOUND);
        }

        try {
            $contentType = ContentType::from($data['type']);
        } catch (\ValueError $e) {
            return $this->json(['error' => 'Invalid content type'], Response::HTTP_BAD_REQUEST);
        }

        $content = new Content();
        $content->setTitle($data['title']);
        $content->setType($contentType);
        $content->setCodeExample($data['code_example'] ?? null);
        $content->setSortOrder($data['sort_order'] ?? 0);
        $content->setSection($section);

        $this->entityManager->persist($content);
        $this->entityManager->flush();

        return $this->json(
            $this->serializeContent($content),
            Response::HTTP_CREATED
        );
    }

    #[Route('/{id}', name: 'api_content_update', methods: ['PUT', 'PATCH'])]
    public function update(int $languageId, int $id, Request $request): JsonResponse
    {
        // Only contributors and admins can update
        $this->denyAccessUnlessGranted('ROLE_CONTRIBUTOR');

        $language = $this->languageRepository->find($languageId);

        if (!$language) {
            return $this->json(['error' => 'Language not found'], Response::HTTP_NOT_FOUND);
        }

        $content = $this->contentRepository->find($id);

        if (!$content || $content->getSection()->getLanguage()->getId() !== $languageId) {
            return $this->json(['error' => 'Content not found'], Response::HTTP_NOT_FOUND);
        }

        $data = json_decode($request->getContent(), true);

        if (isset($data['title'])) {
            $content->setTitle($data['title']);
        }
        if (isset($data['type'])) {
            try {
                $contentType = ContentType::from($data['type']);
                $content->setType($contentType);
            } catch (\ValueError $e) {
                return $this->json(['error' => 'Invalid content type'], Response::HTTP_BAD_REQUEST);
            }
        }
        if (isset($data['code_example'])) {
            $content->setCodeExample($data['code_example']);
        }
        if (isset($data['sort_order'])) {
            $content->setSortOrder($data['sort_order']);
        }
        if (isset($data['section_id'])) {
            $section = $this->sectionRepository->findOneBy([
                'id' => $data['section_id'],
                'language' => $languageId
            ]);

            if (!$section) {
                return $this->json(['error' => 'Section not found'], Response::HTTP_NOT_FOUND);
            }

            $content->setSection($section);
        }

        $this->entityManager->flush();

        return $this->json($this->serializeContent($content));
    }

    #[Route('/{id}', name: 'api_content_delete', methods: ['DELETE'])]
    public function delete(int $languageId, int $id): JsonResponse
    {
        // Only admins can delete
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $language = $this->languageRepository->find($languageId);

        if (!$language) {
            return $this->json(['error' => 'Language not found'], Response::HTTP_NOT_FOUND);
        }

        $content = $this->contentRepository->find($id);

        if (!$content || $content->getSection()->getLanguage()->getId() !== $languageId) {
            return $this->json(['error' => 'Content not found'], Response::HTTP_NOT_FOUND);
        }

        $this->entityManager->remove($content);
        $this->entityManager->flush();

        return $this->json(['message' => 'Content deleted successfully'], Response::HTTP_OK);
    }

    private function serializeContent(Content $content, bool $includeDetails = false): array
    {
        $data = [
            'id' => $content->getId(),
            'title' => $content->getTitle(),
            'type' => $content->getType()->value,
            'sort_order' => $content->getSortOrder(),
            'section_id' => $content->getSection()?->getId(),
        ];

        if ($includeDetails) {
            $data['code_example'] = $content->getCodeExample();
            $data['tags'] = array_map(function ($tag) {
                return [
                    'id' => $tag->getId(),
                    'name' => $tag->getName(),
                ];
            }, $content->getTags()->toArray());
        }

        return $data;
    }
}
