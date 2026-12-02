<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\EventAttendance;
use App\Models\JobRole;
use App\Models\DoopLabRoadmap;
use App\Models\Quest;
use App\Models\QuestGroup;
use App\Models\StudyGroup;
use App\Models\StudyGroupJoinRequest;
use App\Notifications\JoinGroupRequestRejectedNotification;
use App\Models\User;
use App\Services\Grading\QuestGradeAggregator;
use App\Services\LevelingService;
use App\Services\StudyGroupStaffAccessService;
use App\Support\Cache\CacheVersion;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Support\Facades\Auth;

class AdminStudyGroupController extends Controller
{
    public function createRedesign(Request $request): Response
    {
        abort_unless($request->user()?->isAdmin(), 403);

        return Inertia::render('Redesign/AdminDashboard/StudyGroupForm', [
            'group' => null,
            'jobs' => JobRole::query()->active()->orderBy('name')->get(['id', 'name']),
            'selectedJobId' => (int) $request->query('job_id', 0),
        ]);
    }

    public function editRedesign(Request $request, string $uuid, StudyGroupStaffAccessService $access): Response
    {
        abort_unless($request->user()?->isAdmin(), 403);
        $group = StudyGroup::query()->where('uuid', $uuid)->firstOrFail();
        abort_unless($access->canAccess($request->user(), $group), 403);

        return Inertia::render('Redesign/AdminDashboard/StudyGroupForm', [
            'group' => $group->only(['uuid', 'name', 'description', 'job_id', 'max_members', 'min_level', 'attendance_weight_percent']),
            'jobs' => JobRole::query()->active()->orderBy('name')->get(['id', 'name']),
            'selectedJobId' => (int) $group->job_id,
        ]);
    }

