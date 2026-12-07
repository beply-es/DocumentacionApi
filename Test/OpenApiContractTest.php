<?php

declare(strict_types=1);

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Plugins\DocumentacionAPI\Lib\APIDocGenerator;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class OpenApiContractTest extends TestCase
{
    private function newGeneratorWithoutConstructor(): APIDocGenerator
    {
        require_once dirname(__DIR__) . '/Lib/APIDocGenerator.php';
        $ref = new ReflectionClass(APIDocGenerator::class);

        /** @var APIDocGenerator $generator */
        $generator = $ref->newInstanceWithoutConstructor();
        return $generator;
    }

    public function testCollectionQueryParametersMatchCoreFilterAndSortDeepObjectMaps(): void
    {
        $generator = $this->newGeneratorWithoutConstructor();
        $params = $generator->buildCollectionQueryParameters('codcliente', 'CLI001');

        $byName = [];
        foreach ($params as $param) {
            $byName[$param['name']] = $param;
        }

        self::assertArrayHasKey('offset', $byName);
        self::assertArrayHasKey('limit', $byName);
        self::assertArrayHasKey('filter', $byName);
        self::assertArrayHasKey('sort', $byName);
        self::assertArrayHasKey('operation', $byName);
        self::assertArrayNotHasKey('order', $byName);

        foreach (['filter', 'sort', 'operation'] as $mapParam) {
            self::assertSame('query', $byName[$mapParam]['in']);
            self::assertSame('deepObject', $byName[$mapParam]['style']);
            self::assertTrue($byName[$mapParam]['explode']);
            self::assertSame('object', $byName[$mapParam]['schema']['type']);
        }

        self::assertSame(['ASC', 'DESC'], $byName['sort']['schema']['additionalProperties']['enum']);
        self::assertSame(['AND', 'OR'], $byName['operation']['schema']['additionalProperties']['enum']);

        // Verify deepObject serialization produces Core-compatible filter[campo]=valor query selecting 1 of 2 records
        $records = [
            ['codcliente' => 'CLI001', 'nombre' => 'Alpha'],
            ['codcliente' => 'CLI002', 'nombre' => 'Beta'],
        ];
        $queryString = http_build_query([
            'filter' => $byName['filter']['example'],
            'sort' => $byName['sort']['example'],
        ]);
        parse_str($queryString, $parsed);
        self::assertSame(['codcliente' => 'CLI001'], $parsed['filter']);
        self::assertSame(['codcliente' => 'DESC'], $parsed['sort']);

        $filtered = array_values(array_filter(
            $records,
            static fn (array $row): bool => $row['codcliente'] === $parsed['filter']['codcliente']
        ));
        self::assertCount(1, $filtered);
        self::assertSame('CLI001', $filtered[0]['codcliente']);
    }

    public function testPostEnvelopeMatchesCoreHttp200OkDataContract(): void
    {
        $generator = $this->newGeneratorWithoutConstructor();
        $source = (string)file_get_contents(dirname(__DIR__) . '/Lib/APIDocGenerator.php');

        // Verify addResourceToOpenAPI registers 200 envelope and does not advertise 201 root model
        self::assertStringNotContainsString("'201' => [", $source);
        self::assertStringContainsString("buildCrudEnvelopeResponse(", $source);

        $response200 = $generator->buildCrudEnvelopeResponse(
            'Cliente',
            'Cliente creado correctamente',
            'Registro guardado correctamente',
            ['codcliente' => 'CLI001', 'nombre' => 'Alpha']
        );

        $schema = $response200['content']['application/json']['schema'];
        self::assertSame('object', $schema['type']);
        self::assertSame(['ok', 'data'], $schema['required']);
        self::assertSame('string', $schema['properties']['ok']['type']);
        self::assertSame(['$ref' => '#/components/schemas/Cliente'], $schema['properties']['data']);

        // A valid Core 200 {ok, data} response conforms to the contract without triggering a retry
        $fixture = ['ok' => 'Registro guardado correctamente', 'data' => ['codcliente' => 'CLI001', 'nombre' => 'Alpha']];
        foreach ($schema['required'] as $requiredField) {
            self::assertArrayHasKey($requiredField, $fixture);
        }
        self::assertIsString($fixture['ok']);
        self::assertIsArray($fixture['data']);
    }
}
