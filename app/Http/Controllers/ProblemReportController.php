<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProblemReportRequest;
use App\Models\ProblemReport;
use App\Services\ProblemReportService;
use App\Support\Toast;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class ProblemReportController extends Controller
{
    public function __construct(private readonly ProblemReportService $problemReports) {}

    public function store(StoreProblemReportRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['id'] = strtolower($data['id']);

        // A repeat of a report already stored (the answer was lost) gets the same number and costs nothing.
        $report = $this->problemReports->findByReportUuid($data['id']);
        if ($report === null) {
            $retryAfter = $this->problemReports->secondsUntilAllowed($data['player_uuid']);
            // Asked again: the first request with this id may have been stored since, and taken the last allowed report.
            $report = $retryAfter === null
                ? $this->problemReports->store($data)
                : $this->problemReports->findByReportUuid($data['id']);
            if ($report === null) {
                return response()->json(
                    ['message' => __('api.problem_report.too_many'), 'retry_after' => $retryAfter],
                    Response::HTTP_TOO_MANY_REQUESTS,
                    ['Retry-After' => $retryAfter],
                );
            }
        }
        if ($report->player_uuid !== $data['player_uuid']) {
            return response()->json(['message' => __('api.problem_report.id_taken')], Response::HTTP_CONFLICT);
        }

        return response()->json(
            ['number' => $report->id],
            $report->wasRecentlyCreated ? Response::HTTP_CREATED : Response::HTTP_OK,
        );
    }

    public function adminIndex(Request $request): View
    {
        $handled = $request->query('status') === 'handled';
        $reports = ProblemReport::with('user:id,name')
            ->select(['id', 'user_id', 'player_uuid', 'message', 'context', 'handled_at', 'created_at'])
            ->selectRaw('screenshot is not null as has_screenshot')
            ->whereNull('handled_at', not: $handled)
            ->orderByDesc('id')
            ->paginate(50)
            ->withQueryString();

        return view('admin.problem_reports_index', ['reports' => $reports, 'handled' => $handled]);
    }

    public function adminShow(ProblemReport $problemReport): View
    {
        return view('admin.problem_reports_show', ['report' => $problemReport->load('user:id,name')]);
    }

    public function screenshot(ProblemReport $problemReport): Response
    {
        abort_if($problemReport->screenshot === null, Response::HTTP_NOT_FOUND);

        // Bytes from a player's computer: a fixed type and a closed policy, so a browser can only draw them.
        return response((string) base64_decode($problemReport->screenshot), Response::HTTP_OK, [
            'Content-Type' => 'image/jpeg',
            'Content-Disposition' => "inline; filename=\"problem-report-{$problemReport->id}.jpg\"",
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function updateHandled(Request $request, ProblemReport $problemReport): RedirectResponse
    {
        $handled = $request->validate(['handled' => ['required', 'boolean']])['handled'];
        $problemReport->forceFill(['handled_at' => $handled ? now() : null])->save();
        Toast::success(__($handled ? 'admin.problem.now_handled' : 'admin.problem.now_open', ['id' => $problemReport->id]));

        return redirect()->route('admin.problem-reports.index');
    }

    public function destroy(Request $request, ProblemReport $problemReport): RedirectResponse
    {
        $problemReport->delete();
        Log::info('problem_report.deleted', ['id' => $problemReport->id, 'admin_id' => $request->user()?->getAuthIdentifier()]);
        Toast::success(__('admin.problem.deleted', ['id' => $problemReport->id]));

        return redirect()->route('admin.problem-reports.index');
    }
}
