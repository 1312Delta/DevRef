<?php

namespace App\Controller\Api;

use App\Repository\ContentRepository;
use App\Repository\LanguageRepository;
use App\Repository\SectionRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use OpenApi\Attributes as OA;

#[Route('/api')]
#[OA\Tag(name: 'Search')]
class SearchController extends AbstractController
{
    public function __construct(
        private ContentRepository $contentRepository,
        private LanguageRepository $languageRepository,
        private SectionRepository $sectionRepository
    ) {}

    #[Route('/search', name: 'api_search', methods: ['GET'])]
    #[OA\Get(
        summary: 'Search across languages, sections, and content',
        description: 'Performs a fuzzy search across all resources. Supports filtering by type.',
        parameters: [
            new OA\Parameter(name: 'q', in: 'query', required: true, description: 'Search query (min 2 characters)', schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'type', in: 'query', required: false, description: 'Filter by type: language, section, content', schema: new OA\Schema(type: 'string', enum: ['language', 'section', 'content'])),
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
            new OA\Response(response: 400, description: 'Invalid query')
        ]
    )]
    public function search(Request $request): JsonResponse
    {
        $query = $request->query->get('q');
        $type = $request->query->get('type'); // Filter by type: language, section, content
        $limit = min((int) $request->query->get('limit', 30), 100);
        $fuzzy = $request->query->get('fuzzy', '1') !== '0'; // Enable fuzzy by default

        if (!$query || strlen(trim($query)) < 2) {
            return $this->json([
                'error' => 'Search query must be at least 2 characters long'
            ], Response::HTTP_BAD_REQUEST);
        }

        $query = trim($query);

        // Check if query is a slug (no spaces, lowercase with hyphens)
        $isSlugSearch = !str_contains($query, ' ') && preg_match('/^[a-z0-9-]+$/', $query);

        $results = [];

        if (!$type || $type === 'language') {
            $results['languages'] = $this->searchLanguages($query, $isSlugSearch, $limit, $fuzzy);
        }

        if (!$type || $type === 'section') {
            $results['sections'] = $this->searchSections($query, $isSlugSearch, $limit, $fuzzy);
        }

        if (!$type || $type === 'content') {
            $results['contents'] = $this->searchContents($query, $isSlugSearch, $limit, $fuzzy);
        }

        $total = array_sum(array_map('count', $results));

        return $this->json([
            'query' => $query,
            'type' => $type,
            'results' => $results,
            'total' => $total,
        ]);
    }

    private function generateFuzzyPattern(string $query): string
    {
        $chars = mb_str_split(strtolower($query));
        // Add wildcard between each character to allow for typos
        return '%' . implode('%', $chars) . '%';
    }

    private function addFuzzyConditions($qb, string $query, array $fields, string $alias): void
    {
        $fuzzyPattern = $this->generateFuzzyPattern($query);
        $normalPattern = '%' . strtolower($query) . '%';

        $orConditions = [];
        foreach ($fields as $index => $field) {
            // Exact match (higher priority)
            $orConditions[] = "LOWER({$alias}.{$field}) LIKE :normalPattern";
            // Fuzzy match
            $orConditions[] = "LOWER({$alias}.{$field}) LIKE :fuzzyPattern";
        }

        $qb->andWhere('(' . implode(' OR ', $orConditions) . ')')
           ->setParameter('normalPattern', $normalPattern)
           ->setParameter('fuzzyPattern', $fuzzyPattern);
    }

    private function searchLanguages(string $query, bool $isSlugSearch, int $limit, bool $fuzzy = true): array
    {
        $qb = $this->languageRepository->createQueryBuilder('l');
        $qb->where('l.is_active = true');

        $normalPattern = '%' . strtolower($query) . '%';
        $fuzzyPattern = $fuzzy ? $this->generateFuzzyPattern($query) : $normalPattern;

        if ($isSlugSearch) {
            $qb->andWhere(
                '(l.slug = :exactSlug OR l.slug LIKE :slugPattern OR LOWER(l.name) LIKE :normalPattern OR LOWER(l.description) LIKE :normalPattern' .
                ($fuzzy ? ' OR LOWER(l.name) LIKE :fuzzyPattern OR LOWER(l.description) LIKE :fuzzyPattern' : '') . ')'
            )
               ->setParameter('exactSlug', $query)
               ->setParameter('slugPattern', $query . '%')
               ->setParameter('normalPattern', $normalPattern)
               ->addOrderBy('CASE WHEN l.slug = :exactSlug THEN 0 WHEN l.slug LIKE :slugPattern THEN 1 WHEN LOWER(l.name) LIKE :normalPattern THEN 2 ELSE 3 END')
               ->addOrderBy('l.name', 'ASC');

            if ($fuzzy) {
                $qb->setParameter('fuzzyPattern', $fuzzyPattern);
            }
        } else {
            $qb->andWhere(
                '(LOWER(l.name) LIKE :normalPattern OR LOWER(l.description) LIKE :normalPattern OR LOWER(l.slug) LIKE :normalPattern' .
                ($fuzzy ? ' OR LOWER(l.name) LIKE :fuzzyPattern OR LOWER(l.description) LIKE :fuzzyPattern' : '') . ')'
            )
               ->setParameter('normalPattern', $normalPattern)
               ->addOrderBy('CASE WHEN LOWER(l.name) LIKE :normalPattern THEN 0 ELSE 1 END')
               ->addOrderBy('l.name', 'ASC');

            if ($fuzzy) {
                $qb->setParameter('fuzzyPattern', $fuzzyPattern);
            }
        }

        $qb->setMaxResults($limit);

        $results = $qb->getQuery()->getResult();

        return array_map(fn($language) => [
            'type' => 'language',
            'id' => $language->getId(),
            'name' => $language->getName(),
            'slug' => $language->getSlug(),
            'description' => $language->getDescription(),
            'is_active' => $language->isActive(),
        ], $results);
    }

    private function searchSections(string $query, bool $isSlugSearch, int $limit, bool $fuzzy = true): array
    {
        $qb = $this->sectionRepository->createQueryBuilder('s')
            ->select('s', 'l')
            ->leftJoin('s.language', 'l')
            ->where('l.is_active = true');

        $normalPattern = '%' . strtolower($query) . '%';
        $fuzzyPattern = $fuzzy ? $this->generateFuzzyPattern($query) : $normalPattern;

        if ($isSlugSearch) {
            $qb->andWhere(
                '(s.slug = :exactSlug OR s.slug LIKE :slugPattern OR LOWER(s.name) LIKE :normalPattern' .
                ($fuzzy ? ' OR LOWER(s.name) LIKE :fuzzyPattern' : '') . ')'
            )
               ->setParameter('exactSlug', $query)
               ->setParameter('slugPattern', $query . '%')
               ->setParameter('normalPattern', $normalPattern)
               ->addOrderBy('CASE WHEN s.slug = :exactSlug THEN 0 WHEN s.slug LIKE :slugPattern THEN 1 WHEN LOWER(s.name) LIKE :normalPattern THEN 2 ELSE 3 END')
               ->addOrderBy('s.sortOrder', 'ASC');

            if ($fuzzy) {
                $qb->setParameter('fuzzyPattern', $fuzzyPattern);
            }
        } else {
            $qb->andWhere(
                '(LOWER(s.name) LIKE :normalPattern OR LOWER(s.slug) LIKE :normalPattern' .
                ($fuzzy ? ' OR LOWER(s.name) LIKE :fuzzyPattern' : '') . ')'
            )
               ->setParameter('normalPattern', $normalPattern)
               ->addOrderBy('CASE WHEN LOWER(s.name) LIKE :normalPattern THEN 0 ELSE 1 END')
               ->addOrderBy('s.sortOrder', 'ASC');

            if ($fuzzy) {
                $qb->setParameter('fuzzyPattern', $fuzzyPattern);
            }
        }

        $qb->setMaxResults($limit);

        $results = $qb->getQuery()->getResult();

        return array_map(fn($section) => [
            'type' => 'section',
            'id' => $section->getId(),
            'name' => $section->getName(),
            'slug' => $section->getSlug(),
            'sort_order' => $section->getSortOrder(),
            'language' => [
                'id' => $section->getLanguage()->getId(),
                'name' => $section->getLanguage()->getName(),
                'slug' => $section->getLanguage()->getSlug(),
            ],
        ], $results);
    }

    private function searchContents(string $query, bool $isSlugSearch, int $limit, bool $fuzzy = true): array
    {
        $qb = $this->contentRepository->createQueryBuilder('c')
            ->select('c', 's', 'l')
            ->leftJoin('c.section', 's')
            ->leftJoin('s.language', 'l')
            ->where('l.is_active = true');

        $normalPattern = '%' . strtolower($query) . '%';
        $fuzzyPattern = $fuzzy ? $this->generateFuzzyPattern($query) : $normalPattern;

        // For content, we search in title and code examples
        $conditions = ['LOWER(c.title) LIKE :normalPattern'];

        if ($fuzzy) {
            $conditions[] = 'LOWER(c.title) LIKE :fuzzyPattern';
        }

        // Only search in code if not a slug-like query (to avoid false positives)
        if (!$isSlugSearch) {
            $conditions[] = 'LOWER(c.codeExample) LIKE :normalPattern';
            if ($fuzzy) {
                $conditions[] = 'LOWER(c.codeExample) LIKE :fuzzyPattern';
            }
        }

        $qb->andWhere('(' . implode(' OR ', $conditions) . ')')
           ->setParameter('normalPattern', $normalPattern)
           ->addOrderBy('CASE WHEN LOWER(c.title) LIKE :normalPattern THEN 0 ELSE 1 END')
           ->addOrderBy('c.sortOrder', 'ASC')
           ->setMaxResults($limit);

        if ($fuzzy) {
            $qb->setParameter('fuzzyPattern', $fuzzyPattern);
        }

        $results = $qb->getQuery()->getResult();

        return array_map(fn($content) => [
            'type' => 'content',
            'id' => $content->getId(),
            'title' => $content->getTitle(),
            'content_type' => $content->getType()->value,
            'sort_order' => $content->getSortOrder(),
            'section' => [
                'id' => $content->getSection()->getId(),
                'name' => $content->getSection()->getName(),
                'slug' => $content->getSection()->getSlug(),
            ],
            'language' => [
                'id' => $content->getSection()->getLanguage()->getId(),
                'name' => $content->getSection()->getLanguage()->getName(),
                'slug' => $content->getSection()->getLanguage()->getSlug(),
            ],
        ], $results);
    }
}
