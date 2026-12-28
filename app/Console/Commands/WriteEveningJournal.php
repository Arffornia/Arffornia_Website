<?php

namespace App\Console\Commands;

use App\Recap\Evening;
use App\Recap\EveningJournal;
use Illuminate\Console\Command;
use InvalidArgumentException;
use Symfony\Component\Console\Output\OutputInterface;

class WriteEveningJournal extends Command
{
    private const LOCALES = ['en', 'fr'];

    protected $signature = 'evening:journal
        {--from= : Paris time, "2026-12-28 20:00"; yesterday 18:00 by default}
        {--to= : Paris time, at most 24 hours later; 04:00 by default}
        {--locale=fr : fr or en}';

    protected $description = 'Writes the journal of an evening in a few sentences, to paste in a chat. Sends nothing.';

    public function handle(EveningJournal $journal): int
    {
        $locale = (string) $this->option('locale');
        if (! in_array($locale, self::LOCALES, true)) {
            $this->error('--locale must be one of: '.implode(', ', self::LOCALES).'.');

            return self::FAILURE;
        }
        try {
            $evening = Evening::of($this->option('from'), $this->option('to'));
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        // Raw: a team called "<info>" is not a console tag.
        $this->output->writeln($journal->text($evening, $locale), OutputInterface::OUTPUT_RAW);

        return self::SUCCESS;
    }
}
