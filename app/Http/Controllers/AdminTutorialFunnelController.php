<?php

namespace App\Http\Controllers;

use App\Tutorials\TutorialFunnel;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** The tutorial funnel page of the admin statistics (spec 023 Telemetry): where players give up. */
class AdminTutorialFunnelController extends Controller
{
    public function __construct(private readonly TutorialFunnel $funnel) {}

    public function show(Request $request): View
    {
        $versions = $this->funnel->versions();
        $selected = $this->funnel->latest();
        $tutorial = $request->query('tutorial');
        if (is_string($tutorial) && isset($versions[$tutorial])) {
            $version = (int) $request->query('version', $versions[$tutorial][0]);
            $selected = ['tutorial' => $tutorial, 'version' => in_array($version, $versions[$tutorial], true) ? $version : $versions[$tutorial][0]];
        }

        return view('admin.tutorial_funnel', [
            'versions' => $versions,
            'selected' => $selected,
            'funnel' => $selected === null ? null : $this->funnel->funnel($selected['tutorial'], $selected['version']),
            'retentionDays' => (int) config('tutorial.telemetry_retention_days'),
        ]);
    }
}
