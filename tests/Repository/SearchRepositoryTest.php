<?php

namespace App\Tests\Repository;

use App\Database\Connection;
use App\Repository\SearchRepository;
use PHPUnit\Framework\TestCase;

final class SearchRepositoryTest extends TestCase
{
    public function testCp01BuscaContenidosSinEtiquetaYDevuelveArrayVacio(): void
    {
        $connection = new RecordingConnection([[]]);
        $repository = new SearchRepository($connection);

        $results = $repository->searchContents('arrays', null, null, 10, 0, false);

        self::assertSame([], $results);
        self::assertCount(1, $connection->queries);
        self::assertStringNotContainsString('(t.slug = :tag OR t.name = :tag)', $connection->queries[0]['sql']);
        self::assertArrayNotHasKey('tag', $connection->queries[0]['params']);
        self::assertSame('%arrays%', $connection->queries[0]['params']['normalPattern']);
    }

    public function testCp02BuscaContenidosSinEtiquetaMapeaFilasYFiltraPorSlugDeLenguaje(): void
    {
        $connection = new RecordingConnection([[
            $this->contentRow(1, 'Arrays', 1),
            $this->contentRow(2, 'Array functions', 2),
        ]]);
        $repository = new SearchRepository($connection);

        $results = $repository->searchContents('array', null, 'php', 20, 5, false);

        self::assertCount(2, $results);
        self::assertSame('Arrays', $results[0]['title']);
        self::assertSame('content', $results[0]['type']);
        self::assertSame(1, $results[0]['section']['id']);
        self::assertSame('Basics', $results[0]['section']['name']);
        self::assertSame(10, $results[0]['language']['id']);
        self::assertSame('PHP', $results[0]['language']['name']);
        self::assertSame('php', $connection->queries[0]['params']['language']);
        self::assertArrayNotHasKey('languageId', $connection->queries[0]['params']);
        self::assertStringContainsString('l.slug = :language', $connection->queries[0]['sql']);
    }

    public function testCp03BuscaContenidosConEtiquetaYPuedeDevolverArrayVacio(): void
    {
        $connection = new RecordingConnection([[]]);
        $repository = new SearchRepository($connection);

        $results = $repository->searchContents('cache', 'performance', null, 10, 0, false);

        self::assertSame([], $results);
        self::assertSame('performance', $connection->queries[0]['params']['tag']);
        self::assertStringContainsString('(t.slug = :tag OR t.name = :tag)', $connection->queries[0]['sql']);
    }

    public function testCp04BuscaContenidosConEtiquetaLenguajeNumericoYBusquedaDifusa(): void
    {
        $connection = new RecordingConnection([[
            $this->contentRow(3, 'Array destructuring', 3),
        ]]);
        $repository = new SearchRepository($connection);

        $results = $repository->searchContents('arr', 'collections', '1', 10, 0, true);

        self::assertCount(1, $results);
        self::assertSame(3, $results[0]['id']);
        self::assertSame('Array destructuring', $results[0]['title']);
        self::assertSame('collections', $connection->queries[0]['params']['tag']);
        self::assertSame(1, $connection->queries[0]['params']['languageId']);
        self::assertSame('%a%r%r%', $connection->queries[0]['params']['fuzzyPattern']);
        self::assertStringContainsString('l.id = :languageId', $connection->queries[0]['sql']);
        self::assertStringContainsString('LIKE :fuzzyPattern', $connection->queries[0]['sql']);
    }

    private function contentRow(int $id, string $title, int $sortOrder): array
    {
        return [
            'id' => $id,
            'title' => $title,
            'content_type' => 'example',
            'sort_order' => $sortOrder,
            'section_id' => 1,
            'section_name' => 'Basics',
            'section_slug' => 'basics',
            'language_id' => 10,
            'language_name' => 'PHP',
            'language_slug' => 'php',
        ];
    }
}

final class RecordingConnection extends Connection
{
    /**
     * @var list<array{sql: string, params: array<string, mixed>}>
     */
    public array $queries = [];

    /**
     * @param list<list<array<string, mixed>>> $responses
     */
    public function __construct(private array $responses)
    {
        parent::__construct('sqlite::memory:');
    }

    public function fetchAll(string $sql, array $params = []): array
    {
        $this->queries[] = [
            'sql' => $sql,
            'params' => $params,
        ];

        return array_shift($this->responses) ?? [];
    }
}
