<?php

declare(strict_types=1);

namespace Ccharz\MedtronicParser\DeviceSettingsProfiles;

use Ccharz\MedtronicParser\Data\DeviceSettings;
use Closure;
use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;
use UnexpectedValueException;

abstract class DeviceSettingsProfile
{
    /** @var array<int, array{array<int, mixed>, string}> */
    public array $pdf_page_content;

    public function __construct(
        public DeviceSettings $deviceSettings,

        /** @var array<int, array{array<int, mixed>, string}> */
    ) {
        $this->deviceSettings->device_settings_profile ??= static::identifier();
    }

    abstract public static function identifier(): string;

    /**
     * @param  array<int, array{array<int, mixed>, string}>  $pdf_page_content
     */
    abstract public static function detect(array $pdf_page_content): bool;

    /**
     * @param  array<int, array{array<int, mixed>, string}>  $pdf_page_content
     */
    abstract public function parsePage(array $pdf_page_content): void;

    protected function getDate(string $text): ?DateTimeInterface
    {
        $result = DateTimeImmutable::createFromFormat(
            'd.m.Y, H:i',
            $text
        );

        if ($result === false) {
            throw new UnexpectedValueException('Invalid date "'.$text.'"');
        }

        return $result;
    }

    protected function getSegmentIdentifier(int $index): string
    {
        return implode(';', array_map(
            static fn (array $block): string => $block[1],
            array_filter([
                $this->pdf_page_content[$index] ?? null,
                $this->pdf_page_content[$index + 1] ?? null,
                $this->pdf_page_content[$index + 2] ?? null,
            ])
        ));
    }

    protected function parseBool(string $text): bool
    {
        if ($text === 'Ein') {
            return true;
        }

        if ($text === 'Aus' || $text === '--') {
            return false;
        }

        throw new UnexpectedValueException("Invalid bool value \"{$text}\"");
    }

    protected function parseInteger(string $text): int
    {
        if (! is_numeric($text)) {
            throw new UnexpectedValueException("Invalid integer value \"{$text}\"");
        }

        return intval($text);
    }

    protected function parseFloat(string $text): float
    {
        if (! str_contains($text, ',')) {
            throw new UnexpectedValueException("Invalid float value \"{$text}\"");
        }

        return floatval(str_replace(',', '.', $text));
    }

    /**
     * @return array{int,int}
     *
     * @throws UnexpectedValueException
     */
    protected function parseTime(string $text): array
    {
        $separator = strpos($text, ':');

        if ($separator !== 1 && $separator !== 2) {
            throw new UnexpectedValueException("Invalid time value \"{$text}\"");
        }

        $hour = substr($text, 0, $separator);
        $minute = substr($text, $separator + 1);

        if (! is_numeric($hour) || ! is_numeric($minute)) {
            throw new UnexpectedValueException("Invalid time value \"{$text}\"");
        }

        return [intval($hour), intval($minute)];
    }

    protected function parseBloodGlucose(string $text): int
    {
        if (str_ends_with($text, ' mg/dl')) {
            return $this->parseInteger(mb_substr($text, 0, -6));
        }

        throw new UnexpectedValueException("Invalid blood glucose value \"{$text}\"");
    }

    protected function getPageText(int $index): string
    {
        if (! isset($this->pdf_page_content[$index])) {
            throw new InvalidArgumentException("Missing page content at index {$index}");
        }

        return $this->pdf_page_content[$index][1];
    }

    /**
     * @template T
     *
     * @param  Closure(list<string>): (T|false)  $handler  Return false to stop parsing
     * @return list<T>
     */
    protected function parseTable(int $index, int $rows, int $cols, Closure $handler): array
    {
        $output = [];

        for ($row = 0; $row < $rows; $row++) {
            $row_content = [];

            for ($col = 0; $col < $cols; $col++) {
                $table_index = $index + ($row * $cols) + $col;

                $row_content[] = $this->getPageText($table_index);
            }

            $result = $handler($row_content);

            if ($result === false) {
                break;
            }

            $output[] = $result;
        }

        return $output;
    }
}
