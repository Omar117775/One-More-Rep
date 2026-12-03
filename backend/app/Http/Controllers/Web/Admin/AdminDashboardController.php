<?php

namespace App\Http\Controllers\Web\Admin;

use App\Enums\Enums\AuditAction;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\CoachTraineeRelationship;
use App\Models\Exercise;
use App\Models\Role;
use App\Models\User;
use App\Models\WorkoutProgram;
use App\Models\WorkoutSession;
use App\Services\Account\AccountDeletionService;
use App\Services\Audit\AuditLogger;
use App\Support\Database\LikeEscaper;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Throwable;

class AdminDashboardController extends Controller
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function index(): View
    {
        $admin = Auth::user();

        // Global User Counts
        $totalUsers = User::count();
        $traineeCount = User::whereHas('roles', fn ($q) => $q->where('name', 'trainee'))->count();
        $coachCount = User::whereHas('roles', fn ($q) => $q->where('name', 'coach'))->count();
        $adminCount = User::whereHas('roles', fn ($q) => $q->where('name', 'super_admin'))->count();

        // System Activity Counts
        $activeRelationships = CoachTraineeRelationship::where('status', 'active')->count();
        $totalPrograms = WorkoutProgram::where('owner_type', 'coach')->count();
        $totalExercises = Exercise::count();
        $totalSessionsLogged = WorkoutSession::count();

        // Recent Audit Logs
        $recentAuditLogs = AuditLog::with('actor')->latest()->take(8)->get();

        // Recent User Registrations
        $recentUsers = User::with('roles')->latest()->take(6)->get();

        return view('admin.dashboard', [
            'admin' => $admin,
            'totalUsers' => $totalUsers,
            'traineeCount' => $traineeCount,
            'coachCount' => $coachCount,
            'adminCount' => $adminCount,
            'activeRelationships' => $activeRelationships,
            'totalPrograms' => $totalPrograms,
            'totalExercises' => $totalExercises,
            'totalSessionsLogged' => $totalSessionsLogged,
            'recentAuditLogs' => $recentAuditLogs,
            'recentUsers' => $recentUsers,
        ]);
    }

    public function users(Request $request): View
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', 'string', 'max:50'],
            'active' => ['nullable', 'string', 'in:0,1,true,false'],
        ]);

        $query = User::with(['roles', 'traineeProfile', 'coachProfile']);

        if ($search = $request->input('search')) {
            LikeEscaper::whereContains($query, ['name', 'email'], (string) $search);
        }

        if ($role = $request->input('role')) {
            $query->whereHas('roles', fn ($q) => $q->where('name', $role));
        }

        if ($request->has('active') && $request->input('active') !== '') {
            $query->where('is_active', $request->boolean('active'));
        }

        $users = $query->latest()->paginate(20)->withQueryString();
        $roles = Role::all();

        return view('admin.users.index', [
            'users' => $users,
            'roles' => $roles,
            'search' => $search,
            'currentRole' => $role,
        ]);
    }

    public function toggleUserStatus(int $id): RedirectResponse
    {
        // Prevent an administrator from disabling their own account.
        if ($id === Auth::id()) {
            return back()->with('error', __('You cannot change your own administrator account status.'));
        }

        $user = null;
        $protected = false;
        $deleted = false;

        try {
            DB::transaction(function () use ($id, &$user, &$protected, &$deleted) {
                $user = User::query()->lockForUpdate()->findOrFail($id);

                if ($user->isSuperAdmin()) {
                    $protected = true;

                    return;
                }

                // E2E 2026-12-03: a de-identified (deleted) account offered "Enable Account". Deletion is final.
                if ($user->account_deleted_at !== null) {
                    $deleted = true;

                    return;
                }

                $user->is_active = ! $user->is_active;
                $user->save();

                if (! $user->is_active) {
                    $this->revokeAccess($user);
                }

                $this->auditLogger->log(
                    Auth::user(),
                    AuditAction::USER_STATUS_CHANGED->value,
                    $user,
                    [
                        'target_user_id' => $user->id,
                        'is_active' => $user->is_active,
                    ],
                );
            });
        } catch (ModelNotFoundException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', __('Unable to update the user account. No changes were made.'));
        }

        if ($protected) {
            return back()->with('error', __('Super admin accounts cannot be enabled or disabled from the web console.'));
        }

        if ($deleted) {
            return back()->with('error', __('A deleted account cannot be enabled or disabled.'));
        }

        return back()->with('success', $user->is_active
            ? __('User account :email has been enabled.', ['email' => $user->email])
            : __('User account :email has been disabled.', ['email' => $user->email]));
    }

    /** Super-admin account deletion (origin `admin`): reason and an explicit confirmation are mandatory. */
    public function deleteUser(Request $request, int $id): RedirectResponse
    {
        // Own error bag: the grant form on the same page also has a `reason` field (E2E 2026-12-03).
        $input = $request->validateWithBag('deleteAccount', [
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
            'confirm' => ['accepted'],
        ]);

        $user = User::query()->findOrFail($id);

        try {
            app(AccountDeletionService::class)->delete($user, AccountDeletionService::ORIGIN_ADMIN, Auth::user(), $input['reason']);
        } catch (ApiException $e) {
            // A super admin target (including the admin themselves) is a plain 403, like the API.
            if ($e->getStatusCode() === 403) {
                throw $e;
            }

            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.users')->with('success', __('The account has been deleted and its personal data erased.'));
    }

    /**
     * A disabled account loses API tokens and browser sessions immediately.
     */
    private function revokeAccess(User $user): void
    {
        $user->tokens()->delete();

        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))
                ->table((string) config('session.table', 'sessions'))
                ->where('user_id', $user->id)
                ->delete();
        }
    }
}
