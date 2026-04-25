<?php

namespace App\Controller\Api;

use App\Entity\Language;
use App\Repository\LanguageRepository;
use Doctrine\ORM\EntityManagerInterface;
use Nelmio\ApiDocBundle\Annotation\Model;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use OpenApi\Attributes as OA;

#[Route('/api/languages')]
#[OA\Tag(name: 'Languages')]
class LanguageController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private LanguageRepository $languageRepository
    ) {}

    #[Route('', name: 'api_languages_index', methods: ['GET'])]
    #[OA\Get(
        description: 'Returns a list of all programming languages',
        summary: 'Get all languages',
        responses: [
            new OA\Response(
                response: 200,
                description: 'Successful response',
                content: new OA\JsonContent(
                    type: 'array',
                    items: new OA\Items(properties: [
                        new OA\Property(property: 'id', type: 'integer', example: 1),
                        new OA\Property(property: 'name', type: 'string', example: 'PHP'),
                        new OA\Property(property: 'slug', type: 'string', example: 'php'),
                        new OA\Property(property: 'description', type: 'string', nullable: true, example: 'A popular server-side scripting language'),
                        new OA\Property(property: 'is_active', type: 'boolean', example: true),
                    ], type: 'object')
                )
            )
        ]
    )]
    public function index(): JsonResponse
    {
        $languages = $this->languageRepository->findAll();

        $data = array_map(function (Language $language) {
            return $this->serializeLanguage($language);
        }, $languages);

        return $this->json($data);
    }

    #[Route('/{id}', name: 'api_languages_show', methods: ['GET'])]
    #[OA\Get(
        summary: 'Get a specific language',
        description: 'Returns details of a specific programming language by ID',
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'Language ID', schema: new OA\Schema(type: 'integer'))
        ],
        responses: [
            new OA\Response(response: 200, description: 'Successful response'),
            new OA\Response(response: 404, description: 'Language not found')
        ]
    )]
    public function show(int $id): JsonResponse
    {
        $language = $this->languageRepository->find($id);

        if (!$language) {
            return $this->json(['error' => 'Language not found'], Response::HTTP_NOT_FOUND);
        }

        return $this->json($this->serializeLanguage($language, true));
    }

    #[Route('', name: 'api_languages_create', methods: ['POST'])]
    #[OA\Post(
        summary: 'Create a new language',
        description: 'Creates a new programming language (requires ROLE_CONTRIBUTOR)',
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'slug'],
                properties: [
                    new OA\Property(property: 'name', type: 'string', example: 'Python'),
                    new OA\Property(property: 'slug', type: 'string', example: 'python'),
                    new OA\Property(property: 'description', type: 'string', nullable: true, example: 'A high-level programming language'),
                    new OA\Property(property: 'is_active', type: 'boolean', example: true),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Language created'),
            new OA\Response(response: 400, description: 'Invalid input'),
            new OA\Response(response: 403, description: 'Forbidden - requires ROLE_CONTRIBUTOR')
        ]
    )]
    public function create(Request $request): JsonResponse
    {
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
    #[OA\Put(
        summary: 'Update a language',
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'Language ID', schema: new OA\Schema(type: 'integer'))
        ],
        requestBody: new OA\RequestBody(
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'name', type: 'string', example: 'PHP'),
                    new OA\Property(property: 'slug', type: 'string', example: 'php'),
                    new OA\Property(property: 'description', type: 'string', nullable: true, example: 'A popular server-side scripting language'),
                    new OA\Property(property: 'is_active', type: 'boolean', example: true),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Language updated'),
            new OA\Response(response: 400, description: 'Invalid input'),
            new OA\Response(response: 403, description: 'Forbidden - requires ROLE_CONTRIBUTOR'),
            new OA\Response(response: 404, description: 'Language not found')
        ]
    )]
    public function update(int $id, Request $request): JsonResponse
    {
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
    #[OA\Delete(
        summary: 'Delete a language',
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'Language ID', schema: new OA\Schema(type: 'integer'))
        ],
        responses: [
            new OA\Response(response: 200, description: 'Language deleted'),
            new OA\Response(response: 403, description: 'Forbidden - requires ROLE_ADMIN'),
            new OA\Response(response: 404, description: 'Language not found')
        ]
    )]
    public function delete(int $id): JsonResponse
    {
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
