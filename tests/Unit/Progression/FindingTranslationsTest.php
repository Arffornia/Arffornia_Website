<?php

namespace Tests\Unit\Progression;

use App\Progression\ModelValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The editor's Checks panel translates findings by code; a code without a line would show raw English in French. */
class FindingTranslationsTest extends TestCase
{
    /** @return array<string, array{string}> */
    public static function codes(): array
    {
        $source = file_get_contents(dirname(__DIR__, 3).'/app/Progression/ModelValidator.php');
        preg_match_all("/new Finding\\('[a-z]+', '([a-z_]+)'/", $source, $matches);
        $codes = array_values(array_unique([...$matches[1], 'tables_changed']));

        return array_combine($codes, array_map(fn (string $code) => [$code], $codes));
    }

    #[DataProvider('codes')]
    public function test_every_finding_code_has_a_group_title_and_a_message_in_both_locales(string $code): void
    {
        foreach (['en', 'fr'] as $locale) {
            $lines = trans('progression_editor.js', [], $locale);

            $this->assertArrayHasKey("finding_group.{$code}", $lines, "{$locale}: finding_group.{$code}");
            if ($code !== 'schema') {
                $this->assertArrayHasKey("finding.{$code}", $lines, "{$locale}: finding.{$code}");
            }
        }
    }

    public function test_rule_findings_carry_the_values_their_message_needs(): void
    {
        $document = [
            'stages' => [['number' => 1], ['number' => 2]],
            'graphs' => [['key' => 'g']],
            'milestones' => [
                ['key' => 'g/a', 'graph' => 'g', 'stage' => 1, 'requires' => ['g/b'], 'validation' => null, 'description' => ['en' => 'x']],
                ['key' => 'g/b', 'graph' => 'g', 'stage' => 2, 'requires' => [], 'validation' => null, 'description' => ['en' => 'x']],
            ],
        ];

        $later = array_values(array_filter((new ModelValidator)->ruleFindings($document), fn ($f) => $f->code === 'requires_later_stage'));

        $this->assertSame(['stage' => 1, 'required' => 'g/b', 'required_stage' => 2], $later[0]->params);
    }
}
