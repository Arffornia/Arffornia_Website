<?php

namespace App\Console\Commands;

use App\Accounts\PlayerAccounts;
use Illuminate\Console\Command;
use RuntimeException;
use Symfony\Component\Console\Output\OutputInterface;

class ExportAccount extends Command
{
    protected $signature = 'account:export {player : Minecraft name or UUID}';

    protected $description = 'Prints, as JSON, everything the website holds about a player.';

    public function handle(PlayerAccounts $accounts): int
    {
        try {
            $user = $accounts->find((string) $this->argument('player'));
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        // Raw: a player's text may look like console markup.
        $this->output->writeln((string) json_encode(
            $accounts->export($user),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR,
        ), OutputInterface::OUTPUT_RAW);

        return self::SUCCESS;
    }
}
