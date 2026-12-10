<?php

declare(strict_types=1);

namespace Ccharz\MedtronicParser\DeviceSettingsProfiles;

use Ccharz\MedtronicParser\Data\BasalProfile;
use Ccharz\MedtronicParser\Data\BasalProfileValue;
use Ccharz\MedtronicParser\Data\DeviceSettings;
use Closure;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;
use UnexpectedValueException;

abstract class DeviceSettingsProfile
{
    /** @var array<int, array{array<int, mixed>, string}> */
    public array $pdf_page_content;

    public function __construct(
        public DeviceSettings $deviceSettings,
        protected readonly DateTimeZone $timezone,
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
            'd.m.Y',
            $text,
            $this->timezone
        );

        if ($result === false) {
            throw new UnexpectedValueException('Invalid date "'.$text.'"');
        }

        return $result->setTime(0, 0, 0, 0);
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
        if (str_ends_with(strtolower($text), ' mg/dl')) {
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
     * Reads one table row as trimmed cells, or null when the row runs past the end of the page.
     *
     * @return list<string>|null
     */
    protected function readRow(int $index, int $row, int $cols): ?array
    {
        $row_content = [];

        for ($col = 0; $col < $cols; $col++) {
            $table_index = $index + ($row * $cols) + $col;

            if (! isset($this->pdf_page_content[$table_index])) {
                return null;
            }

            $row_content[] = trim($this->pdf_page_content[$table_index][1]);
        }

        return $row_content;
    }

    /**
     * A row made only of placeholder cells ("<>" or "--") marks the end of a table.
     *
     * @param  list<string>  $row_content
     */
    protected function rowIsEmpty(array $row_content): bool
    {
        foreach ($row_content as $cell) {
            if ($cell !== '<>' && $cell !== '--') {
                return false;
            }
        }

        return true;
    }

    /**
     * Basal profile names for the current page: page 2 of a two-page report holds profiles 4 and up.
     *
     * @return list<string>
     */
    protected function basalProfileNames(): array
    {
        foreach ($this->pdf_page_content as [, $text]) {
            if (str_starts_with(trim($text), 'Geräteeinstellungen (2 von 2)')) {
                return ['Basal 4', 'Basal 5', 'Arbeitstag', 'Urlaubstag', 'Krankheitstag'];
            }
        }

        return ['Basal 1', 'Basal 2', 'Basal 3'];
    }

    protected function parseBasalProfile(string $name, int $index, int $cols): BasalProfile
    {
        $values = [];

        for ($row = 0; $row < 30; $row++) {
            $row_content = $this->readRow($index, $row, $cols);

            if ($row_content === null || $this->rowIsEmpty($row_content)) {
                break;
            }

            if ($row_content[0] === 'Zeit' && $row_content[1] === 'I.E./h') {
                break;
            }

            $time = $this->parseTime($row_content[0]);
            $value = $this->parseFloat($row_content[1]);

            $values[] = new BasalProfileValue($time[0], $time[1], $value);
        }

        return new BasalProfile($name, $values);
    }

    /**
     * Stops at the end of the page, at a placeholder row, or when the handler returns false.
     *
     * @template T
     *
     * @param  Closure(list<string>): (T|false)  $handler  Return false to stop parsing
     * @return list<T>
     */
    protected function parseTable(int $index, int $rows, int $cols, Closure $handler): array
    {
        $output = [];

        for ($row = 0; $row < $rows; $row++) {
            $row_content = $this->readRow($index, $row, $cols);

            if ($row_content === null || $this->rowIsEmpty($row_content)) {
                break;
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