     public function manage(Request $request, StudyGroupStaffAccessService $access)
{
    $validated = $request->validate([
        'search' => ['nullable', 'string', 'max:255'],
        'view' => ['nullable', 'in:active,pending,trash'],
        'job_id' => ['nullable', 'integer', 'exists:job_roles,id'],
    ]);
    $search = trim((string) ($validated['search'] ?? ''));
    $view = (string) ($validated['view'] ?? 'active');
    $jobId = $validated['job_id'] ?? null;

    return Inertia::render('Redesign/AdminDashboard/StudyGroups', [
        'groups' => StudyGroup::query()
            ->tap(fn ($query) => $access->scopeAccessibleGroups($query, auth()->user()))
            ->when($view === 'trash', fn ($query) => $query->onlyTrashed())
            ->when($view === 'pending', fn ($query) => $query->whereHas('joinRequests', fn ($requests) => $requests
                ->where('status', 'pending')
                ->whereHas('user', fn ($users) => $users->whereNotIn('role', User::staffRoles()))))
            ->when($jobId, fn ($query) => $query->where('job_id', $jobId))
            ->with('job:id,name')
            ->withCount('staff as staff_count')
            ->withCount('quests as quests_count')
            ->withCount([
                'users as users_count' => fn ($userQuery) => $userQuery->whereNotIn('users.role', User::staffRoles()),
                'joinRequests as pending_requests_count' => function ($q) {
                    $q->where('status', 'pending')
                        ->whereHas('user', fn ($users) => $users->whereNotIn('role', User::staffRoles()));
                },
            ])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%")
                        ->orWhere('invite_code', 'like', "%{$search}%");
                });
            })
            ->latest()
            ->paginate(10)
            ->withQueryString(),
        'filters' => [
            'search' => $search,
            'view' => $view,
            'job_id' => $jobId,
        ],
        'jobs' => JobRole::query()->active()->orderBy('name')->get(['id', 'name', 'slug']),
    ]);
}
     
    public function store(Request $request)
    {
        // Pastikan hanya admin (sesuaikan dengan logic middleware/role kamu)
        if (!Auth::user()->isAdmin()) {
            abort(403, 'UNAUTHORIZED_ACCESS');
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'max_members' => 'required|integer|min:1',
            'min_level' => 'required|integer|min:1|max:100',
            'attendance_weight_percent' => 'nullable|integer|min:0|max:100',
            'job_id' => 'required|exists:job_roles,id',
        ]);

        // Karena Model StudyGroup sudah pakai HasUuids, 
        // kita tidak perlu menulis 'uuid' => Str::uuid() di sini.
        StudyGroup::create([
            'name' => $request->name,
            'description' => $request->description,
            'max_members' => $request->max_members,
            'min_level' => (int) $request->min_level,
            'attendance_weight_percent' => (int) ($request->attendance_weight_percent ?? 30),
            'job_id' => (int) $request->job_id,
            'invite_code' => $this->generateUniqueInviteCode(),
        ]);

        CacheVersion::bump('study_groups');

        return $request->boolean('redesign')
            ? redirect()->route('redesign.study-groups')->with('message', 'NEW_PARTY_ESTABLISHED')
            : back()->with('message', 'NEW_PARTY_ESTABLISHED');
    }


    public function update(Request $request, $uuid)
    {
        abort_unless(auth()->user()?->isAdmin(), 403, 'ADMIN_ONLY_STUDY_GROUP_MUTATION');

        $group = StudyGroup::where('uuid', $uuid)->firstOrFail();
        $oldJobId = (int) ($group->job_id ?? 0);

        $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'max_members' => 'required|integer|min:1',
            'min_level' => 'required|integer|min:1|max:100',
            'attendance_weight_percent' => 'nullable|integer|min:0|max:100',
            'job_id' => 'required|exists:job_roles,id',
        ]);

        $newJobId = (int) $request->job_id;

        if ($newJobId !== $oldJobId) {
            $memberIds = $group->users()->pluck('users.id');

            if ($memberIds->isNotEmpty()) {
                $hasConflicts = StudyGroup::query()
                    ->where('id', '!=', $group->id)
                    ->whereIn('id', function ($q) use ($memberIds) {
                        $q->from('group_user')
                            ->select('study_group_id')
                            ->whereIn('user_id', $memberIds)
                            ->whereNull('deleted_at');
                    })
                    ->where('job_id', '!=', $newJobId)
                    ->exists();

                if ($hasConflicts) {
                    return back()->withErrors([
                        'job_id' => 'JOB_CONFLICT: Some current members belong to groups with different jobs.',
                    ]);
                }
            }
        }

        $group->update([
            'name' => $request->name,
            'description' => $request->description,
            'max_members' => $request->max_members,
            'min_level' => (int) $request->min_level,
            'attendance_weight_percent' => (int) ($request->attendance_weight_percent ?? $group->attendance_weight_percent ?? 30),
            'job_id' => $newJobId,
        ]);

        CacheVersion::bump('study_groups');

        if ($newJobId !== $oldJobId) {
            User::query()
                ->whereIn('id', function ($q) use ($group) {
                    $q->from('group_user')
                        ->select('user_id')
                        ->where('study_group_id', $group->id)
                        ->whereNull('deleted_at');
                })
                ->update(['job_id' => $newJobId]);
        }

        return $request->boolean('redesign')
            ? redirect()->route('redesign.study-groups')->with('message', 'DATA_UPDATED_SUCCESSFULLY')
            : back()->with('message', 'DATA_UPDATED_SUCCESSFULLY');
    }

    public function detail($uuid, StudyGroupStaffAccessService $access)
    {
        $group = StudyGroup::query()
            ->with([
                'staff' => fn ($query) => $query->select('users.id', 'users.name', 'users.username', 'users.email', 'users.role')->orderBy('users.name'),
            ])
            ->where('uuid', $uuid)
            ->firstOrFail();

        if (! $access->canAccess(auth()->user(), $group)) {
            abort(403, 'STUDY_GROUP_STAFF_ACCESS_DENIED');
        }

        if (request()->routeIs('redesign.study-groups.show')) {
            $group->loadCount(['quests', 'events', 'roadmaps']);
        }

        [$attendanceWeight, $questWeight] = $this->performanceWeights($group);

        return Inertia::render('Redesign/AdminDashboard/StudyGroupDetail', [
            'group' => $group,
            'performanceWeights' => [
                'attendance' => $attendanceWeight,
                'quest' => $questWeight,
            ],
            'questGroups' => QuestGroup::query()
                ->where('study_group_id', (int) $group->id)
                ->ordered()
                ->withCount('quests')
                ->get(['id', 'study_group_id', 'name', 'weight_percent', 'sort_order'])
                ->map(fn (QuestGroup $questGroup) => [
                    'id' => (int) $questGroup->id,
                    'name' => (string) $questGroup->name,
                    'weight_percent' => (int) $questGroup->weight_percent,
                    'sort_order' => (int) $questGroup->sort_order,
                    'quests_count' => (int) ($questGroup->quests_count ?? 0),
                ])
                ->values(),
            'questWeightTotal' => (int) QuestGroup::query()
                ->where('study_group_id', (int) $group->id)
                ->sum('weight_percent'),
            'operations' => request()->routeIs('redesign.study-groups.show') ? [
                'quests' => (int) $group->quests_count,
                'guides' => \App\Models\Guide::query()->where('study_group_id', $group->id)->count(),
                'events' => (int) $group->events_count,
                'roadmaps' => (int) $group->roadmaps_count,
                'pending_reviews' => \App\Models\Submission::query()
                    ->whereHas('quest', fn ($query) => $query->where('study_group_id', $group->id))
                    ->where('status', \App\Models\Submission::STATUS_PENDING)
                    ->count(),
            ] : null,
            'studentDashboard' => $this->buildStudentDashboard($group),
            'staffMembers' => $group->staff
                ->map(fn (User $staff) => [
                    'id' => (int) $staff->id,
                    'name' => (string) $staff->name,
                    'username' => (string) ($staff->username ?? ''),
                    'email' => (string) $staff->email,
                    'role' => (string) $staff->role,
                    'role_in_group' => (string) ($staff->pivot?->role_in_group ?? 'mentor'),
                ])
                ->values(),
            'availableStaff' => auth()->user()?->isAdmin()
                ? User::query()
                    ->whereIn('role', User::staffRoles())
                    ->where('id', '!=', auth()->id())
                    ->orderBy('name')
                    ->get(['id', 'name', 'username', 'email', 'role'])
                    ->map(fn (User $staff) => [
                        'id' => (int) $staff->id,
                        'name' => (string) $staff->name,
                        'username' => (string) ($staff->username ?? ''),
                        'email' => (string) $staff->email,
                        'role' => (string) $staff->role,
                    ])
                    ->values()
                : [],
            'canManageStaffAccess' => (bool) auth()->user()?->isAdmin(),
        ]);
    }

    public function studentDetail($uuid, $userId, StudyGroupStaffAccessService $access): Response
    {
        $group = StudyGroup::query()
            ->where('uuid', $uuid)
            ->firstOrFail();

        if (! $access->canAccess(auth()->user(), $group)) {
            abort(403, 'STUDY_GROUP_STAFF_ACCESS_DENIED');
        }

        $student = $group->users()
            ->whereNotIn('users.role', User::staffRoles())
            ->where('users.id', (int) $userId)
            ->firstOrFail([
                'users.id',
                'users.name',
                'users.username',
                'users.email',
                'users.profile_photo',
                'users.level',
                'users.exp',
                'users.gold',
            ]);

        $quests = \App\Models\Quest::query()
            ->where('study_group_id', (int) $group->id)
            ->orderByRaw("CASE WHEN quest_type = 'main' THEN 0 ELSE 1 END")
            ->orderBy('title')
            ->get(['id', 'uuid', 'title', 'quest_type', 'difficulty', 'quest_group_id', 'grading_attempt']);

        $questIds = $quests->pluck('id')->map(fn ($id) => (int) $id)->all();
        $submissions = empty($questIds)
            ? collect()
            : \App\Models\Submission::query()
                ->where('user_id', (int) $student->id)
                ->whereIn('quest_id', $questIds)
                ->orderByDesc('id')
                ->get(['id', 'uuid', 'quest_id', 'attempt_number', 'grade', 'status', 'created_at'])
                ->groupBy('quest_id');

        $questHistory = $quests
            ->map(function ($quest) use ($submissions) {
                $attempts = $submissions->get($quest->id, collect());
                $latest = $attempts->first();
                $effective = $this->effectiveAttempt($attempts, (string) ($quest->grading_attempt ?? \App\Models\Quest::GRADE_HIGHEST));

                return [
                    'uuid' => (string) $quest->uuid,
                    'title' => (string) $quest->title,
                    'quest_type' => (string) $quest->quest_type,
                    'difficulty' => (string) ($quest->difficulty ?? ''),
                    'grade' => $effective?->grade !== null ? (int) $effective->grade : null,
                    'status' => $latest
                        ? (string) ($latest->status ?? 'Pending')
                        : 'Not_Started',
                    'submission_uuid' => ($effective?->uuid ?: $latest?->uuid)
                        ? (string) ($effective?->uuid ?: $latest?->uuid)
                        : null,
                    'attempts' => (int) $attempts->count(),
                    'submitted_at' => $latest?->created_at?->toISOString(),
                ];
            })
            ->values();

        $mainQuests = $quests->where('quest_type', \App\Models\Quest::TYPE_MAIN)->values();
        $questGroups = QuestGroup::query()
            ->where('study_group_id', (int) $group->id)
            ->ordered()
            ->get(['id', 'name', 'weight_percent', 'sort_order'])
            ->map(fn (QuestGroup $questGroup) => [
                'id' => (int) $questGroup->id,
                'name' => (string) $questGroup->name,
                'weight_percent' => (int) $questGroup->weight_percent,
                'sort_order' => (int) $questGroup->sort_order,
            ])->values()->all();

        $gradesByQuestId = [];
        foreach ($mainQuests as $quest) {
            $attempts = $submissions->get($quest->id, collect());
            $effective = $this->effectiveAttempt(
                $attempts,
                (string) ($quest->grading_attempt ?? \App\Models\Quest::GRADE_HIGHEST)
            );

            if ($effective !== null && $effective->grade !== null) {
                $gradesByQuestId[(int) $quest->id] = (int) $effective->grade;
            }
        }

        $gradeStats = app(QuestGradeAggregator::class)->compute(
            $mainQuests->map(fn ($quest) => [
                'id' => (int) $quest->id,
                'study_group_id' => (int) $group->id,
                'quest_group_id' => $quest->quest_group_id,
            ])->all(),
            $gradesByQuestId,
            [(int) $group->id => $questGroups],
        );
        $classGradeStats = $gradeStats['classes'][(int) $group->id] ?? [];

        $mainQuestAverage = $mainQuests->isNotEmpty()
            ? (float) ($classGradeStats['total'] ?? 0)
            : 0.0;

        $events = Event::query()
            ->where('study_group_id', (int) $group->id)
            ->orderByRaw('CASE WHEN starts_at IS NULL THEN 1 ELSE 0 END')
            ->orderByDesc('starts_at')
            ->orderByDesc('id')
            ->get(['id', 'uuid', 'title', 'starts_at', 'ends_at']);
        $attendanceByEvent = $events->isEmpty()
            ? collect()
            : EventAttendance::query()
                ->where('user_id', (int) $student->id)
                ->whereIn('event_id', $events->pluck('id'))
                ->get()
                ->keyBy('event_id');

        $attendanceHistory = $events
            ->map(function (Event $event) use ($attendanceByEvent) {
                $attendance = $attendanceByEvent->get($event->id);

                return [
                    'uuid' => (string) $event->uuid,
                    'title' => (string) $event->title,
                    'starts_at' => $event->starts_at?->toISOString(),
                    'status' => (string) ($attendance?->status ?? 'pending'),
                    'checked_at' => $attendance?->checked_at?->toISOString(),
                ];
            })
            ->values();

        $attendancePercentage = $events->count() > 0
            ? round(($attendanceHistory->where('status', 'present')->count() / $events->count()) * 100, 1)
            : 0.0;
        [$attendanceWeight, $questWeight] = $this->performanceWeights($group);
        $performanceAverage = round((($attendancePercentage * $attendanceWeight) + ($mainQuestAverage * $questWeight)) / 100, 1);

        return Inertia::render('Redesign/AdminDashboard/StudentPerformance', [
            'group' => [
                'uuid' => (string) $group->uuid,
                'name' => (string) $group->name,
                'attendance_weight_percent' => $attendanceWeight,
                'quest_weight_percent' => $questWeight,
            ],
            'student' => [
                'id' => (int) $student->id,
                'name' => (string) $student->name,
                'username' => (string) ($student->username ?? ''),
                'email' => (string) $student->email,
                'profile_photo' => $student->profile_photo,
                'level' => (int) ($student->level ?? 1),
                'exp' => (int) ($student->exp ?? 0),
                'gold' => (int) ($student->gold ?? 0),
            ],
            'summary' => [
                'attendance_percentage' => $attendancePercentage,
                'main_quest_average' => $mainQuestAverage,
                'performance_average' => $performanceAverage,
                'status' => $performanceAverage < 75 ? 'needs_attention' : 'safe',
                'quests_completed' => (int) $questHistory->where('attempts', '>', 0)->count(),
                'total_main_quests' => (int) $mainQuests->count(),
                'events_total' => (int) $events->count(),
                'quest_weighted' => (bool) ($classGradeStats['weighted'] ?? false),
                'quest_weight_total' => (int) ($classGradeStats['weight_total'] ?? 0),
                'quest_groups' => $classGradeStats['groups'] ?? [],
                'attendance_weight_percent' => $attendanceWeight,
                'quest_weight_percent' => $questWeight,
            ],
            'questHistory' => $questHistory,
            'attendanceHistory' => $attendanceHistory,
        ]);
    }

    public function roadmaps($uuid, StudyGroupStaffAccessService $access): Response
    {
        $group = StudyGroup::query()
            ->with([
                'roadmaps' => fn ($query) => $query
                    ->orderBy('study_group_roadmaps.sort_order')
                    ->orderBy('study_group_roadmaps.id'),
            ])
            ->where('uuid', $uuid)
            ->firstOrFail();

        if (! $access->canAccess(auth()->user(), $group)) {
            abort(403, 'STUDY_GROUP_STAFF_ACCESS_DENIED');
        }

        $isRedesign = request()->routeIs('redesign.study-groups.roadmaps');
        if ($isRedesign) {
            $group->load('roadmaps.nodes');
        }

        return Inertia::render('Redesign/AdminDashboard/Roadmaps', [
            'group' => $group,
            'attachedRoadmaps' => $group->roadmaps
                ->map(fn (DoopLabRoadmap $roadmap) => [
                    'uuid' => (string) $roadmap->uuid,
                    'title' => (string) ($roadmap->title ?? ''),
                    'description' => (string) ($roadmap->description ?? ''),
                    'is_published' => (bool) $roadmap->is_published,
                    'sort_order' => (int) ($roadmap->pivot?->sort_order ?? 0),
                    'is_active' => (bool) ($roadmap->pivot?->is_active ?? true),
                    'nodes' => $isRedesign ? $roadmap->nodes->sortBy('sort_order')->values()->map(fn ($node) => [
                        'title' => (string) ($node->title ?? ''),
                        'resource_type' => (string) ($node->resource_type ?? ''),
                    ])->values() : [],
                ])
                ->values(),
            'availableRoadmaps' => DoopLabRoadmap::query()
                ->where('is_published', true)
                ->orderBy('title')
                ->get(['id', 'uuid', 'title', 'description'])
                ->map(fn (DoopLabRoadmap $roadmap) => [
                    'uuid' => (string) $roadmap->uuid,
                    'title' => (string) ($roadmap->title ?? ''),
                    'description' => (string) ($roadmap->description ?? ''),
                ])
                ->values(),
        ]);
    }

    public function attendanceDashboard($uuid, StudyGroupStaffAccessService $access): Response
    {
        $group = StudyGroup::query()->where('uuid', $uuid)->firstOrFail();

        if (! $access->canAccess(auth()->user(), $group)) {
            abort(403, 'STUDY_GROUP_STAFF_ACCESS_DENIED');
        }

        return Inertia::render('Redesign/AdminDashboard/Attendance', [
            'group' => $group,
            'attendanceDashboard' => $this->buildAttendanceDashboard($group),
        ]);
    }

    public function joinRequests($uuid, StudyGroupStaffAccessService $access): Response
    {
        $group = StudyGroup::query()->where('uuid', $uuid)->firstOrFail();

        if (! $access->canAccess(auth()->user(), $group)) {
            abort(403, 'STUDY_GROUP_STAFF_ACCESS_DENIED');
        }

        $requests = $group->joinRequests()
            ->with('user:id,name,username,email,exp')
            ->whereHas('user', fn ($query) => $query->whereNotIn('role', User::staffRoles()))
            ->where('status', 'pending')
            ->latest()
            ->get()
            ->map(function ($requestItem) {
                $requestItem->user_level = LevelingService::levelFromExp((int) ($requestItem->user?->exp ?? 0));

                return $requestItem;
            })
            ->values();

        return Inertia::render('Redesign/AdminDashboard/Membership', [
            'group' => $group,
            'requests' => $requests,
            'members' => $group->users()
                ->select('users.id', 'users.name', 'users.username', 'users.email', 'users.exp')
                ->whereNotIn('users.role', User::staffRoles())
                ->orderBy('users.name')
                ->get()
                ->map(function (User $member) {
                    $member->user_level = LevelingService::levelFromExp((int) ($member->exp ?? 0));
                    return $member;
                }),
        ]);
    }

    public function assignStaff(Request $request, string $uuid)
    {
        abort_unless(auth()->user()?->isAdmin(), 403, 'ADMIN_ONLY_STAFF_ASSIGNMENT');

        $group = StudyGroup::query()->where('uuid', $uuid)->firstOrFail();
        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'role_in_group' => ['required', 'in:admin,mentor,viewer'],
        ]);

        $staff = User::query()->findOrFail((int) $validated['user_id']);
        if (! $staff->isStaff()) {
            return back()->withErrors(['user_id' => 'STAFF_ROLE_REQUIRED']);
        }

        $group->staff()->syncWithoutDetaching([
            $staff->id => [
                'role_in_group' => (string) $validated['role_in_group'],
                'assigned_by' => auth()->id(),
                'updated_at' => now(),
            ],
        ]);

        CacheVersion::bump('study_groups');

        return back()->with('message', 'STUDY_GROUP_STAFF_ACCESS_GRANTED');
    }

    public function removeStaff(string $uuid, int $userId)
    {
        abort_unless(auth()->user()?->isAdmin(), 403, 'ADMIN_ONLY_STAFF_ASSIGNMENT');

        $group = StudyGroup::query()->where('uuid', $uuid)->firstOrFail();
        $group->staff()->detach($userId);

        CacheVersion::bump('study_groups');

        return back()->with('message', 'STUDY_GROUP_STAFF_ACCESS_REVOKED');
    }

    public function attachRoadmap(Request $request, string $uuid)
    {
        abort_unless(auth()->user()?->isAdmin(), 403, 'ADMIN_ONLY_STUDY_GROUP_MUTATION');

        $group = StudyGroup::query()->where('uuid', $uuid)->firstOrFail();

        $validated = $request->validate([
            'roadmap_uuid' => ['required', 'uuid', 'exists:dooplab_roadmaps,uuid'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);

        $roadmap = DoopLabRoadmap::query()
            ->where('uuid', (string) $validated['roadmap_uuid'])
            ->where('is_published', true)
            ->firstOrFail();

        $group->roadmaps()->syncWithoutDetaching([
            $roadmap->id => [
                'assigned_by_user_id' => (int) Auth::id(),
                'sort_order' => (int) ($validated['sort_order'] ?? 0),
                'is_active' => true,
            ],
        ]);

        return back()->with('message', 'CLASS_ROADMAP_ATTACHED');
    }

    public function detachRoadmap(string $uuid, string $roadmapUuid)
    {
        abort_unless(auth()->user()?->isAdmin(), 403, 'ADMIN_ONLY_STUDY_GROUP_MUTATION');

        $group = StudyGroup::query()->where('uuid', $uuid)->firstOrFail();
        $roadmap = DoopLabRoadmap::query()->where('uuid', $roadmapUuid)->firstOrFail();

        $group->roadmaps()->detach($roadmap->id);

        return back()->with('message', 'CLASS_ROADMAP_DETACHED');
    }

    public function approveRequest($uuid, $requestId)
    {
        abort_unless(auth()->user()?->isAdmin(), 403, 'ADMIN_ONLY_STUDY_GROUP_MUTATION');

        $group = StudyGroup::where('uuid', $uuid)->firstOrFail();
        $joinRequest = StudyGroupJoinRequest::where('id', $requestId)
            ->where('study_group_id', $group->id)
            ->where('status', 'pending')
            ->firstOrFail();

        $member = User::query()->findOrFail((int) $joinRequest->user_id);
        $isStaffMember = (bool) $member->isStaff();

        if ($isStaffMember) {
            return back()->withErrors([
                'group' => 'STAFF_MEMBERSHIP_DISABLED: Admin dan mentor harus menggunakan Staff Access, bukan join request.',
            ]);
        }

        $requiredLevel = (int) ($group->min_level ?? 1);
        $memberLevel = LevelingService::levelFromExp((int) ($member->exp ?? 0));

        if ($memberLevel < $requiredLevel) {
            return back()->withErrors([
                'group' => "LEVEL_TOO_LOW: User ini butuh minimal Level {$requiredLevel} untuk join group ini (level sekarang: {$memberLevel}).",
            ]);
        }

        $groupJobId = (int) ($group->job_id ?? 0);

        if ($groupJobId > 0) {
            $hasOtherJobGroups = StudyGroup::query()
                ->whereIn('id', function ($q) use ($member) {
                    $q->from('group_user')
                        ->select('study_group_id')
                        ->where('user_id', $member->id)
                        ->whereNull('deleted_at');
                })
                ->where('job_id', '!=', $groupJobId)
                ->exists();

            if ($hasOtherJobGroups) {
                return back()->withErrors(['group' => 'MEMBER_JOB_CONFLICT: User belongs to another job path group.']);
            }

            if ((int) ($member->job_id ?? 0) !== $groupJobId) {
                $member->job_id = $groupJobId;
                $member->save();
            }
        }

        $group->attachOrRestoreMember((int) $joinRequest->user_id, 'member');

        $joinRequest->update([
            'status' => 'approved',
            'processed_by' => Auth::id(),
        ]);

        CacheVersion::bump('study_groups');

        return back()->with('message', 'REQUEST_APPROVED_MEMBER_ADDED');
    }

    public function rejectRequest(Request $request, $uuid, $requestId)
    {
        abort_unless(auth()->user()?->isAdmin(), 403, 'ADMIN_ONLY_STUDY_GROUP_MUTATION');

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
        $rejectionReason = trim((string) ($validated['reason'] ?? ''));
        if ($rejectionReason === '') {
            $rejectionReason = null;
        }

        $group = StudyGroup::where('uuid', $uuid)->firstOrFail();
        $joinRequest = StudyGroupJoinRequest::where('id', $requestId)
            ->where('study_group_id', $group->id)
            ->where('status', 'pending')
            ->firstOrFail();

        $joinRequest->update([
            'status' => 'rejected',
            'processed_by' => Auth::id(),
        ]);

        CacheVersion::bump('study_groups');

        $requester = $joinRequest->user()->first();
        if ($requester) {
            $requester->notify(new JoinGroupRequestRejectedNotification(
                $joinRequest->loadMissing([
                    'studyGroup:id,uuid,name',
                    'user:id,name,username',
                ]),
                $rejectionReason
            ));
        }

        return back()->with('message', 'REQUEST_REJECTED');
    }

    public function removeMember($uuid, $userId)
    {
        abort_unless(auth()->user()?->isAdmin(), 403, 'ADMIN_ONLY_STUDY_GROUP_MUTATION');

        $group = StudyGroup::where('uuid', $uuid)->firstOrFail();

        $group->softRemoveMember((int) $userId);
        StudyGroupJoinRequest::where('study_group_id', $group->id)
            ->where('user_id', (int) $userId)
            ->update([
                'status' => 'rejected',
                'processed_by' => Auth::id(),
            ]);

        CacheVersion::bump('study_groups');

        return back()->with('message', 'MEMBER_REMOVED_FROM_GROUP');
    }

    /**
     * ADMIN ACTION: Disband/Delete a study group.
     */
    public function destroy($uuid)
    {
        if (!Auth::user()->isAdmin()) {
            abort(403);
        }

        $group = StudyGroup::where('uuid', $uuid)->firstOrFail();

        // Pivot table otomatis terhapus jika di migration kamu pakai onDelete('cascade')
        $group->delete();

        CacheVersion::bump('study_groups');

        return back()->with('message', 'PARTY_DISBANDED');
    }

    public function restore(string $uuid)
    {
        if (!Auth::user()->isAdmin()) {
            abort(403);
        }

        $group = StudyGroup::onlyTrashed()
            ->where('uuid', $uuid)
            ->firstOrFail();

        $group->restore();

        CacheVersion::bump('study_groups');

        return back()->with('message', 'PARTY_RESTORED');
    }

    public function forceDestroy(string $uuid)
    {
        if (!Auth::user()->isAdmin()) {
            abort(403);
        }

        $group = StudyGroup::onlyTrashed()
            ->where('uuid', $uuid)
            ->firstOrFail();

        $group->forceDelete();

        CacheVersion::bump('study_groups');

        return back()->with('message', 'PARTY_PERMANENTLY_DELETED');
    }

    public function exportRecap($uuid, StudyGroupStaffAccessService $access)
    {
        $group = StudyGroup::where('uuid', $uuid)->firstOrFail();

        if (! $access->canAccess(auth()->user(), $group)) {
            abort(403, 'STUDY_GROUP_STAFF_ACCESS_DENIED');
        }

        $members = $group->users()
            ->whereNotIn('users.role', User::staffRoles())
            ->select('users.id', 'users.name', 'users.username', 'users.exp', 'users.level', 'users.gold')
            ->orderBy('users.name')
            ->get();

        // Quest published di group, hanya main, urut berdasarkan title
        $quests = \App\Models\Quest::query()
            ->where('study_group_id', $group->id)
            ->where('quest_type', 'main')
            ->publishedForAverage()
            ->orderBy('title')
            ->get(['id', 'title', 'quest_type', 'quest_group_id']);

        $questGroups = QuestGroup::query()
            ->where('study_group_id', (int) $group->id)
            ->ordered()
            ->get(['id', 'name', 'weight_percent', 'sort_order'])
            ->map(fn (QuestGroup $questGroup) => [
                'id' => (int) $questGroup->id,
                'name' => (string) $questGroup->name,
                'weight_percent' => (int) $questGroup->weight_percent,
                'sort_order' => (int) $questGroup->sort_order,
            ])->values()->all();

        $questRows = $quests->map(fn ($quest) => [
            'id' => (int) $quest->id,
            'study_group_id' => (int) $group->id,
            'quest_group_id' => $quest->quest_group_id,
        ])->all();

        $aggregator = app(QuestGradeAggregator::class);

        $totalQuests = $quests->count();
        $questIds = $quests->pluck('id')->all();
        $userIds = $members->pluck('id')->all();

        // Latest submission per (user_id, quest_id)
        $latestSubmissions = \App\Models\Submission::query()
            ->whereIn('user_id', $userIds)
            ->whereIn('quest_id', $questIds)
            ->joinSub(
                \App\Models\Submission::query()
                    ->whereIn('user_id', $userIds)
                    ->whereIn('quest_id', $questIds)
                    ->selectRaw('MAX(id) as id')
                    ->groupBy('user_id', 'quest_id'),
                'latest',
                fn ($join) => $join->on('submissions.id', '=', 'latest.id')
            )
            ->get(['submissions.user_id', 'submissions.quest_id', 'submissions.grade']);

        // Index: [user_id][quest_id] => grade
        $gradeMap = [];
        foreach ($latestSubmissions as $sub) {
            $gradeMap[(int) $sub->user_id][(int) $sub->quest_id] = $sub->grade;
        }

        $filename = 'rekap-' . \Illuminate\Support\Str::slug($group->name) . '-' . now()->format('Ymd') . '.csv';

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function () use ($members, $quests, $questGroups, $questRows, $aggregator, $gradeMap, $totalQuests, $group) {
            $out = fopen('php://output', 'w');

            // Header row: kolom tetap + satu kolom per quest + satu kolom per kelompok
            $header = ['Nama', 'Username', 'Level', 'EXP', 'Gold'];
            foreach ($quests as $quest) {
                $header[] = $quest->title;
            }
            foreach ($questGroups as $questGroup) {
                $header[] = $questGroup['name'] . ' (' . $questGroup['weight_percent'] . '%)';
            }
            $header[] = 'Total Quest';
            $header[] = 'Quest Dikerjakan';
            $header[] = 'Nilai Kelas';
            fputcsv($out, $header);

            foreach ($members as $user) {
                $userGrades = $gradeMap[$user->id] ?? [];
                $submittedCount = 0;

                $row = [$user->name, $user->username, $user->level, $user->exp, $user->gold];

                foreach ($quests as $quest) {
                    if (array_key_exists($quest->id, $userGrades)) {
                        $grade = (int) ($userGrades[$quest->id] ?? 0);
                        $row[] = $grade;
                        $submittedCount++;
                    } else {
                        $row[] = '';
                    }
                }

                $gradeStats = $aggregator->compute(
                    $questRows,
                    $userGrades,
                    [(int) $group->id => $questGroups],
                );
                $classStats = $gradeStats['classes'][(int) $group->id] ?? [];
                $groupScores = collect($classStats['groups'] ?? [])
                    ->keyBy(fn (array $groupRow) => $groupRow['group_id'] === null ? 'ungrouped' : (int) $groupRow['group_id']);

                foreach ($questGroups as $questGroup) {
                    $row[] = (float) ($groupScores->get((int) $questGroup['id'])['score'] ?? 0);
                }

                $avg = (float) ($classStats['total'] ?? 0);
                $row[] = $totalQuests;
                $row[] = $submittedCount;
                $row[] = $avg;

                fputcsv($out, $row);
            }

            fclose($out);
        };

        return response()->stream($callback, 200, $headers);
    }

    private function generateUniqueInviteCode(): string
    {
        $maxAttempts = 10;

        for ($i = 0; $i < $maxAttempts; $i++) {
            $code = 'GRP-' . strtoupper(Str::random(6));

            if (! StudyGroup::where('invite_code', $code)->exists()) {
                return $code;
            }
        }

        abort(500, 'FAILED_TO_GENERATE_UNIQUE_INVITE_CODE');
    }

    private function buildAttendanceDashboard(StudyGroup $group): array
    {
        $students = $group->users()
            ->whereNotIn('users.role', User::staffRoles())
            ->select('users.id', 'users.name', 'users.username', 'users.email', 'users.profile_photo')
            ->orderBy('users.name')
            ->get();

        $events = Event::query()
            ->where('study_group_id', (int) $group->id)
            ->orderByRaw('CASE WHEN starts_at IS NULL THEN 1 ELSE 0 END')
            ->orderByDesc('starts_at')
            ->orderByDesc('sequence_order')
            ->orderByDesc('id')
            ->get(['id', 'uuid', 'title', 'sequence_order', 'starts_at', 'ends_at']);

        $attendanceRows = EventAttendance::query()
            ->whereIn('event_id', $events->pluck('id')->all())
            ->whereIn('user_id', $students->pluck('id')->all())
            ->get(['event_id', 'user_id', 'status', 'checked_at']);

        $attendanceMap = [];
        foreach ($attendanceRows as $attendance) {
            $attendanceMap[(int) $attendance->user_id][(int) $attendance->event_id] = $attendance;
        }

        $eventPayloads = $events
            ->map(function (Event $event) use ($students, $attendanceMap) {
                $counts = [
                    'present' => 0,
                    'absent' => 0,
                    'excused' => 0,
                    'sick' => 0,
                    'pending' => 0,
                ];

                foreach ($students as $student) {
                    $status = (string) ($attendanceMap[(int) $student->id][(int) $event->id]?->status ?? 'pending');
                    if (! array_key_exists($status, $counts)) {
                        $status = 'pending';
                    }
                    $counts[$status]++;
                }

                $totalStudents = max(0, $students->count());
                $attendanceRate = $totalStudents > 0
                    ? round(($counts['present'] / $totalStudents) * 100)
                    : 0;

                return [
                    'id' => (int) $event->id,
                    'uuid' => (string) $event->uuid,
                    'title' => (string) ($event->title ?? ''),
                    'sequence_order' => (int) ($event->sequence_order ?? 0),
                    'starts_at' => $event->starts_at?->toISOString(),
                    'attendance_url' => route('admin.events.attendance', $event->uuid),
                    'counts' => $counts,
                    'attendance_rate' => $attendanceRate,
                ];
            })
            ->values();

        $studentPayloads = $students
            ->map(function (User $student) use ($events, $attendanceMap) {
                $counts = [
                    'present' => 0,
                    'absent' => 0,
                    'excused' => 0,
                    'sick' => 0,
                    'pending' => 0,
                ];

                $eventStatuses = $events->map(function (Event $event) use ($student, $attendanceMap, &$counts) {
                    $attendance = $attendanceMap[(int) $student->id][(int) $event->id] ?? null;
                    $status = (string) ($attendance?->status ?? 'pending');
                    if (! array_key_exists($status, $counts)) {
                        $status = 'pending';
                    }
                    $counts[$status]++;

                    return [
                        'event_uuid' => (string) $event->uuid,
                        'status' => $status,
                        'checked_at' => $attendance?->checked_at?->toISOString(),
                    ];
                })->values();

                $totalEvents = max(0, $events->count());
                $attendanceRate = $totalEvents > 0
                    ? round(($counts['present'] / $totalEvents) * 100)
                    : 0;

                return [
                    'id' => (int) $student->id,
                    'name' => (string) $student->name,
                    'username' => (string) ($student->username ?? ''),
                    'email' => (string) ($student->email ?? ''),
                    'profile_photo' => $student->profile_photo,
                    'attendance_rate' => $attendanceRate,
                    'counts' => $counts,
                    'events' => $eventStatuses,
                ];
            })
            ->values();

        $totalPossible = max(0, $students->count() * $events->count());
        $totalPresent = (int) $studentPayloads->sum(fn ($student) => (int) ($student['counts']['present'] ?? 0));
        $classAttendanceRate = $totalPossible > 0
            ? round(($totalPresent / $totalPossible) * 100)
            : 0;

        $lowAttendanceStudents = $events->isEmpty()
            ? 0
            : $studentPayloads->filter(fn ($student) => (int) $student['attendance_rate'] < 75)->count();

        $worstEvent = $eventPayloads
            ->sortBy('attendance_rate')
            ->first();

        return [
            'summary' => [
                'total_events' => (int) $events->count(),
                'total_students' => (int) $students->count(),
                'class_attendance_rate' => $classAttendanceRate,
                'low_attendance_students' => (int) $lowAttendanceStudents,
                'worst_event' => $worstEvent ? [
                    'title' => (string) $worstEvent['title'],
                    'attendance_rate' => (int) $worstEvent['attendance_rate'],
                ] : null,
            ],
            'events' => $eventPayloads,
            'students' => $studentPayloads,
        ];
    }

    private function buildStudentDashboard(StudyGroup $group): array
    {
        $students = $group->users()
            ->whereNotIn('users.role', User::staffRoles())
            ->orderBy('users.name')
            ->get(['users.id', 'users.username', 'users.name']);

        if ($students->isEmpty()) {
            return [];
        }

        $studentIds = $students->pluck('id')->map(fn ($id) => (int) $id)->all();
        $eventIds = Event::query()
            ->where('study_group_id', (int) $group->id)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $mainQuests = Quest::query()
            ->where('study_group_id', (int) $group->id)
            ->where('quest_type', 'main')
            ->get(['id', 'quest_group_id', 'grading_attempt']);
        $mainQuestIds = $mainQuests->pluck('id')->map(fn ($id) => (int) $id)->all();

        $presentCountByUser = empty($eventIds)
            ? collect()
            : EventAttendance::query()
                ->whereIn('event_id', $eventIds)
                ->whereIn('user_id', $studentIds)
                ->where('status', 'present')
                ->selectRaw('user_id, COUNT(*) as total')
                ->groupBy('user_id')
                ->pluck('total', 'user_id');

        $gradesByUserQuest = [];
        if (! empty($mainQuestIds)) {
            $questStrategies = $mainQuests->keyBy('id');
            \App\Models\Submission::query()
                ->whereIn('user_id', $studentIds)
                ->whereIn('quest_id', $mainQuestIds)
                ->whereIn('status', [\App\Models\Submission::STATUS_APPROVED, \App\Models\Submission::STATUS_REJECTED])
                ->get(['id', 'user_id', 'quest_id', 'attempt_number', 'grade', 'status'])
                ->groupBy(fn ($submission) => "{$submission->user_id}:{$submission->quest_id}")
                ->each(function ($attempts, $key) use ($questStrategies, &$gradesByUserQuest) {
                    $quest = $questStrategies->get((int) $attempts->first()->quest_id);
                    $grade = (float) ($this->effectiveAttempt(
                        $attempts,
                        (string) ($quest?->grading_attempt ?? \App\Models\Quest::GRADE_HIGHEST)
                    )?->grade ?? 0);
                    [$userId, $questId] = array_map('intval', explode(':', (string) $key, 2));
                    $gradesByUserQuest[$userId][$questId] = $grade;
                });
        }

        $questGroupsByClass = QuestGroup::query()
            ->where('study_group_id', (int) $group->id)
            ->ordered()
            ->get(['id', 'name', 'weight_percent', 'sort_order'])
            ->map(fn (QuestGroup $questGroup) => [
                'id' => (int) $questGroup->id,
                'name' => (string) $questGroup->name,
                'weight_percent' => (int) $questGroup->weight_percent,
                'sort_order' => (int) $questGroup->sort_order,
            ])->values()->all();

        $questRows = $mainQuests->map(fn (Quest $quest) => [
            'id' => (int) $quest->id,
            'study_group_id' => (int) $group->id,
            'quest_group_id' => $quest->quest_group_id,
        ])->all();

        $aggregator = app(QuestGradeAggregator::class);

        $totalEvents = count($eventIds);
        $totalMainQuests = count($mainQuestIds);
        [$attendanceWeight, $questWeight] = $this->performanceWeights($group);

        return $students
            ->map(function (User $student) use ($presentCountByUser, $gradesByUserQuest, $questRows, $questGroupsByClass, $aggregator, $group, $totalEvents, $totalMainQuests, $attendanceWeight, $questWeight) {
                $attendanceRate = $totalEvents > 0
                    ? round(((int) ($presentCountByUser[$student->id] ?? 0) / $totalEvents) * 100, 1)
                    : 0.0;

                $gradeStats = $aggregator->compute(
                    $questRows,
                    $gradesByUserQuest[(int) $student->id] ?? [],
                    [(int) $group->id => $questGroupsByClass],
                );
                $classStats = $gradeStats['classes'][(int) $group->id] ?? [];
                $mainQuestAverage = $totalMainQuests > 0 ? (float) $gradeStats['total'] : 0.0;
                $performanceAverage = round((($attendanceRate * $attendanceWeight) + ($mainQuestAverage * $questWeight)) / 100, 1);

                return [
                    'id' => (int) $student->id,
                    'username' => (string) ($student->username ?? ''),
                    'name' => (string) $student->name,
                    'attendance_percentage' => $attendanceRate,
                    'main_quest_average' => $mainQuestAverage,
                    'performance_average' => $performanceAverage,
                    'quest_weighted' => (bool) ($classStats['weighted'] ?? false),
                    'quest_groups' => $classStats['groups'] ?? [],
                    'status' => $performanceAverage < 75
                        ? 'needs_attention'
                        : 'safe',
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array{0:int,1:int} [bobot kehadiran, bobot quest]
     */
    private function performanceWeights(StudyGroup $group): array
    {
        $attendance = (int) ($group->attendance_weight_percent ?? 30);
        $attendance = max(0, min(100, $attendance));

        return [$attendance, 100 - $attendance];
    }

    private function effectiveAttempt(\Illuminate\Support\Collection $attempts, string $strategy): ?\App\Models\Submission
    {
        return app(\App\Services\QuestEffectiveSubmissionService::class)
            ->select($attempts, $strategy);
    }

   
}
