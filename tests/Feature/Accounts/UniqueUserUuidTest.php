<?php

namespace Tests\Feature\Accounts;

use App\Models\MoneyLedgerEntry;
use App\Models\Progression;
use App\Models\ServiceAccount;
use App\Models\Stage;
use App\Models\User;
use App\Repositories\UserRepository;
use App\Services\UserService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class UniqueUserUuidTest extends TestCase
{
    use RefreshDatabase;

    private const UUID = '069a79f444e94726a5befca90e38aaf5';

    private const DASHED_UPPERCASE_UUID = '069A79F4-44E9-4726-A5BE-FCA90E38AAF5';

    protected function setUp(): void
    {
        parent::setUp();
        Stage::factory()->create(['number' => 1]);
    }

    public function test_the_database_refuses_a_second_account_for_a_uuid(): void
    {
        User::factory()->create(['uuid' => self::UUID]);

        $this->expectException(UniqueConstraintViolationException::class);
        User::factory()->create(['uuid' => self::UUID]);
    }

    public function test_creating_an_account_that_exists_returns_it_and_leaves_no_side_record(): void
    {
        $first = app(UserRepository::class)->createUser('Notch', self::UUID);

        $second = app(UserRepository::class)->createUser('Notch', self::UUID);

        $this->assertTrue($first->wasRecentlyCreated);
        $this->assertFalse($second->wasRecentlyCreated);
        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, Progression::count());
        $this->assertSame(1, MoneyLedgerEntry::count());
    }

    public function test_a_uuid_is_stored_the_same_way_whatever_its_case_and_dashes(): void
    {
        $this->assertSame(self::UUID, app(UserService::class)->getCleanPlayerUuid(self::DASHED_UPPERCASE_UUID));
    }

    public function test_the_migration_stops_before_any_change_when_a_uuid_has_two_accounts(): void
    {
        $this->migration()->down();
        User::factory()->create(['uuid' => self::UUID]);
        User::factory()->create(['uuid' => self::DASHED_UPPERCASE_UUID]);
        $before = DB::table('users')->orderBy('id')->get()->toArray();

        $message = null;
        try {
            $this->migration()->up();
        } catch (RuntimeException $e) {
            $message = $e->getMessage();
        }

        $this->assertStringContainsString('users:list-duplicates', (string) $message);
        $this->assertStringNotContainsStringIgnoringCase(self::UUID, (string) $message);
        $this->assertFalse(Schema::hasIndex('users', ['uuid'], 'unique'));
        $this->assertEquals($before, DB::table('users')->orderBy('id')->get()->toArray());
    }

    public function test_the_migration_stops_when_a_lone_account_stores_its_uuid_in_another_format(): void
    {
        $this->migration()->down();
        User::factory()->create(['uuid' => self::DASHED_UPPERCASE_UUID]);

        try {
            $this->migration()->up();
            $this->fail('The migration ran.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('1 account(s) store their UUID with dashes or capitals', $e->getMessage());
        }

        $this->assertFalse(Schema::hasIndex('users', ['uuid'], 'unique'));
    }

    public function test_the_migration_adds_the_index_when_every_uuid_has_one_account(): void
    {
        $this->migration()->down();
        User::factory()->count(3)->create();

        $this->migration()->up();

        $this->assertTrue(Schema::hasIndex('users', ['uuid'], 'unique'));
    }

    public function test_the_command_lists_duplicates_by_id_without_personal_data(): void
    {
        $this->migration()->down();
        $first = User::factory()->create(['uuid' => self::UUID, 'name' => 'Notch']);
        $other = User::factory()->create(['name' => 'Jeb']);
        $second = User::factory()->create(['uuid' => self::DASHED_UPPERCASE_UUID, 'name' => 'Notch']);

        $status = Artisan::call('users:list-duplicates');
        $output = Artisan::output();

        $this->assertSame(1, $status);
        $this->assertMatchesRegularExpression("/\\|\\s*2\\s*\\|\\s*{$first->id}, {$second->id}\\s*\\|/", $output);
        $this->assertStringNotContainsStringIgnoringCase('notch', $output);
        $this->assertStringNotContainsStringIgnoringCase(self::UUID, $output);
        $this->assertStringNotContainsString($other->uuid, $output);
    }

    public function test_the_command_lists_accounts_that_store_their_uuid_in_another_format(): void
    {
        $account = User::factory()->create(['uuid' => self::DASHED_UPPERCASE_UUID]);

        $this->artisan('users:list-duplicates')->expectsOutputToContain("user ids: {$account->id}.")->assertFailed();
    }

    public function test_a_server_join_that_loses_the_creation_answers_that_the_player_exists(): void
    {
        $existing = app(UserRepository::class)->createUser('Notch', self::UUID);
        $token = ServiceAccount::factory()->create(['roles' => 'user_editor'])->createToken('test')->plainTextToken;
        // The first lookup runs before the parallel request has committed its account.
        $this->partialMock(UserRepository::class)->shouldReceive('getUserByUuid')->twice()->andReturn(null, $existing->fresh());

        $response = $this->withToken($token)->postJson('/api/player/ensure-exists', ['uuid' => self::UUID, 'username' => 'Notch']);

        $response->assertOk()->assertExactJson(['status' => 'exists']);
        $this->assertSame(1, User::count());
    }

    public function test_the_command_succeeds_when_there_is_no_duplicate(): void
    {
        User::factory()->count(2)->create();

        $this->artisan('users:list-duplicates')->expectsOutputToContain('No duplicate')->assertSuccessful();
    }

    private function migration(): Migration
    {
        return require database_path('migrations/2026_12_22_000001_add_unique_index_to_users_uuid.php');
    }
}
