<?php

declare(strict_types=1);

namespace Ccharz\MedtronicParser;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use Smalot\PdfParser\Parser;
use UnexpectedValueException;

class ProfileParser
{
    /**
     * @var array<string, int[]>
     */
    private array $index;

    /**
     * @var array<int,string>
     */
    protected array $content;

    /**
     * @var array<string,array<string,string|string[]>>
     */
    protected array $locales_in_index = [
        'de' => [
            'header' => 'Geräteeinstellungen (1 von ',
            'basal_rates' => 'I.E./h;Zeit',
            'correction_factor' => 'K-Faktor;Zeit',
            'target_blood_sugar' => 'Hoch;Niedr.',
            'carb_ratio_factor' => 'Verhältnis;Zeit',
            'insulin_action_in_minutes' => 'Wirkdauer aktiv. Insul.;(h:mm)',
            'date' => ['Generiert: '],
        ],
    ];

    public function __construct(
        protected readonly string $filepath,
        protected readonly string $locale,
        protected readonly string $timezone
    ) {}

    /**
     * @return int[]
     */
    private function getIndex(string $type): array
    {
        return $this->index[$type] ?? [];
    }

    /**
     * @return list<string[]>
     */
    private function parseTable(int $start, int $lines, int $columns = 3): array
    {
        $output = [];

        for ($i = 0; $i < $lines; $i++) {
            $line = [];

            for ($j = 0; $j < $columns; $j++) {
                $line[] = $this->content[$start - ($i * $columns) - $j];
            }

            $output[] = $line;
        }

        return $output;
    }

    private function toFloat(string $number): float
    {
        $number = trim($number);

        if (stripos($number, ',') === false) {
            throw new Exception('Float value "'.$number.'" not recognized');
        }

        return floatval(str_replace(',', '.', $number));
    }

    private function toInt(string $number): int
    {
        $number = trim($number);

        if (! is_numeric($number)) {
            throw new Exception('Int value "'.$number.'" not recognized');
        }

        return intval($number);
    }

    private function toTime(string $time): string
    {
        $seperator_position = strpos($time, ':', 1);

        if ($seperator_position === false || strlen($time) > 5) {
            throw new Exception('Time value "'.$time.'" not recognized');
        }

        $hour = substr($time, 0, $seperator_position);
        $minute = substr($time, $seperator_position + 1);

        if (! is_numeric($hour) || ! is_numeric($minute)) {
            throw new Exception('Time value "'.$time.'" not recognized');
        }

        return sprintf('%02d:%02d', $hour, $minute);
    }

