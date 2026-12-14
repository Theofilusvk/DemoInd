<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\ApplicationDatabase;
use App\Models\Deployment;
use App\Models\Stack;
use App\Models\User;
use Illuminate\Http\JsonResponse;

class AdminAnalyticsController extends Controller
{
    public function index(): JsonResponse
    {
        $totalUsers = User::count();
        $verifiedUsers = User::whereNotNull('email_verified_at')->count();
        $unverifiedUsers = $totalUsers - $verifiedUsers;
        $adminUsers = User::where('role', 'admin')->count();

        $totalApps = Application::count();
        $activeApps = Application::where('status', 'success')->count();
        $draftApps = Application::where('status', 'draft')->count();
        $stoppedApps = Application::where('status', 'stopped')->count();
        $failedApps = Application::where('status', 'failed')->count();

        $totalDeployments = Deployment::count();
        $successfulDeployments = Deployment::where('status', 'success')->count();
        $failedDeployments = Deployment::where('status', 'failed')->count();

        $totalDatabases = ApplicationDatabase::count();

        $stackBreakdown = Stack::withCount('applications')
            ->orderByDesc('applications_count')
            ->get(['id', 'name', 'slug', 'is_active'])
            ->map(fn (Stack $stack) => [
                'id' => $stack->id,
                'name' => $stack->name,
                'slug' => $stack->slug,
                'is_active' => (bool) $stack->is_active,
                'applications_count' => (int) $stack->applications_count,
            ])
            ->values();

        $databaseBreakdown = [
            'mysql' => ApplicationDatabase::where('engine', 'mysql')->count(),
            'pgsql' => ApplicationDatabase::where('engine', 'pgsql')->count(),
            'none' => Application::doesntHave('databases')->count(),
        ];

        $recentDeployments = Deployment::with(['appVersion.application.stack', 'appVersion.application.user'])
            ->latest('id')
            ->limit(10)
            ->get()
            ->map(function (Deployment $dep) {
                $app = $dep->appVersion?->application;

                return [
                    'id' => $dep->id,
                    'status' => $dep->status,
                    'target' => $dep->target,
                    'container_name' => $dep->container_name,
                    'url' => $dep->url,
                    'started_at' => $dep->started_at,
                    'finished_at' => $dep->finished_at,
                    'application_name' => $app?->name ?? '—',
                    'application_slug' => $app?->slug ?? '',
                    'stack_name' => $app?->stack?->name ?? '—',
                    'owner_name' => $app?->user?->name ?? '—',
                    'owner_email' => $app?->user?->email ?? '',
                ];
            })
            ->values();

        $recentUsers = User::withCount('applications')
            ->latest('id')
            ->limit(5)
            ->get()
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'is_verified' => $user->email_verified_at !== null,
                'applications_count' => (int) $user->applications_count,
                'created_at' => $user->created_at,
            ])
            ->values();

        return $this->ok([
            'summary' => [
                'total_users' => $totalUsers,
                'verified_users' => $verifiedUsers,
                'unverified_users' => $unverifiedUsers,
                'admin_users' => $adminUsers,
                'total_applications' => $totalApps,
                'active_applications' => $activeApps,
                'draft_applications' => $draftApps,
                'stopped_applications' => $stoppedApps,
                'failed_applications' => $failedApps,
                'total_deployments' => $totalDeployments,
                'successful_deployments' => $successfulDeployments,
                'failed_deployments' => $failedDeployments,
                'total_databases' => $totalDatabases,
            ],
            'stack_breakdown' => $stackBreakdown,
            'database_breakdown' => $databaseBreakdown,
            'recent_deployments' => $recentDeployments,
            'recent_users' => $recentUsers,
        ], 'Ringkasan analitik sistem DemoInd');
    }
}
