<?php

declare(strict_types=1);

namespace Ccharz\MedtronicParser;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Exception;
use Generator;
use RuntimeException;
use UnexpectedValueException;

class CsvParser
{
    /** @var array<string, true> */
    private const FLOAT_KEYS = [
        'Basal Rate (U/h)' => true,
        'Bolus Volume Selected (U)' => true,
        'Bolus Volume Delivered (U)' => true,
        'ISIG Value' => true,
        'Final Bolus Estimate' => true,
        'BWZ Unabsorbed Insulin Total (U)' => true,
        'BWZ Estimate (U)' => true,
        'BWZ Carb Ratio (U/Ex)' => true,
        'BWZ Carb Input (exchanges)' => true,
        'BWZ Carb Input (grams)' => true,
        'BWZ Carb Ratio (g/U)' => true,
        'BWZ Correction Estimate (U)' => true,
        'BWZ Food Estimate (U)' => true,
        'BWZ Active Insulin (U)' => true,
        'Prime Volume Delivered (U)' => true,
    ];

    /** @var array<string, true> */
    private const INT_KEYS = [
        'Bolus Number' => true,
        'Sensor Glucose (mg/dL)' => true,
        'BG Reading (mg/dL)' => true,
        'BWZ Target High BG (mg/dL)' => true,
        'BWZ Target Low BG (mg/dL)' => true,
        'BWZ Insulin Sensitivity (mg/dL/U)' => true,
        'BWZ BG/SG Input (mg/dL)' => true,
    ];

    private const SECTION_PREFIX = '-------';

    private const UTF8_BOM = "\xEF\xBB\xBF";

    public function __construct(
        protected readonly string $filepath,
        protected readonly string $timezone,
    ) {}

    /**
     * @return 'auto'|'pump'|'sensor'
     */
    private function detectDataType(string $section_line, int $line_number): string
    {
        return match (true) {
            str_contains($section_line, 'Aggregated Auto Insulin Data') => 'auto',
            str_contains($section_line, 'Pump;') => 'pump',
            str_contains($section_line, 'Sensor;') => 'sensor',
            default => throw new UnexpectedValueException(
                sprintf('Unknown section on line %d in %s: %s', $line_number, $this->filepath, $section_line)
            ),
        };
    }

    /**
     * @return string[]
     */
    private function splitLine(string $line): array
    {
        return array_map(
            static fn (?string $value): string => trim((string) $value),
            str_getcsv($line, ';', '"', '')
        );
    }

    /**
     * @param  string[]  $header
     * @param  string[]  $columns
     * @return array<string, string>
     */
    private function combine(array $header, array $columns): array
    {
        $header_count = count($header);
        $columns = array_slice(array_pad($columns, $header_count, ''), 0, $header_count);

        return array_combine($header, $columns);
    }

    /**
     * @param  array<string, string>  $values
     * @return array<string, string|int|float>
     */
    private function castValues(array $values): array
    {
        $cast_values = [];

        foreach ($values as $key => $value) {
            $cast_values[$key] = match (true) {
                isset(self::FLOAT_KEYS[$key]) => (float) str_replace(',', '.', $value),
                isset(self::INT_KEYS[$key]) => (int) $value,
                default => $value,
            };
        }

        return $cast_values;
    }

    /**
     * @return Generator<int, string, void, void>
     *
     * @throws RuntimeException
     */
    private function readLines(): Generator
    {
        $handle = @fopen($this->filepath, 'r');

        if ($handle === false) {
            throw new RuntimeException(sprintf('Cannot open file %s', $this->filepath));
        }

        try {
            $line_number = 0;

            while (($line = fgets($handle)) !== false) {
                $line_number++;

                if ($line_number === 1 && str_starts_with($line, self::UTF8_BOM)) {
                    $line = substr($line, strlen(self::UTF8_BOM));
                }

                yield $line_number => rtrim($line, "\r\n");
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param  Closure(
     *     'auto'|'pump'|'sensor' $data_type,
     *     array<string, string|int|float|DateTimeImmutable> $values,
     *     string $section_line,
     *     array<string, string> $original_value
     * ): void  $callback
     *
     * @throws RuntimeException
     * @throws UnexpectedValueException
     */
    public function parse(Closure $callback): void
    {
        $timezone = new DateTimeZone($this->timezone);

        $header = null;
        $section_line = null;
        $data_type = null;

        foreach ($this->readLines() as $line_number => $line) {
            if (trim($line) === '') {
                $header = null;
                $section_line = null;
                $data_type = null;

                continue;
            }

            if ($section_line === null || $data_type === null) {
                if (! str_starts_with($line, self::SECTION_PREFIX)) {
                    continue;
                }

                $section_line = $line;
                $data_type = $this->detectDataType($line, $line_number);

                continue;
            }

            $columns = $this->splitLine($line);

            if ($header === null) {
                $header = $columns;

                continue;
            }

            $original_value = $this->combine($header, $columns);

            $values = array_filter(
                $original_value,
                static fn (string $value): bool => $value !== ''
            );

            if (! isset($values['Date'], $values['Time'], $values['Index'])) {
                throw new UnexpectedValueException(
                    sprintf('Invalid line %d in %s: missing Date, Time or Index', $line_number, $this->filepath)
                );
            }

            $date = $values['Date'];
            $time = $values['Time'];

            unset($values['Index'], $values['Date'], $values['Time']);

            if ($values === []) {
                continue;
            }

            try {
                $datetime = new DateTimeImmutable($date.' '.$time, $timezone);
            } catch (Exception $exception) {
                throw new UnexpectedValueException(
                    sprintf('Invalid date "%s %s" on line %d in %s', $date, $time, $line_number, $this->filepath),
                    previous: $exception
                );
            }

            $values = $this->castValues($values);
            $values['datetime'] = $datetime;

            $callback($data_type, $values, $section_line, $original_value);
        }
    }
}
