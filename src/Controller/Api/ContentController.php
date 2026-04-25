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
use OpenApi\Attributes as OA;

#[Route('/api/languages/{languageId}/content')]
#[OA\Tag(name: 'Content')]
class ContentController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ContentRepository $contentRepository,
        private LanguageRepository $languageRepository,
        private SectionRepository $sectionRepository
    ) {}

    #[Route('', name: 'api_content_index', methods: ['GET'])]
    #[OA\Get(
        summary: 'Get all content for a language',
        parameters: [
            new OA\Parameter(name: 'languageId', in: 'path', required: true, description: 'Language ID', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'section_id', in: 'query', required: false, description: 'Filter by section ID', schema: new OA\Schema(type: 'integer'))
        ],
        responses: [
            new OA\Response(response: 200, description: 'Successful response'),
            new OA\Response(response: 404, description: 'Language or section not found')
        ]
    )]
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
    #[OA\Get(
        summary: 'Get a specific content',
        parameters: [
            new OA\Parameter(name: 'languageId', in: 'path', required: true, description: 'Language ID', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'Content ID', schema: new OA\Schema(type: 'integer'))
        ],
        responses: [
            new OA\Response(response: 200, description: 'Successful response'),
            new OA\Response(response: 404, description: 'Not found')
        ]
    )]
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
    #[OA\Post(
        summary: 'Create new content',
        parameters: [
            new OA\Parameter(name: 'languageId', in: 'path', required: true, description: 'Language ID', schema: new OA\Schema(type: 'integer'))
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['title', 'section_id', 'type'],
                properties: [
                    new OA\Property(property: 'title', type: 'string', example: 'Variable Declaration'),
                    new OA\Property(property: 'section_id', type: 'integer', example: 1),
                    new OA\Property(property: 'type', type: 'string', enum: ['syntax', 'example', 'best_practice', 'gotcha'], example: 'syntax'),
                    new OA\Property(property: 'code_example', type: 'string', nullable: true, example: 'let x = 42;'),
                    new OA\Property(property: 'sort_order', type: 'integer', example: 0),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Content created'),
            new OA\Response(response: 400, description: 'Invalid input'),
            new OA\Response(response: 403, description: 'Forbidden - requires ROLE_CONTRIBUTOR'),
            new OA\Response(response: 404, description: 'Language or section not found')
        ]
    )]
    public function create(int $languageId, Request $request): JsonResponse
    {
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
    #[OA\Put(
        summary: 'Update content',
        parameters: [
            new OA\Parameter(name: 'languageId', in: 'path', required: true, description: 'Language ID', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'Content ID', schema: new OA\Schema(type: 'integer'))
        ],
        requestBody: new OA\RequestBody(
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'title', type: 'string'),
                    new OA\Property(property: 'section_id', type: 'integer'),
                    new OA\Property(property: 'type', type: 'string', enum: ['syntax', 'example', 'best_practice', 'gotcha']),
                    new OA\Property(property: 'code_example', type: 'string', nullable: true),
                    new OA\Property(property: 'sort_order', type: 'integer'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Content updated'),
            new OA\Response(response: 400, description: 'Invalid input'),
            new OA\Response(response: 403, description: 'Forbidden - requires ROLE_CONTRIBUTOR'),
            new OA\Response(response: 404, description: 'Not found')
        ]
    )]
    public function update(int $languageId, int $id, Request $request): JsonResponse
    {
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
    #[OA\Delete(
        summary: 'Delete content',
        parameters: [
            new OA\Parameter(name: 'languageId', in: 'path', required: true, description: 'Language ID', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'Content ID', schema: new OA\Schema(type: 'integer'))
        ],
        responses: [
            new OA\Response(response: 200, description: 'Content deleted'),
            new OA\Response(response: 403, description: 'Forbidden - requires ROLE_ADMIN'),
            new OA\Response(response: 404, description: 'Not found')
        ]
    )]
    public function delete(int $languageId, int $id): JsonResponse
    {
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
