<?php

declare(strict_types=1);

namespace Ccharz\MedtronicParser\Tests;

use Ccharz\MedtronicParser\ProfileParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Spatie\Snapshots\MatchesSnapshots;

final class ProfileParserTest extends TestCase
{
    use MatchesSnapshots;

    /**
     * @return array<int,string[]>
     */
    public static function basicParsingProvider(): array
    {
        $files = glob(__DIR__.'/samples/profiles/*.pdf');

        return array_map(
            static fn (string $filepath): array => [$filepath],
            $files ?: []
        );
    }

    #[DataProvider('basicParsingProvider')]
    public function test_basic_parsing(string $filepath): void
    {
        $importer = new ProfileParser($filepath, 'de', 'Europe/Vienna');

        $result = $importer->parse();

        $this->assertMatchesJsonSnapshot($result);
    }
}
