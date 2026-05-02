<?php

namespace App\Controller\Api;

use App\Repository\SearchRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api')]
class SearchController extends AbstractController
{
    public function __construct(
        private readonly SearchRepository $searchRepository
    ) {}

    #[Route('/search', name: 'api_search', methods: ['GET'])]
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
