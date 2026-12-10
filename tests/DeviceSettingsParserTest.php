<?php

declare(strict_types=1);

namespace Ccharz\MedtronicParser\Tests;

use Ccharz\MedtronicParser\DeviceSettingsParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Spatie\Snapshots\MatchesSnapshots;

final class DeviceSettingsParserTest extends TestCase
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
        $parser = new DeviceSettingsParser($filepath, 'Europe/Vienna');

        $result = $parser->parse();

        $this->assertMatchesJsonSnapshot($result);
    }
}
