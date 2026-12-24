<?php

namespace App\Services;

use App\Models\CrashReport;
use App\Models\ProblemReport;
use App\Models\User;
use App\Support\ReportStatus;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** The reports a player sent, from the game and from the launcher, as their author may read them. */
class PlayerReportService
{
    private const LIMIT = 50;

    /** @return Collection<int, array{kind: string, number: int, text: ?string, status: ReportStatus, reply: ?string, sent_at: ?Carbon}> newest first */
    public function of(User $user): Collection
    {
        // A report sent before the account existed holds only the Minecraft UUID until the daily job links it.
        $problems = ProblemReport::where(fn ($query) => $query->where('user_id', $user->id)->orWhere('player_uuid', $user->uuid))
            ->orderByDesc('id')->limit(self::LIMIT)->get(['id', 'message', 'status', 'staff_reply', 'created_at'])
            ->map(fn (ProblemReport $report) => $this->row('problem', $report, $report->message));
        $crashes = CrashReport::where('user_id', $user->id)
            ->orderByDesc('id')->limit(self::LIMIT)->get(['id', 'comment', 'status', 'staff_reply', 'created_at'])
            ->map(fn (CrashReport $report) => $this->row('crash', $report, $report->comment));

        return $problems->toBase()->concat($crashes)->sortByDesc('sent_at')->take(self::LIMIT)->values();
    }

    /** @return array{kind: string, number: int, text: ?string, status: ReportStatus, reply: ?string, sent_at: ?Carbon} */
    private function row(string $kind, ProblemReport|CrashReport $report, ?string $text): array
    {
        return [
            'kind' => $kind, 'number' => $report->id, 'text' => $text, 'status' => $report->status,
            'reply' => $report->staff_reply, 'sent_at' => $report->created_at,
        ];
    }
}
