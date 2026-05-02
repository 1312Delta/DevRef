<?php

namespace App\Controller\Api;

use App\Repository\SearchRepository;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api')]
#[OA\Tag(name: 'Search')]
class SearchController extends AbstractController
{
    public function __construct(
        private readonly SearchRepository $searchRepository
    ) {}

    #[Route('/search', name: 'api_search', methods: ['GET'])]
    #[OA\Get(
        summary: 'Search across languages, sections, and content',
        description: 'Performs a PDO-backed search across all resources. Supports filtering by type, tag, language, and pagination.',
        parameters: [
            new OA\Parameter(name: 'q', in: 'query', required: false, description: 'Search query (min 2 characters when provided)', schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'type', in: 'query', required: false, description: 'Filter by type: language, section, content', schema: new OA\Schema(type: 'string', enum: ['language', 'section', 'content'])),
            new OA\Parameter(name: 'tag', in: 'query', required: false, description: 'Filter content by tag slug or name', schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'language', in: 'query', required: false, description: 'Filter by language id or slug', schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'page', in: 'query', required: false, description: 'Result page (default: 1)', schema: new OA\Schema(type: 'integer', default: 1)),
            new OA\Parameter(name: 'limit', in: 'query', required: false, description: 'Max results per type (default: 30, max: 100)', schema: new OA\Schema(type: 'integer', default: 30)),
            new OA\Parameter(name: 'fuzzy', in: 'query', required: false, description: 'Enable fuzzy matching (default: 1)', schema: new OA\Schema(type: 'string', default: '1')),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Successful search',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'query', type: 'string'),
                        new OA\Property(property: 'type', type: 'string', nullable: true),
                        new OA\Property(property: 'tag', type: 'string', nullable: true),
                        new OA\Property(property: 'language', type: 'string', nullable: true),
                        new OA\Property(property: 'page', type: 'integer'),
                        new OA\Property(property: 'limit', type: 'integer'),
                        new OA\Property(property: 'total', type: 'integer'),
                        new OA\Property(property: 'results', properties: [
                            new OA\Property(property: 'languages', type: 'array', items: new OA\Items(type: 'object')),
                            new OA\Property(property: 'sections', type: 'array', items: new OA\Items(type: 'object')),
                            new OA\Property(property: 'contents', type: 'array', items: new OA\Items(type: 'object')),
                        ], type: 'object'),
                    ],
                    type: 'object'
                )
            ),
            new OA\Response(response: 400, description: 'Invalid query'),
        ]
    )]
    public function search(Request $request): JsonResponse
    {
        $query = trim((string) $request->query->get('q', ''));
        $type = $request->query->get('type');
        $tag = $request->query->get('tag');
        $language = $request->query->get('language');
        $page = max(1, (int) $request->query->get('page', 1));
        $limit = min(max(1, (int) $request->query->get('limit', 30)), 100);
        $offset = ($page - 1) * $limit;
        $fuzzy = $request->query->get('fuzzy', '1') !== '0';

        if ($type && !in_array($type, ['language', 'section', 'content'], true)) {
            return $this->json([
                'error' => 'Invalid search type',
            ], Response::HTTP_BAD_REQUEST);
        }

        if ($query !== '' && mb_strlen($query) < 2) {
            return $this->json([
                'error' => 'Search query must be at least 2 characters long',
            ], Response::HTTP_BAD_REQUEST);
        }

        if ($query === '' && !$tag && !$language) {
            return $this->json([
                'error' => 'Search query or filter is required',
            ], Response::HTTP_BAD_REQUEST);
        }

        $results = [];

        if (!$type || $type === 'language') {
            $results['languages'] = $this->searchRepository->searchLanguages($query, $language, $limit, $offset, $fuzzy);
        }

        if (!$type || $type === 'section') {
            $results['sections'] = $this->searchRepository->searchSections($query, $language, $limit, $offset, $fuzzy);
        }

        if (!$type || $type === 'content') {
            $results['contents'] = $this->searchRepository->searchContents($query, $tag, $language, $limit, $offset, $fuzzy);
        }

        return $this->json([
            'query' => $query,
            'type' => $type,
            'tag' => $tag,
            'language' => $language,
            'page' => $page,
            'limit' => $limit,
            'results' => $results,
            'total' => array_sum(array_map('count', $results)),
        ]);
    }
}
