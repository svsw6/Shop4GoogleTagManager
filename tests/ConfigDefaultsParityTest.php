<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Tests;

use PHPUnit\Framework\TestCase;
use Shop4GoogleTagManager\Service\ConfigService;

class ConfigDefaultsParityTest extends TestCase
{
    private const ADMIN_PAGE = '/src/Resources/app/administration/src/module/s4gtm-settings/page/s4gtm-settings/index.js';

    public function testAdminDefaultsMatchBackend(): void
    {
        $backendKeys = array_merge(
            array_keys(ConfigService::DEFAULTS),
            array_keys(ConfigService::ENUM_DEFAULTS),
            array_keys(ConfigService::INT_DEFAULTS),
            array_keys(ConfigService::PATTERN_FIELDS),
        );

        static::assertSame(
            $this->sorted($backendKeys),
            $this->sorted($this->adminDefaultKeys()),
            'getDefaults() in s4gtm-settings/index.js weicht von ConfigService::DEFAULTS (+ PATTERN_FIELDS) ab.',
        );
    }

    public function testAdminDefaultValuesMatchBackend(): void
    {
        $expected = ConfigService::DEFAULTS;
        foreach (ConfigService::ENUM_DEFAULTS as $key => [, $default]) {
            $expected[$key] = $default;
        }
        foreach (ConfigService::INT_DEFAULTS as $key => $default) {
            $expected[$key] = $default;
        }
        foreach (array_keys(ConfigService::PATTERN_FIELDS) as $key) {
            $expected[$key] = '';
        }
        ksort($expected);

        $actual = $this->adminDefaultValues();
        ksort($actual);

        static::assertSame(
            $expected,
            $actual,
            'getDefaults() in s4gtm-settings/index.js weicht in den Werten von ConfigService ab.',
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function adminDefaultValues(): array
    {
        $block = $this->defaultsBlock();

        preg_match_all("/(\w+):\s*('[^']*'|true|false|-?\d+)\s*,/", $block, $matches, \PREG_SET_ORDER);

        $values = [];
        foreach ($matches as $match) {
            $values[$match[1]] = match (true) {
                $match[2] === 'true' => true,
                $match[2] === 'false' => false,
                str_starts_with($match[2], "'") => trim($match[2], "'"),
                default => (int) $match[2],
            };
        }

        return $values;
    }

    /**
     * @return string[]
     */
    private function adminDefaultKeys(): array
    {
        preg_match_all('/(\w+):/', $this->defaultsBlock(), $matches);

        return $matches[1];
    }

    private function defaultsBlock(): string
    {
        $js = file_get_contents(dirname(__DIR__) . self::ADMIN_PAGE);
        static::assertIsString($js, 's4gtm-settings/index.js konnte nicht gelesen werden.');

        static::assertSame(
            1,
            preg_match('/getDefaults\(\)\s*\{\s*return\s*\{(.*?)\};/s', $js, $block),
            'getDefaults()-Block in index.js nicht gefunden.',
        );

        return $block[1];
    }

    /**
     * @param string[] $values
     * @return string[]
     */
    private function sorted(array $values): array
    {
        sort($values);

        return $values;
    }
}
