<?php

namespace Tests\Unit;

use Illuminate\Support\Env;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FeatureSwitchConfigTest extends TestCase
{
    private const SWITCHES = ['contracts' => 'ORBITAL_CONTRACT_ENABLED', 'payments' => 'PAYMENTS_ENABLED', 'recap' => 'LOGIN_RECAP_ENABLED'];

    protected function tearDown(): void
    {
        foreach (self::SWITCHES as $variable) {
            Env::getRepository()->clear($variable);
        }
        parent::tearDown();
    }

    /** @return iterable<string, array{string, string, bool}> */
    public static function values(): iterable
    {
        $values = ['off' => false, 'no' => false, 'false' => false, '0' => false, '' => false, 'on' => true, 'yes' => true, 'true' => true, '1' => true];
        foreach (array_keys(self::SWITCHES) as $file) {
            foreach ($values as $value => $isEnabled) {
                yield "{$file} \"{$value}\"" => [$file, (string) $value, $isEnabled];
            }
        }
    }

    #[DataProvider('values')]
    public function test_a_feature_switch_reads_the_usual_words_for_on_and_off(string $file, string $value, bool $isEnabled): void
    {
        Env::getRepository()->set(self::SWITCHES[$file], $value);

        $this->assertSame($isEnabled, (require config_path("{$file}.php"))['enabled']);
    }
}
