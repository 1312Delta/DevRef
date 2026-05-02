# Plan de Pruebas - Caja Blanca

## Contexto

La memoria del proyecto (`DevRef_Memoria_v2.docx`) describe un caso de prueba de caja blanca para un metodo `ContentRepository::getFilteredContents(Section $section, ?Tag $tag): array`.

Ese metodo no existe en el codigo actual y la entidad `Content` ya no contiene los campos usados por el ejemplo de la memoria (`status`, `isPublished()` y `viewCount`). La implementacion vigente sustituyo esa consulta pesada de Doctrine por `App\Repository\SearchRepository`, que usa la clase PDO `App\Database\Connection` para buscar contenido mediante SQL directo.

Por ese motivo, el caso de prueba se documenta y se implementa sobre el flujo equivalente actual: `SearchRepository::searchContents()`.

## Metodo Bajo Prueba

```php
SearchRepository::searchContents(
    string $query,
    ?string $tag,
    ?string $language,
    int $limit,
    int $offset,
    bool $fuzzy
): array
```

## Nodos Relevantes

1. Filtro por idioma: se anade condicion por `languageId` cuando el valor es numerico, o por `slug` cuando es texto.
2. Filtro por etiqueta: si `tag` no es nulo ni vacio, se anade `(t.slug = :tag OR t.name = :tag)`.
3. Busqueda textual: si `query` no esta vacia, se construyen condiciones `LIKE` sobre `content`, `tag` y `slug`.
4. Busqueda difusa: si `fuzzy` es `true`, se anade el patron difuso generado por caracteres.
5. Mapeo de resultados: cada fila devuelta por PDO se transforma en la estructura de respuesta del repositorio.

## Complejidad Ciclomatica

La memoria calcula V(G)=4 para el ejemplo original. En el flujo actual se conservan cuatro caminos basicos relevantes para los requisitos del proyecto:

1. Sin etiqueta y sin resultados.
2. Sin etiqueta y con resultados.
3. Con etiqueta y sin resultados.
4. Con etiqueta, busqueda difusa y resultados.

## Casos de Prueba

| Caso | Entrada | Camino | Resultado esperado |
| --- | --- | --- | --- |
| CP-01 | `consulta='arrays'`, `etiqueta=null`, `lenguaje=null` | Sin etiqueta, sin resultados | Devuelve `[]`; no enlaza parametro `tag`. |
| CP-02 | `consulta='array'`, `etiqueta=null`, `lenguaje='php'` | Sin etiqueta, con resultados | Devuelve dos contenidos mapeados con `section` y `language`; filtra por slug de lenguaje. |
| CP-03 | `consulta='cache'`, `etiqueta='performance'`, `lenguaje=null` | Con etiqueta, sin resultados | Devuelve `[]`; enlaza `tag`. |
| CP-04 | `consulta='arr'`, `etiqueta='collections'`, `lenguaje='1'`, `difusa=true` | Con etiqueta, idioma numerico, busqueda difusa y resultados | Devuelve el contenido; enlaza `tag`, `languageId` y `fuzzyPattern`. |

## Implementacion

Los casos anteriores estan automatizados en `tests/Repository/SearchRepositoryTest.php`.

Las pruebas usan un doble de prueba de `Connection` para registrar el SQL y los parametros, sin depender de una base de datos real. Esto verifica el comportamiento de caja blanca que requiere la memoria: ramas condicionales, construccion de consulta y mapeo de resultados.
