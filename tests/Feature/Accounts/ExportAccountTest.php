<?php

namespace Tests\Feature\Accounts;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Api\ApiTestCase;

class ExportAccountTest extends ApiTestCase
{
    public function test_the_export_holds_the_players_data_and_no_secret(): void
    {
        $player = $this->player(['name' => 'Curious']);
        $other = $this->player(['name' => 'Someone_Else']);
        $token = $player->createToken('launcher');
        DB::table('votes')->insert(['user_id' => $player->id, 'site' => 'smc', 'ip_address' => '203.0.113.7']);
        DB::table('votes')->insert(['user_id' => $other->id, 'site' => 'smc', 'ip_address' => '203.0.113.8']);
        DB::table('problem_reports')->insert([
            'report_uuid' => (string) Str::uuid(), 'player_uuid' => $player->uuid, 'message' => '<info>Bloqué</info>', 'context' => '{"fps": 60}',
        ]);
        DB::table('progression_milestones')->insert([
            ['progression_id' => $player->active_progression_id, 'milestone_key' => 'mine', 'completed_at' => now(), 'completed_by' => $player->uuid],
            ['progression_id' => $player->active_progression_id, 'milestone_key' => 'theirs', 'completed_at' => now(), 'completed_by' => $other->uuid],
        ]);

        $this->assertSame(0, Artisan::call('account:export', ['player' => Str::of($player->uuid)->replaceMatches('/^(.{8})(.{4})(.{4})(.{4})/', '$1-$2-$3-$4-')->toString()]));
        $json = Artisan::output();
        $export = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame('Curious', $export['account']['name']);
        $this->assertSame(['203.0.113.7'], array_column($export['records']['votes'], 'ip_address'));
        $this->assertSame('<info>Bloqué</info>', $export['records']['problem_reports'][0]['message']);
        $this->assertSame(['fps' => 60], $export['records']['problem_reports'][0]['context']);
        $this->assertSame(['mine', 'theirs'], array_column($export['progressions'][0]['milestones'], 'milestone_key'));
        $this->assertStringNotContainsString($token->accessToken->token, $json);
        $this->assertStringNotContainsString($other->uuid, $json);
    }

    public function test_an_unknown_player_is_an_error(): void
    {
        $this->artisan('account:export', ['player' => 'Nobody'])->expectsOutputToContain('No account for Nobody.')->assertFailed();
    }
}
