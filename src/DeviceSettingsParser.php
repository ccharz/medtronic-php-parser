<?php

declare(strict_types=1);

namespace Ccharz\MedtronicParser;

use Ccharz\MedtronicParser\Data\DeviceSettings;
use Ccharz\MedtronicParser\DeviceSettingsProfiles\DeviceSettingsProfileDeV1;
use Ccharz\MedtronicParser\DeviceSettingsProfiles\DeviceSettingsProfileDeV2;
use Smalot\PdfParser\Parser;
use UnexpectedValueException;

class DeviceSettingsParser
{
    public function __construct(
        protected readonly string $filepath,
        protected readonly string $timezone
    ) {}

    public function parse(): DeviceSettings
    {
        $parser = new Parser;
        $pdf = $parser->parseFile($this->filepath);
        $pages = $pdf->getPages();
        $deviceSettingsProfile = null;
        $deviceSettings = new DeviceSettings;

        foreach ($pages as $page) {
            $page_content = $page->getDataTm();
            $is_device_settings_page = false;

            if (! isset($deviceSettingsProfile)) {
                foreach ([
                    DeviceSettingsProfileDeV2::class,
                    DeviceSettingsProfileDeV1::class,
                ] as $deviceSettingsProfileVersion) {
                    if ($deviceSettingsProfileVersion::detect($page_content)) {
                        $deviceSettingsProfile = new $deviceSettingsProfileVersion(
                            $deviceSettings
                        );
                        $is_device_settings_page = true;
                        break;
                    }
                }
            } elseif ($deviceSettingsProfile::detect($page_content)) {
                $is_device_settings_page = true;
            }

            if (! $is_device_settings_page || ! $deviceSettingsProfile) {
                continue;
            }

            $deviceSettingsProfile->parsePage($page_content);

        }

        if ($deviceSettings->device_settings_profile === null) {
            throw new UnexpectedValueException('PDF Version / Locale not detected');
        }

        return $deviceSettings;
        /*$this->parseFile($this->filepath);

        return [
            'created_at' => $this->getDate(),
            'smartguard' => $this->getSmartGuard(),
            'correction_factor' => $this->getCorrectionFactor(),
            /*
            'basal_rates' => $this->getBasalRates(),
            'target_blood_sugar' => $this->getTargetBloodSugar(),
            'carb_ratio_factor' => $this->getCarbRatioFactor(),
            // 'insulin_action_in_minutes' => $this->getMinutesOfInsulinAction(),
        ];*/
    }
}
