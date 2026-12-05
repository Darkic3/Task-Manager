<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Services\Measure\ProjectRateStatsService;
use Illuminate\Support\Facades\Auth;

class ProjectRateController extends Controller
{
    public function apply(Project $project)
    {
        abort_if($project->user_id !== Auth::id(), 403);
        $rate = ProjectRateStatsService::apply($project);
        if ($rate === null) {
            return back()->withErrors(['rate' => __('No suggestion available right now.')]);
        }

        return back()->with('success', __('Project speed updated.'));
    }

    public function dismiss(Project $project)
    {
        abort_if($project->user_id !== Auth::id(), 403);
        ProjectRateStatsService::dismiss($project);

        return back()->with('success', __('Suggestion dismissed.'));
    }
}
