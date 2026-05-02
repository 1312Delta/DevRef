<?php

namespace App\Repository;

use App\Database\Connection;

class SearchRepository
{
    public function __construct(
        private readonly Connection $connection
    ) {}

    public function searchLanguages(string $query, ?string $language, int $limit, int $offset, bool $fuzzy): array
    {
        $params = [
            'limit' => $limit,
            'offset' => $offset,
            'normalPattern' => '%%',
        ];

        $where = ['l.is_active = 1'];
        $this->addLanguageFilter($where, $params, $language, 'l');
        $this->addTextSearch(
            $where,
            $params,
            $query,
            $fuzzy,
            ['l.name', 'l.description', 'l.slug']
        );

        $sql = sprintf(
            "SELECT
                'language' AS type,
                l.id,
                l.name,
                l.slug,
                l.description,
                l.is_active
            FROM language l
            WHERE %s
            ORDER BY
                CASE WHEN LOWER(l.name) LIKE :normalPattern THEN 0 ELSE 1 END,
                l.name ASC
            LIMIT :limit OFFSET :offset",
            implode(' AND ', $where)
        );

        return array_map(fn(array $row) => [
            'type' => 'language',
            'id' => (int) $row['id'],
            'name' => $row['name'],
            'slug' => $row['slug'],
            'description' => $row['description'],
            'is_active' => (bool) $row['is_active'],
        ], $this->connection->fetchAll($sql, $params));
    }

    public function searchSections(string $query, ?string $language, int $limit, int $offset, bool $fuzzy): array
    {
        $params = [
            'limit' => $limit,
            'offset' => $offset,
            'normalPattern' => '%%',
        ];

        $where = ['l.is_active = 1'];
        $this->addLanguageFilter($where, $params, $language, 'l');
        $this->addTextSearch(
            $where,
            $params,
            $query,
            $fuzzy,
            ['s.name', 's.slug']
        );

        $sql = sprintf(
            "SELECT
                'section' AS type,
                s.id,
                s.name,
                s.slug,
                s.sort_order,
                l.id AS language_id,
                l.name AS language_name,
                l.slug AS language_slug
            FROM section s
            INNER JOIN language l ON l.id = s.language_id
            WHERE %s
            ORDER BY
                CASE WHEN LOWER(s.name) LIKE :normalPattern THEN 0 ELSE 1 END,
                s.sort_order ASC
            LIMIT :limit OFFSET :offset",
            implode(' AND ', $where)
        );

        return array_map(fn(array $row) => [
            'type' => 'section',
            'id' => (int) $row['id'],
            'name' => $row['name'],
            'slug' => $row['slug'],
            'sort_order' => (int) $row['sort_order'],
            'language' => [
                'id' => (int) $row['language_id'],
                'name' => $row['language_name'],
                'slug' => $row['language_slug'],
            ],
        ], $this->connection->fetchAll($sql, $params));
    }

    public function searchContents(
        string $query,
        ?string $tag,
        ?string $language,
        int $limit,
        int $offset,
        bool $fuzzy
    ): array {
        $params = [
            'limit' => $limit,
            'offset' => $offset,
            'normalPattern' => '%%',
        ];

        $where = ['l.is_active = 1'];
        $this->addLanguageFilter($where, $params, $language, 'l');
        $this->addTagFilter($where, $params, $tag);
        $this->addTextSearch(
            $where,
            $params,
            $query,
            $fuzzy,
            ['c.title', 'c.code_example', 't.name', 't.slug']
        );

        $sql = sprintf(
            "SELECT DISTINCT
                'content' AS type,
                c.id,
                c.title,
                c.type AS content_type,
                c.sort_order,
                CASE WHEN LOWER(c.title) LIKE :normalPattern THEN 0 ELSE 1 END AS relevance,
                s.id AS section_id,
                s.name AS section_name,
                s.slug AS section_slug,
                l.id AS language_id,
                l.name AS language_name,
                l.slug AS language_slug
            FROM content c
            INNER JOIN section s ON s.id = c.section_id
            INNER JOIN language l ON l.id = s.language_id
            LEFT JOIN content_tag ct ON ct.content_id = c.id
            LEFT JOIN tag t ON t.id = ct.tag_id
            WHERE %s
            ORDER BY
                relevance ASC,
                c.sort_order ASC
            LIMIT :limit OFFSET :offset",
            implode(' AND ', $where)
        );

        return array_map(fn(array $row) => [
            'type' => 'content',
            'id' => (int) $row['id'],
            'title' => $row['title'],
            'content_type' => $row['content_type'],
            'sort_order' => (int) $row['sort_order'],
            'section' => [
                'id' => (int) $row['section_id'],
                'name' => $row['section_name'],
                'slug' => $row['section_slug'],
            ],
            'language' => [
                'id' => (int) $row['language_id'],
                'name' => $row['language_name'],
                'slug' => $row['language_slug'],
            ],
        ], $this->connection->fetchAll($sql, $params));
    }

    private function addTextSearch(array &$where, array &$params, string $query, bool $fuzzy, array $columns): void
    {
        if ($query === '') {
            return;
        }

        $normalConditions = [];
        foreach ($columns as $column) {
            $normalConditions[] = sprintf('LOWER(%s) LIKE :normalPattern', $column);
        }

        $params['normalPattern'] = '%' . strtolower($query) . '%';
        $conditions = $normalConditions;

        if ($fuzzy) {
            foreach ($columns as $column) {
                $conditions[] = sprintf('LOWER(%s) LIKE :fuzzyPattern', $column);
            }

            $params['fuzzyPattern'] = $this->generateFuzzyPattern($query);
        }

        $where[] = '(' . implode(' OR ', $conditions) . ')';
    }

    private function addTagFilter(array &$where, array &$params, ?string $tag): void
    {
        if ($tag === null || trim($tag) === '') {
            return;
        }

        $where[] = '(t.slug = :tag OR t.name = :tag)';
        $params['tag'] = trim($tag);
    }

    private function addLanguageFilter(array &$where, array &$params, ?string $language, string $alias): void
    {
        if ($language === null || trim($language) === '') {
            return;
        }

        $language = trim($language);

        if (ctype_digit($language)) {
            $where[] = sprintf('%s.id = :languageId', $alias);
            $params['languageId'] = (int) $language;

            return;
        }

        $where[] = sprintf('%s.slug = :language', $alias);
        $params['language'] = $language;
    }

    private function generateFuzzyPattern(string $query): string
    {
        return '%' . implode('%', mb_str_split(strtolower($query))) . '%';
    }
}