    /**
     * @param  string[]  $line
     */
    private function lineIsEmpty(array $line): bool
    {
        foreach ($line as $column) {
            $column = trim($column);

            if ($column !== '<>' && $column !== '--') {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<int, array<string,float>>
     */
    protected function getBasalRates(): array
    {
        $basal_rates = [];
        $basal_rate_indexes = array_reverse($this->getIndex('basal_rates'));

        foreach ($basal_rate_indexes as $basal_rate_index => $content_index) {
            $lines = $this->parseTable($content_index - 2, 29, 3);

            foreach ($lines as $line) {
                if ($this->lineIsEmpty($line)) {
                    continue;
                }

                if (is_numeric($line[1][0])) {
                    $basal_rates[$basal_rate_index][$this->toTime($line[0])] = $this->toFloat($line[1]);
                }
            }
        }

        return $basal_rates;
    }

    /**
     * @return array<string,int>
     */
    protected function getCorrectionFactor(): array
    {
        $index = $this->getIndex('correction_factor')[0];

        $lines = $this->parseTable($index - 1, 8, 3);

        $correction_factor = [];
        foreach ($lines as $line) {
            if ($this->lineIsEmpty($line)) {
                break;
            }

            $correction_factor[$this->toTime($line[0])] = $this->toInt(trim($line[1]));
        }

        return $correction_factor;
    }

    /**
     * @return array<string,array{0:int,1:int}>
     */
    protected function getTargetBloodSugar(): array
    {
        $index = $this->getIndex('target_blood_sugar')[0];

        $lines = $this->parseTable($index - 1, 8, 4);

        $target_blood_sugar = [];

        foreach ($lines as $line) {
            if ($this->lineIsEmpty($line)) {
                break;
            }

            $target_blood_sugar[$this->toTime($line[0])] = [
                $this->toInt($line[1]),
                $this->toInt($line[2]),
            ];
        }

        return $target_blood_sugar;
    }

    /**
     * @return array<string,float>
     */
    protected function getCarbRatioFactor(): array
    {
        if ($this->getIndex('carb_ratio_factor') === []) {
            return [];
        }

        $carb_ratio_factor_index = $this->getIndex('carb_ratio_factor')[0];

        $lines = $this->parseTable($carb_ratio_factor_index - 1, 8, 3);

        $carb_ratio_factor = [];

        foreach ($lines as $line) {
            if ($this->lineIsEmpty($line)) {
                break;
            }

            $carb_ratio_factor[$this->toTime($line[0])] = $this->toFloat($line[1]);
        }

        return $carb_ratio_factor;
    }

    protected function getMinutesOfInsulinAction(): ?int
    {
        if ($this->getIndex('insulin_action_in_minutes') === []) {
            return null;
        }

        $insulin_action_index = $this->getIndex('insulin_action_in_minutes')[0];

        $line = $this->parseTable($insulin_action_index, 1, 2)[0];

        $seperator_position = strpos($line[1], ':');

        if ($seperator_position === false) {
            return intval($line[1]);
        }

        $hours = intval(substr($line[1], 0, $seperator_position));

        return intval(substr($line[1], $seperator_position + 1)) + ($hours * 60);
    }

    protected function getDate(): DateTimeImmutable
    {
        $date_index = $this->getIndex('date')[0];

        $line = $this->parseTable($date_index, 1, 1)[0];

        if (! isset($line[0])) {
            throw new Exception('Missing creation date');
        }

        $result = DateTimeImmutable::createFromFormat(
            'd.m.Y, H:i',
            mb_substr($line[0], mb_strlen($this->locales_in_index[$this->locale]['date'][0])),
            new DateTimeZone($this->timezone)
        );

        if ($result === false) {
            throw new UnexpectedValueException('Invalid date "'.$line[0].'"');
        }

        return $result;
    }

    protected function parseFile(string $file): void
    {
        $parser = new Parser;
        $pdf = $parser->parseFile($file);
        $pages = $pdf->getPages();

        $page = -1;

        foreach ($pages as $page_index => $currentPage) {
            if (is_string($this->locales_in_index[$this->locale]['header']) && str_contains($currentPage->getText(), $this->locales_in_index[$this->locale]['header'])) {
                $page = $page_index;
            }
        }

        if ($page === -1) {
            throw new Exception('Header missing in page');
        }

        $data = $pages[$page]->getDataTm();

        $this->index = [];
        $this->content = [];

        $phrases = [];
        $complex = [];
        foreach ($this->locales_in_index[$this->locale] as $key => $phrase) {
            if (is_array($phrase)) {
                $complex[$key] = $phrase;
            } else {
                $phrases[$phrase] = $key;
            }
        }

        foreach ($data as $object_index => $object) {
            $text = $object[1];

            if (! in_array($text, ['<>', '--']) && ! is_numeric($text)) {
                $line = $data[$object_index][1].';'.$data[$object_index + 1][1];

                if (isset($phrases[$line])) {
                    $this->index[$phrases[$line]][] = $object_index;
                } elseif ($complex !== []) {
                    foreach ($complex as $key => $phrase) {
                        if (isset($phrase[0]) && str_starts_with($line, $phrase[0])) {
                            $this->index[$key][] = $object_index;

                            break;
                        }
                    }
                }
            }

            $this->content[$object_index] = $text;
        }

        foreach (array_keys($this->locales_in_index[$this->locale]) as $index_key) {
            if ($index_key === 'header') {
                continue;
            }

            if (! isset($this->index[$index_key])) {
                throw new Exception('Missing '.$index_key.' in page');
            }
        }
    }

    /**
     * @return array{
     *  created_at: DateTimeImmutable|null,
     *  basal_rates: array<int, array<string,float>>,
     *  correction_factor: array<string,int>,
     *  target_blood_sugar: array<string,array{0:int,1:int}>,
     *  carb_ratio_factor: array<string,float>,
     *  insulin_action_in_minutes: null|int
     * }
     */
    public function parse(): array
    {
        $this->parseFile($this->filepath);

        return [
            'created_at' => $this->getDate(),
            'basal_rates' => $this->getBasalRates(),
            'correction_factor' => $this->getCorrectionFactor(),
            'target_blood_sugar' => $this->getTargetBloodSugar(),
            'carb_ratio_factor' => $this->getCarbRatioFactor(),
            'insulin_action_in_minutes' => $this->getMinutesOfInsulinAction(),
        ];
    }
}
