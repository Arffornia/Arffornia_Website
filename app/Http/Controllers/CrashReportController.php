<?php

namespace App\Http\Controllers;

use App\Http\Requests\AnswerReportRequest;
use App\Models\CrashReport;
use App\Services\CrashReportService;
use App\Support\Toast;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CrashReportController extends Controller
{
    // Two texts of 1 MB keep a request near the 2 MB budget agreed for the beta.
    private const MAX_TEXT = 1_048_576;

    public function __construct(private CrashReportService $crashReports) {}

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'environment' => ['required', 'string', Rule::in(CrashReport::ENVIRONMENTS)],
            'launcher_version' => ['nullable', 'string', 'max:64'],
            'exit_code' => ['nullable', 'integer', 'between:-4294967296,4294967295'],
            'comment' => ['nullable', 'string', 'max:2000'],
            'crash_report' => ['nullable', 'required_without:latest_log', 'string', 'max:'.self::MAX_TEXT],
            'latest_log' => ['nullable', 'required_without:crash_report', 'string', 'max:'.self::MAX_TEXT],
        ]);

        $report = $this->crashReports->store($request->user(), $data);

        return response()->json(['id' => $report->id], 201);
    }

    public function adminIndex(): View
    {
        $reports = CrashReport::with('user:id,name')
            ->select(['id', 'user_id', 'environment', 'launcher_version', 'exit_code', 'first_exception', 'comment', 'notified_at', 'status', 'created_at'])
            ->orderByDesc('id')
            ->paginate(50);

        return view('admin.crash_reports_index', ['reports' => $reports]);
    }

    public function adminShow(CrashReport $crashReport): View
    {
        return view('admin.crash_reports_show', ['report' => $crashReport->load('user:id,name,uuid')]);
    }

    public function answer(AnswerReportRequest $request, CrashReport $crashReport): RedirectResponse
    {
        $crashReport->forceFill($request->answer())->save();
        Toast::success(__('admin.answer.saved', ['id' => $crashReport->id]));

        return redirect()->route('admin.crash-reports.index');
    }
}
