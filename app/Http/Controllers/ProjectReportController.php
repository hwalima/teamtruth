<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\ProjectMilestone;
use App\Models\Setting;
use App\Models\Task;
use App\Models\TaskStage;
use App\Models\TimesheetEntry;
use App\Models\User;
use App\Models\Workspace;
use App\Traits\HasPermissionChecks;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class ProjectReportController extends Controller
{
    use HasPermissionChecks;

    public function index(Request $request)
    {

        $user = Auth::user();
        $workspace = $user->currentWorkspace;

        if (! $workspace) {
            return redirect()->route('dashboard')->with('error', 'No workspace selected.');
        }

        $userWorkspaceRole = $workspace->getMemberRole($user);

        $query = Project::with(['workspace', 'clients', 'creator', 'members.user'])
            ->forWorkspace($user->current_workspace_id);

        // Access control based on workspace role
        if ($userWorkspaceRole === 'owner' || $user->type === 'company') {
            // Owner & company-type users: Full access to all workspace projects
        } else {
            // Non-owners: Only projects they're a member/client of or created
            $query->where(function ($q) use ($user) {
                $q->whereHas('members', function ($memberQuery) use ($user) {
                    $memberQuery->where('user_id', $user->id);
                })
                    ->orWhereHas('clients', function ($clientQuery) use ($user) {
                        $clientQuery->where('user_id', $user->id);
                    })
                    ->orWhere('created_by', $user->id);
            });
        }

        if ($request->search) {
            $query->search($request->search);
        }
        if ($request->status) {
            $query->byStatus($request->status);
        }
        if ($request->user_id) {
            $query->where(function ($q) use ($request) {
                $q->whereHas('members', function ($memberQuery) use ($request) {
                    $memberQuery->where('user_id', $request->user_id);
                })
                    ->orWhereHas('clients', function ($clientQuery) use ($request) {
                        $clientQuery->where('user_id', $request->user_id);
                    });
            });
        }

        // Date range filters
        if ($request->filled('start_from')) {
            $query->where('start_date', '>=', $request->start_from);
        }
        if ($request->filled('start_to')) {
            $query->where('start_date', '<=', $request->start_to);
        }
        if ($request->filled('deadline_from')) {
            $query->where('deadline', '>=', $request->deadline_from);
        }
        if ($request->filled('deadline_to')) {
            $query->where('deadline', '<=', $request->deadline_to);
        }
        // Filter projects that contain a specific milestone title
        if ($request->filled('milestone_search')) {
            $query->whereHas('milestones', fn ($q) => $q->where('title', 'like', '%'.$request->milestone_search.'%'));
        }

        // Add sorting
        $sortBy = $request->get('sort_by', 'created_at');
        $sortOrder = $request->get('sort_order', 'desc');

        // Validate sort fields
        $allowedSortFields = ['title', 'name', 'status', 'created_at', 'start_date', 'deadline'];
        if (! in_array($sortBy, $allowedSortFields)) {
            $sortBy = 'created_at';
        }

        if (! in_array($sortOrder, ['asc', 'desc'])) {
            $sortOrder = 'desc';
        }

        $perPage = in_array($request->get('per_page', 10), [10, 25, 50, 100]) ? $request->get('per_page', 10) : 10;
        $projects = $query->orderBy($sortBy, $sortOrder)->paginate($perPage);

        // Transform member and client avatars
        $projects->getCollection()->transform(function ($project) {
            $project->members->transform(function ($member) {
                if ($member->user) {
                    $member->user->avatar = check_file($member->user->avatar)
                        ? get_file($member->user->avatar)
                        : get_file('avatars/avatar.png');
                }

                return $member;
            });
            $project->clients->transform(function ($client) {
                $client->avatar = check_file($client->avatar)
                    ? get_file($client->avatar)
                    : get_file('avatars/avatar.png');

                return $client;
            });

            return $project;
        });

        $users = User::whereHas('workspaces', function ($q) use ($workspace) {
            $q->where('workspace_id', $workspace->id)->where('status', 'active');
        })->get();

        return Inertia::render('project-reports/Index', [
            'projects' => $projects,
            'users' => $users,
            'filters' => $request->only(['search', 'status', 'user_id', 'per_page', 'sort_by', 'sort_order', 'start_from', 'start_to', 'deadline_from', 'deadline_to', 'milestone_search']),
            'userWorkspaceRole' => $userWorkspaceRole,
        ]);
    }

    public function show(Project $project)
    {
        $this->authorizePermission('project_report_view_any');

        $user = Auth::user();
        $workspace = $user->currentWorkspace;

        // Get project with relationships
        $project->load(['members', 'clients', 'milestones', 'tasks.taskStage', 'tasks.members']);

        // Calculate project statistics
        $stats = $this->calculateProjectStats($project);

        // Calculate user statistics
        $userStats = $this->calculateUserStats($project);

        // Get chart data
        $chartData = $this->getProjectChartData($project, $workspace);

        // Get workspace users and stages for filtering
        $users = $workspace->members()->with('user')->get();
        $stages = TaskStage::where('workspace_id', $workspace->id)->orderBy('order')->get();

        // Get initial tasks data
        $initialTasksQuery = Task::where('project_id', $project->id)
            ->with(['taskStage', 'members.user', 'milestone', 'assignedUser'])
            ->limit(10);

        $initialTasks = $initialTasksQuery->get()->map(function ($task) {
            $loggedHours = TimesheetEntry::where('task_id', $task->id)->sum('hours');

            // Get assigned users
            $assignedUsers = collect();
            if ($task->assignedUser) {
                $assignedUsers->push($task->assignedUser);
            }
            if ($task->members && $task->members->count() > 0) {
                $assignedUsers = $assignedUsers->merge($task->members->pluck('user')->filter());
            }
            $assignedUsers = $assignedUsers->unique('id');

            return [
                'id' => $task->id,
                'title' => $task->title,
                'name' => $task->title,
                'description' => $task->description,
                'start_date' => $task->start_date,
                'due_date' => $task->end_date,
                'end_date' => $task->end_date,
                'priority' => $task->priority ?: 'medium',
                'status' => $task->taskStage ? $task->taskStage->name : 'To Do',
                'stage' => $task->taskStage ? $task->taskStage->name : 'To Do',
                'task_stage' => $task->taskStage ? [
                    'id' => $task->taskStage->id,
                    'name' => $task->taskStage->name,
                    'color' => $task->taskStage->color,
                ] : null,
                'milestone' => $task->milestone ? [
                    'id' => $task->milestone->id,
                    'title' => $task->milestone->title,
                ] : null,
                'milestone_title' => $task->milestone ? $task->milestone->title : null,
                'assigned_users' => $assignedUsers->map(function ($user) {
                    return [
                        'id' => $user->id,
                        'name' => $user->name,
                        'avatar' => check_file($user->avatar) ? get_file($user->avatar) : get_file('avatars/avatar.png'),
                        'user' => ['name' => $user->name],
                    ];
                })->values(),
                'logged_hours' => round($loggedHours, 2),
                'total_logged_hours' => round($loggedHours, 2),
                'progress' => $task->progress ?: 0,
                'estimated_hours' => $task->estimated_hours ?: 0,
            ];
        });

        return Inertia::render('project-reports/Show', [
            'project' => $project,
            'stats' => $stats,
            'userStats' => $userStats,
            'chartData' => $chartData,
            'users' => $users,
            'stages' => $stages,
            'workspace' => $workspace,
            'tasks' => [
                'data' => $initialTasks,
                'total' => Task::where('project_id', $project->id)->count(),
            ],
            'filters' => request()->only(['search', 'user_id', 'status', 'priority', 'milestone_id', 'per_page']),
        ]);
    }

    public function getTasksData(Request $request, Project $project)
    {
        $this->authorizePermission('project_report_view_any');

        $tasksQuery = Task::where('project_id', $project->id)
            ->with(['taskStage', 'members.user', 'milestone', 'assignedUser']);

        // Apply search filter
        if ($request->filled('search')) {
            $tasksQuery->where(function ($query) use ($request) {
                $query->where('title', 'like', '%'.$request->search.'%')
                    ->orWhere('description', 'like', '%'.$request->search.'%');
            });
        }

        // Apply filters
        if ($request->filled('user_id') && $request->user_id !== 'all') {
            $tasksQuery->where(function ($query) use ($request) {
                $query->where('assigned_to', $request->user_id)
                    ->orWhereHas('members', function ($memberQuery) use ($request) {
                        $memberQuery->where('user_id', $request->user_id);
                    });
            });
        }

        if ($request->filled('status') && $request->status !== 'all') {
            $tasksQuery->whereHas('taskStage', function ($query) use ($request) {
                $query->where('name', $request->status);
            });
        }

        if ($request->filled('priority') && $request->priority !== 'all') {
            $tasksQuery->where('priority', $request->priority);
        }

        if ($request->filled('milestone_id') && $request->milestone_id !== 'all') {
            $tasksQuery->where('milestone_id', $request->milestone_id);
        }

        // Date range filters on task start_date / end_date
        if ($request->filled('date_from')) {
            $tasksQuery->where(fn ($q) => $q->where('start_date', '>=', $request->date_from)->orWhere('end_date', '>=', $request->date_from));
        }
        if ($request->filled('date_to')) {
            $tasksQuery->where(fn ($q) => $q->where('start_date', '<=', $request->date_to)->orWhere('end_date', '<=', $request->date_to));
        }

        // Pagination
        $perPage = $request->get('per_page', 10);
        $tasks = $tasksQuery->paginate($perPage);

        // Transform tasks data
        $transformedTasks = $tasks->getCollection()->map(function ($task) {
            $loggedHours = TimesheetEntry::where('task_id', $task->id)->sum('hours');

            // Get assigned users
            $assignedUsers = collect();
            if ($task->assignedUser) {
                $assignedUsers->push($task->assignedUser);
            }
            if ($task->members && $task->members->count() > 0) {
                $assignedUsers = $assignedUsers->merge($task->members->pluck('user')->filter());
            }
            $assignedUsers = $assignedUsers->unique('id');

            return [
                'id' => $task->id,
                'title' => $task->title,
                'name' => $task->title, // Alias for compatibility
                'description' => $task->description,
                'start_date' => $task->start_date,
                'due_date' => $task->end_date,
                'end_date' => $task->end_date, // Alias for compatibility
                'priority' => $task->priority ?: 'medium',
                'status' => $task->taskStage ? $task->taskStage->name : 'To Do',
                'stage' => $task->taskStage ? $task->taskStage->name : 'To Do',
                'task_stage' => $task->taskStage ? [
                    'id' => $task->taskStage->id,
                    'name' => $task->taskStage->name,
                    'color' => $task->taskStage->color,
                ] : null,
                'milestone' => $task->milestone ? [
                    'id' => $task->milestone->id,
                    'title' => $task->milestone->title,
                ] : null,
                'milestone_title' => $task->milestone ? $task->milestone->title : null,
                'assigned_users' => $assignedUsers->map(function ($user) {
                    return [
                        'id' => $user->id,
                        'name' => $user->name,
                        'avatar' => check_file($user->avatar) ? get_file($user->avatar) : get_file('avatars/avatar.png'),
                        'user' => ['name' => $user->name], // For compatibility
                    ];
                })->values(),
                'assignees' => $assignedUsers->pluck('name')->join(', '),
                'logged_hours' => round($loggedHours, 2),
                'total_logged_hours' => round($loggedHours, 2),
                'is_completed' => $task->progress >= 100,
                'progress' => $task->progress ?: 0,
                'estimated_hours' => $task->estimated_hours ?: 0,
                'created_at' => $task->created_at,
                'updated_at' => $task->updated_at,
            ];
        });

        // Replace the collection in the paginator
        $tasks->setCollection($transformedTasks);

        return response()->json([
            'data' => $transformedTasks,
            'pagination' => [
                'current_page' => $tasks->currentPage(),
                'last_page' => $tasks->lastPage(),
                'per_page' => $tasks->perPage(),
                'total' => $tasks->total(),
                'from' => $tasks->firstItem(),
                'to' => $tasks->lastItem(),
            ],
        ]);
    }

    public function export(Project $project)
    {
        $this->authorizePermission('project_report_view_any');

        $project->load(['members', 'clients', 'milestones', 'tasks.taskStage', 'tasks.members']);
        $stats = $this->calculateProjectStats($project);
        $userStats = $this->calculateUserStats($project);
        $tasks = Task::where('project_id', $project->id)->with(['taskStage', 'members', 'milestone', 'assignedUser'])->get();

        $completionPercentage = $stats['completion_percentage'] ?? 0;

        // Generate high-quality circular progress chart
        $size = 600; // Larger = sharper in PDF at 200dpi
        $centerX = $size / 2;
        $centerY = $size / 2;
        $outerRadius = 160;
        $innerRadius = 140;

        $image = imagecreatetruecolor($size, $size);
        imageantialias($image, true);
        imagesavealpha($image, true);
        $transparent = imagecolorallocatealpha($image, 0, 0, 0, 127);
        imagefill($image, 0, 0, $transparent);

        // Resolve primary color early for GD charts
        $themeColorMap = [
            'blue' => '#3b82f6',
            'green' => '#10B77F',
            'purple' => '#8b5cf6',
            'orange' => '#f97316',
            'red' => '#ef4444',
        ];
        $exportUser = Auth::user();
        $exportWorkspace = $exportUser->currentWorkspace;
        $exportOwnerId = $exportWorkspace->owner_id ?? $exportUser->id;
        $exportThemeColor = Setting::where('user_id', $exportOwnerId)->where('workspace_id', $exportWorkspace->id)->where('key', 'themeColor')->value('value') ?? 'green';
        $exportCustomColor = Setting::where('user_id', $exportOwnerId)->where('workspace_id', $exportWorkspace->id)->where('key', 'customColor')->value('value') ?? '#10B77F';
        $primaryHex = $exportThemeColor === 'custom' ? $exportCustomColor : ($themeColorMap[$exportThemeColor] ?? '#10B77F');
        $primaryHex = ltrim($primaryHex, '#');
        $pr = hexdec(substr($primaryHex, 0, 2));
        $pg = hexdec(substr($primaryHex, 2, 2));
        $pb = hexdec(substr($primaryHex, 4, 2));

        $gray = imagecolorallocate($image, 241, 245, 249);
        $orange = imagecolorallocate($image, $pr, $pg, $pb);
        $black = imagecolorallocate($image, 15, 23, 42);
        $white = imagecolorallocate($image, 255, 255, 255);

        // Draw background donut (gray) - full circle
        imagefilledellipse($image, $centerX, $centerY, $outerRadius * 2, $outerRadius * 2, $gray);
        imagefilledellipse($image, $centerX, $centerY, $innerRadius * 2, $innerRadius * 2, $white);

        // Draw progress arc (orange) on top
        if ($completionPercentage > 0) {
            $endAngle = ($completionPercentage / 100) * 360;
            imagefilledarc($image, $centerX, $centerY, $outerRadius * 2, $outerRadius * 2, -90, -90 + $endAngle, $orange, IMG_ARC_PIE);
            imagefilledellipse($image, $centerX, $centerY, $innerRadius * 2, $innerRadius * 2, $white);

            // Add rounded caps at start and end of arc
            $capRadius = ($outerRadius - $innerRadius) / 2;
            $ringRadius = ($outerRadius + $innerRadius) / 2;

            // Start cap (top)
            $startX = $centerX;
            $startY = $centerY - $ringRadius;
            imagefilledellipse($image, $startX, $startY, $capRadius * 2, $capRadius * 2, $orange);

            // End cap
            $endAngleRad = deg2rad(-90 + $endAngle);
            $endX = $centerX + ($ringRadius * cos($endAngleRad));
            $endY = $centerY + ($ringRadius * sin($endAngleRad));
            imagefilledellipse($image, $endX, $endY, $capRadius * 2, $capRadius * 2, $orange);
        }

        // Add percentage text - draw directly at larger size
        $text = $completionPercentage.'%';

        // Try to use TrueType font if available
        $fontPath = $this->resolveFont(true);
        if ($fontPath) {
            $fontSize = 48;
            $bbox = imagettfbbox($fontSize, 0, $fontPath, $text);
            $textWidth = $bbox[2] - $bbox[0];
            $textHeight = $bbox[1] - $bbox[7];
            $textX = $centerX - ($textWidth / 2);
            $textY = $centerY + ($textHeight / 2);
            imagettftext($image, $fontSize, 0, $textX, $textY, $black, $fontPath, $text);
        } else {
            // Fallback: draw larger with GD font
            $font = 5;
            $scale = 6;
            $charWidth = imagefontwidth($font);
            $charHeight = imagefontheight($font);

            foreach (str_split($text) as $i => $char) {
                $charImg = imagecreatetruecolor($charWidth, $charHeight);
                $bg = imagecolorallocate($charImg, 255, 255, 255);
                $fg = imagecolorallocate($charImg, 31, 41, 55);
                imagefill($charImg, 0, 0, $bg);
                imagechar($charImg, $font, 0, 0, $char, $fg);

                $scaledWidth = $charWidth * $scale;
                $scaledHeight = $charHeight * $scale;
                $totalWidth = strlen($text) * $scaledWidth;
                $startX = $centerX - ($totalWidth / 2);
                $charX = $startX + ($i * $scaledWidth);
                $charY = $centerY - ($scaledHeight / 2);

                imagecopyresampled($image, $charImg, $charX, $charY, 0, 0, $scaledWidth, $scaledHeight, $charWidth, $charHeight);
                imagedestroy($charImg);
            }
        }

        ob_start();
        imagepng($image);
        $imageData = ob_get_clean();
        imagedestroy($image);

        $base64Image = base64_encode($imageData);

        // Generate milestone arc chart (semicircle like overview)
        $milestonePercentage = $stats['milestone_completion_percentage'] ?? 0;
        $arcSize = 400;
        $arcHeight = 210;
        $arcImage = imagecreatetruecolor($arcSize, $arcHeight);
        imagesavealpha($arcImage, true);
        $arcTransparent = imagecolorallocatealpha($arcImage, 0, 0, 0, 127);
        imagefill($arcImage, 0, 0, $arcTransparent);

        $arcGray = imagecolorallocate($arcImage, 241, 245, 249);
        $arcGreen = imagecolorallocate($arcImage, $pr, $pg, $pb);
        $arcBlack = imagecolorallocate($arcImage, 15, 23, 42);
        $arcWhite = imagecolorallocate($arcImage, 255, 255, 255);

        $arcCenterX = $arcSize / 2;
        $arcCenterY = $arcHeight;
        $arcOuterRadius = 160;
        $arcInnerRadius = 140;

        // Draw gray background donut
        imagefilledellipse($arcImage, $arcCenterX, $arcCenterY, $arcOuterRadius * 2, $arcOuterRadius * 2, $arcGray);
        imagefilledellipse($arcImage, $arcCenterX, $arcCenterY, $arcInnerRadius * 2, $arcInnerRadius * 2, $arcWhite);

        // Draw green progress arc
        if ($milestonePercentage > 0) {
            $arcEndAngle = 180 + ($milestonePercentage / 100) * 180;
            imagefilledarc($arcImage, $arcCenterX, $arcCenterY, $arcOuterRadius * 2, $arcOuterRadius * 2, 180, $arcEndAngle, $arcGreen, IMG_ARC_PIE);
            imagefilledellipse($arcImage, $arcCenterX, $arcCenterY, $arcInnerRadius * 2, $arcInnerRadius * 2, $arcWhite);

            // Add rounded caps
            $capRadius = ($arcOuterRadius - $arcInnerRadius) / 2;
            $ringRadius = ($arcOuterRadius + $arcInnerRadius) / 2;

            imagefilledellipse($arcImage, $arcCenterX - $ringRadius, $arcCenterY, $capRadius * 2, $capRadius * 2, $arcGreen);

            $capRad = deg2rad($arcEndAngle);
            $capX = $arcCenterX + ($ringRadius * cos($capRad));
            $capY = $arcCenterY + ($ringRadius * sin($capRad));
            imagefilledellipse($arcImage, $capX, $capY, $capRadius * 2, $capRadius * 2, $arcGreen);
        }

        // Add text in center
        $fontPath = $this->resolveFont(true);
        if ($fontPath) {
            // Percentage text
            $percentText = $milestonePercentage.'%';
            $bbox = imagettfbbox(32, 0, $fontPath, $percentText);
            $textWidth = $bbox[2] - $bbox[0];
            imagettftext($arcImage, 32, 0, $arcCenterX - ($textWidth / 2), $arcCenterY - 50, $arcBlack, $fontPath, $percentText);

            // Progress label
            $progressText = 'Progress';
            $bbox2 = imagettfbbox(18, 0, $fontPath, $progressText);
            $textWidth2 = $bbox2[2] - $bbox2[0];
            imagettftext($arcImage, 18, 0, $arcCenterX - ($textWidth2 / 2), $arcCenterY - 15, $arcGreen, $fontPath, $progressText);
        } else {
            $percentText = $milestonePercentage.'%';
            $this->gdTextCentered($arcImage, $arcCenterX, $arcCenterY - 60, $percentText, $arcBlack, 5);
            $this->gdTextCentered($arcImage, $arcCenterX, $arcCenterY - 35, 'Progress', $arcGreen, 3);
        }

        ob_start();
        imagepng($arcImage);
        $arcImageData = ob_get_clean();
        imagedestroy($arcImage);

        $base64ArcImage = base64_encode($arcImageData);

        // Generate Task Priority horizontal bar chart (modern style)
        $priorityStats = $stats['priority_stats'] ?? [];
        $priorityImage = imagecreatetruecolor(420, 160);
        $priorityWhite = imagecolorallocate($priorityImage, 255, 255, 255);
        imagefill($priorityImage, 0, 0, $priorityWhite);

        $priorityColors = [
            'critical' => imagecolorallocate($priorityImage, 220, 38, 38),
            'high' => imagecolorallocate($priorityImage, 249, 115, 22),
            'medium' => imagecolorallocate($priorityImage, 245, 158, 11),
            'low' => imagecolorallocate($priorityImage, 16, 185, 129),
        ];
        $trackColor = imagecolorallocate($priorityImage, 241, 245, 249);
        $textColor = imagecolorallocate($priorityImage, 51, 65, 85);
        $valueColor = imagecolorallocate($priorityImage, 15, 23, 42);

        $maxValue = max(array_merge([1], array_values($priorityStats)));
        $barHeight = 18;
        $barSpacing = 36;
        $labelX = 10;
        $barStartX = 85;
        $barMaxWidth = 260;
        $startY = 14;

        $i = 0;
        foreach (['critical', 'high', 'medium', 'low'] as $priority) {
            $value = $priorityStats[$priority] ?? 0;
            $barW = $maxValue > 0 ? ($value / $maxValue) * $barMaxWidth : 0;
            $y = $startY + ($i * $barSpacing);

            // Label
            $lbl = ucfirst($priority);
            if ($fontPath) {
                imagettftext($priorityImage, 10, 0, $labelX, $y + 13, $textColor, $fontPath, $lbl);
            } else {
                imagestring($priorityImage, 3, $labelX, (int) $y + 2, $lbl, $textColor);
            }

            // Track (rounded background)
            imagefilledrectangle($priorityImage, $barStartX, $y + 2, $barStartX + $barMaxWidth, $y + $barHeight + 2, $trackColor);

            // Filled bar
            if ($barW > 0) {
                imagefilledrectangle($priorityImage, $barStartX, $y + 2, (int) ($barStartX + $barW), $y + $barHeight + 2, $priorityColors[$priority]);
            }

            // Value at end
            $valText = (string) $value;
            if ($fontPath) {
                imagettftext($priorityImage, 11, 0, $barStartX + $barMaxWidth + 12, $y + 14, $valueColor, $fontPath, $valText);
            } else {
                imagestring($priorityImage, 3, $barStartX + $barMaxWidth + 10, (int) $y + 2, $valText, $valueColor);
            }

            $i++;
        }

        ob_start();
        imagepng($priorityImage);
        $priorityImageData = ob_get_clean();
        imagedestroy($priorityImage);
        $base64PriorityImage = base64_encode($priorityImageData);

        // Generate Task Status donut chart (modern style)
        $statusStats = $stats['status_stats'] ?? [];
        $statusImage = imagecreatetruecolor(420, 200);
        $statusWhite = imagecolorallocate($statusImage, 255, 255, 255);
        imagefill($statusImage, 0, 0, $statusWhite);

        $statusColorMap = [
            'To Do' => imagecolorallocate($statusImage, 100, 116, 139),
            'In Progress' => imagecolorallocate($statusImage, 59, 130, 246),
            'Review' => imagecolorallocate($statusImage, 139, 92, 246),
            'Done' => imagecolorallocate($statusImage, 16, 185, 129),
            'Blocked' => imagecolorallocate($statusImage, 239, 68, 68),
        ];
        $textColor = imagecolorallocate($statusImage, 51, 65, 85);
        $whiteColor = imagecolorallocate($statusImage, 255, 255, 255);
        $centerTextColor = imagecolorallocate($statusImage, 15, 23, 42);

        $total = array_sum($statusStats);
        if ($total > 0) {
            $startAngle = -90;
            $centerX = 100;
            $centerY = 100;
            $outerRadius = 80;
            $innerRadius = 50;

            // Draw donut slices
            foreach ($statusStats as $status => $count) {
                $angle = ($count / $total) * 360;
                $color = $statusColorMap[$status] ?? imagecolorallocate($statusImage, 150, 150, 150);
                imagefilledarc($statusImage, $centerX, $centerY, $outerRadius * 2, $outerRadius * 2, $startAngle, $startAngle + $angle, $color, IMG_ARC_PIE);
                $startAngle += $angle;
            }

            // Cut out center to make donut
            imagefilledellipse($statusImage, $centerX, $centerY, $innerRadius * 2, $innerRadius * 2, $whiteColor);

            // Center total text
            $totalText = (string) $total;
            if ($fontPath) {
                $bbox = imagettfbbox(18, 0, $fontPath, $totalText);
                $tw = $bbox[2] - $bbox[0];
                imagettftext($statusImage, 18, 0, $centerX - (int) ($tw / 2), $centerY + 7, $centerTextColor, $fontPath, $totalText);
            } else {
                $tw = strlen($totalText) * imagefontwidth(5);
                imagestring($statusImage, 5, $centerX - (int) ($tw / 2), $centerY - (int) (imagefontheight(5) / 2), $totalText, $centerTextColor);
            }

            // Legend on right side
            $legendX = 210;
            $legendY = 30;
            foreach ($statusStats as $status => $count) {
                $color = $statusColorMap[$status] ?? imagecolorallocate($statusImage, 150, 150, 150);
                $pct = round(($count / $total) * 100);

                // Color dot
                imagefilledellipse($statusImage, $legendX + 6, $legendY + 6, 12, 12, $color);

                // Status name and count
                $legendText = $status.' ('.$count.')';
                if ($fontPath) {
                    imagettftext($statusImage, 10, 0, $legendX + 18, $legendY + 10, $textColor, $fontPath, $legendText);
                } else {
                    imagestring($statusImage, 2, $legendX + 16, $legendY, $legendText, $textColor);
                }
                $legendY += 30;
            }
        }

        ob_start();
        imagepng($statusImage);
        $statusImageData = ob_get_clean();
        imagedestroy($statusImage);
        $base64StatusImage = base64_encode($statusImageData);

        // Generate Hours Estimation bar chart
        $taskHoursData = $stats['task_hours_data'] ?? [];
        $totalLoggedHours = $stats['total_logged_hours'] ?? 0;

        // Canvas dimensions with generous left margin for Y-axis labels
        $imgW = 900;
        $imgH = 320;
        $marginLeft = 70;   // space for Y-axis labels
        $marginRight = 30;
        $marginTop = 30;
        $marginBottom = 90; // space for X-axis labels
        $chartW = $imgW - $marginLeft - $marginRight;
        $chartH = $imgH - $marginTop - $marginBottom;
        $baseY = $marginTop + $chartH;

        $hoursImage = imagecreatetruecolor($imgW, $imgH);
        // White background so the PNG renders correctly inside DomPDF
        $whiteColor = imagecolorallocate($hoursImage, 255, 255, 255);
        imagefill($hoursImage, 0, 0, $whiteColor);

        $primaryColor = imagecolorallocate($hoursImage, $pr, $pg, $pb);
        $textColor = imagecolorallocate($hoursImage, 55, 65, 81);
        $axisColor = imagecolorallocate($hoursImage, 209, 213, 219);
        $gridColor = imagecolorallocate($hoursImage, 229, 231, 235);

        $hasHoursData = count($taskHoursData) > 0 && max(array_column($taskHoursData, 'logged_hours')) > 0;

        if ($hasHoursData) {
            $displayTasks = array_slice($taskHoursData, 0, 6);
            $count = count($displayTasks);
            $maxHours = max(array_merge([1], array_column($displayTasks, 'logged_hours')));

            // Round maxHours up to a nice step
            $step = max(1, ceil($maxHours / 5));
            $maxHours = $step * ceil($maxHours / $step);

            // Draw horizontal grid lines + Y-axis labels
            for ($i = 0; $i <= $maxHours; $i += $step) {
                $y = $baseY - (($i / $maxHours) * $chartH);
                imageline($hoursImage, $marginLeft, (int) $y, $imgW - $marginRight, (int) $y, $i === 0 ? $axisColor : $gridColor);
                $label = (string) $i;
                if ($fontPath) {
                    $bbox = imagettfbbox(9, 0, $fontPath, $label);
                    $lw = $bbox[2] - $bbox[0];
                    imagettftext($hoursImage, 9, 0, $marginLeft - $lw - 6, (int) $y + 4, $textColor, $fontPath, $label);
                } else {
                    $lw = strlen($label) * imagefontwidth(3);
                    imagestring($hoursImage, 3, (int) ($marginLeft - $lw - 6), (int) $y - (int) (imagefontheight(3) / 2), $label, $textColor);
                }
            }

            // Draw vertical axis line
            imageline($hoursImage, $marginLeft, $marginTop, $marginLeft, $baseY, $axisColor);

            // Bar layout
            $totalBarArea = $chartW / $count;
            $barWidth = (int) ($totalBarArea * 0.55);
            $barGap = $totalBarArea - $barWidth;

            foreach ($displayTasks as $index => $taskData) {
                $hours = $taskData['logged_hours'];
                $barH = $maxHours > 0 ? ($hours / $maxHours) * $chartH : 0;
                $x = $marginLeft + ($index * $totalBarArea) + ($barGap / 2);
                $y = $baseY - $barH;

                // Bar with rounded top feel (draw a filled rect)
                imagefilledrectangle($hoursImage, (int) $x, (int) $y, (int) ($x + $barWidth), $baseY, $primaryColor);

                // Value label above bar
                if ($hours > 0) {
                    $valLabel = $hours.'h';
                    if ($fontPath) {
                        $bbox = imagettfbbox(9, 0, $fontPath, $valLabel);
                        $lw = $bbox[2] - $bbox[0];
                        imagettftext($hoursImage, 9, 0, (int) ($x + $barWidth / 2 - $lw / 2), (int) $y - 5, $textColor, $fontPath, $valLabel);
                    } else {
                        $lw = strlen($valLabel) * imagefontwidth(3);
                        imagestring($hoursImage, 3, (int) ($x + $barWidth / 2 - $lw / 2), (int) $y - imagefontheight(3) - 2, $valLabel, $textColor);
                    }
                }

                // X-axis task name (word-wrapped)
                $taskName = $taskData['task_name'];
                if ($fontPath) {
                    $words = explode(' ', $taskName);
                    $lines = [];
                    $currentLine = '';
                    foreach ($words as $word) {
                        $test = $currentLine === '' ? $word : $currentLine.' '.$word;
                        $bbox = imagettfbbox(8, 0, $fontPath, $test);
                        if (($bbox[2] - $bbox[0]) > $barWidth + 20 && $currentLine !== '') {
                            $lines[] = $currentLine;
                            $currentLine = $word;
                        } else {
                            $currentLine = $test;
                        }
                    }
                    if ($currentLine !== '') {
                        $lines[] = $currentLine;
                    }

                    $lineH = 13;
                    $startLabelY = $baseY + 14;
                    foreach ($lines as $li => $line) {
                        $bbox = imagettfbbox(8, 0, $fontPath, $line);
                        $lw = $bbox[2] - $bbox[0];
                        imagettftext($hoursImage, 8, 0, (int) ($x + $barWidth / 2 - $lw / 2), $startLabelY + ($li * $lineH), $textColor, $fontPath, $line);
                    }
                } else {
                    $maxChars = (int) (($barWidth + 20) / imagefontwidth(2));
                    $truncated = strlen($taskName) > $maxChars ? substr($taskName, 0, $maxChars - 1).'..' : $taskName;
                    $lw = strlen($truncated) * imagefontwidth(2);
                    imagestring($hoursImage, 2, (int) ($x + $barWidth / 2 - $lw / 2), $baseY + 8, $truncated, $textColor);
                }
            }

            // Legend + total
            $legendY = $imgH - 18;
            imagefilledrectangle($hoursImage, $marginLeft, $legendY - 8, $marginLeft + 12, $legendY, $primaryColor);
            if ($fontPath) {
                imagettftext($hoursImage, 9, 0, $marginLeft + 18, $legendY, $textColor, $fontPath, 'Logged Hours');
                $totalLabel = 'Total: '.$totalLoggedHours.'h';
                $bbox = imagettfbbox(9, 0, $fontPath, $totalLabel);
                $lw = $bbox[2] - $bbox[0];
                imagettftext($hoursImage, 9, 0, $imgW - $marginRight - $lw, $legendY, $textColor, $fontPath, $totalLabel);
            } else {
                imagestring($hoursImage, 3, $marginLeft + 18, $legendY - 8, 'Logged Hours', $textColor);
                $totalLabel = 'Total: '.$totalLoggedHours.'h';
                $lw = strlen($totalLabel) * imagefontwidth(3);
                imagestring($hoursImage, 3, $imgW - $marginRight - $lw, $legendY - 8, $totalLabel, $textColor);
            }
        } else {
            // No hours data — render a simple "No hours logged" placeholder
            $grayColor = imagecolorallocate($hoursImage, 156, 163, 175);
            imageline($hoursImage, $marginLeft, $baseY, $imgW - $marginRight, $baseY, $axisColor);
            imageline($hoursImage, $marginLeft, $marginTop, $marginLeft, $baseY, $axisColor);
            $msg = 'No hours logged for this project yet.';
            if ($fontPath) {
                $bbox = imagettfbbox(13, 0, $fontPath, $msg);
                $mx = (int) (($imgW - ($bbox[2] - $bbox[0])) / 2);
                $my = (int) ($marginTop + $chartH / 2);
                imagettftext($hoursImage, 13, 0, $mx, $my, $grayColor, $fontPath, $msg);
            } else {
                $lw = strlen($msg) * imagefontwidth(4);
                imagestring($hoursImage, 4, (int) (($imgW - $lw) / 2), (int) ($marginTop + $chartH / 2 - imagefontheight(4) / 2), $msg, $grayColor);
            }
        }

        ob_start();
        imagepng($hoursImage);
        $hoursImageData = ob_get_clean();
        imagedestroy($hoursImage);
        $base64HoursImage = base64_encode($hoursImageData);

        $projectStatusColors = [
            'planning' => ['bg' => '#dbeafe', 'color' => '#1e40af'],
            'on_hold' => ['bg' => '#fef3c7', 'color' => '#92400e'],
            'in_progress' => ['bg' => '#fed7aa', 'color' => '#c2410c'],
            'completed' => ['bg' => '#dcfce7', 'color' => '#166534'],
            'cancelled' => ['bg' => '#fecaca', 'color' => '#dc2626'],
        ];
        $statusStyle = $projectStatusColors[$project->status] ?? ['bg' => '#f3f4f6', 'color' => '#374151'];
        $projectStatusText = ucfirst(str_replace('_', ' ', $project->status));

        // Resolve primary color from workspace settings
        $themeColorMap = [
            'blue' => '#3b82f6',
            'green' => '#10B77F',
            'purple' => '#8b5cf6',
            'orange' => '#f97316',
            'red' => '#ef4444',
        ];
        $user = Auth::user();
        $workspace = $user->currentWorkspace;
        $ownerId = $workspace->owner_id ?? $user->id;
        $themeColor = Setting::where('user_id', $ownerId)->where('workspace_id', $workspace->id)->where('key', 'themeColor')->value('value') ?? 'green';
        $customColor = Setting::where('user_id', $ownerId)->where('workspace_id', $workspace->id)->where('key', 'customColor')->value('value') ?? '#10B77F';
        $primaryColor = $themeColor === 'custom' ? $customColor : ($themeColorMap[$themeColor] ?? '#10B77F');

        $html = view('pdf.project-report', compact(
            'project',
            'stats',
            'userStats',
            'tasks',
            'base64Image',
            'base64ArcImage',
            'base64PriorityImage',
            'base64StatusImage',
            'base64HoursImage',
            'statusStyle',
            'projectStatusText',
            'primaryColor'
        ))->render();

        $pdf = Pdf::loadHTML($html)
            ->setPaper('a4', 'landscape')
            ->setOptions([
                'dpi' => 96,   // keep px→pt correct; chart PNG sizes handle crispness
                'defaultFont' => 'DejaVu Sans',
                'isHtml5ParserEnabled' => true,
                'isRemoteEnabled' => false,
                'isFontSubsettingEnabled' => true,
            ]);

        return $pdf->download('project_report_'.($project->title ?: $project->name).'_'.date('Y-m-d').'.pdf');
    }

    private function calculateProjectStats($project)
    {
        $this->authorizePermission('project_report_view_any');

        $totalTasks = $project->tasks()->count();
        $completedTasks = $project->tasks()->where('progress', 100)->count();

        $totalMilestones = $project->milestones()->count();
        $completedMilestones = $project->milestones()->where('status', 'completed')->count();
        // Calculate logged hours from timesheet entries
        $totalLoggedHours = TimesheetEntry::whereIn('task_id', $project->tasks()->pluck('id'))->sum('hours');

        // Task priority distribution
        $priorityStats = $project->tasks()
            ->select('priority', DB::raw('count(*) as count'))
            ->groupBy('priority')
            ->pluck('count', 'priority')
            ->toArray();

        // Task status distribution
        $statusStats = $project->tasks()
            ->join('task_stages', 'tasks.task_stage_id', '=', 'task_stages.id')
            ->select('task_stages.name', DB::raw('count(*) as count'))
            ->groupBy('task_stages.name')
            ->pluck('count', 'name')
            ->toArray();

        // Get task-wise hours data for chart
        $taskHoursData = [];
        foreach ($project->tasks as $task) {
            $taskLogged = TimesheetEntry::where('task_id', $task->id)->sum('hours');

            $taskHoursData[] = [
                'task_name' => $task->title,
                'logged_hours' => round($taskLogged, 2),
            ];
        }

        $milestoneProgress = $totalMilestones > 0 ? ($completedMilestones / $totalMilestones) * 100 : 0;

        return [
            'total_tasks' => $totalTasks,
            'completed_tasks' => $completedTasks,
            'completion_percentage' => $project->progress ?? 0,
            'total_milestones' => $totalMilestones,
            'completed_milestones' => $completedMilestones,
            'milestone_completion_percentage' => round($milestoneProgress, 2),
            'total_logged_hours' => round($totalLoggedHours, 2),
            'priority_stats' => $priorityStats,
            'status_stats' => $statusStats,
            'task_hours_data' => $taskHoursData,
            'days_left' => $project->end_date ? Carbon::now()->diffInDays(Carbon::parse($project->end_date), false) : null,
        ];
    }

    private function getProjectChartData($project, $workspace)
    {
        $this->authorizePermission('project_report_view_any');

        // Get last 7 days of task updates
        $dates = collect();
        for ($i = 6; $i >= 0; $i--) {
            $dates->push(Carbon::now()->subDays($i)->format('Y-m-d'));
        }

        $stages = TaskStage::where('workspace_id', $workspace->id)->orderBy('order')->get();

        $chartData = [
            'labels' => $dates->map(function ($date) {
                return Carbon::parse($date)->format('M d');
            })->toArray(),
            'datasets' => [],
        ];

        foreach ($stages as $stage) {
            $data = $dates->map(function ($date) use ($project, $stage) {
                return Task::where('project_id', $project->id)
                    ->where('task_stage_id', $stage->id)
                    ->whereDate('updated_at', $date)
                    ->count();
            })->toArray();

            $chartData['datasets'][] = [
                'label' => $stage->name,
                'data' => $data,
                'backgroundColor' => $stage->color ?? '#3B82F6',
                'borderColor' => $stage->color ?? '#3B82F6',
            ];
        }

        return $chartData;
    }

    public function milestoneReport(Request $request)
    {
        $this->authorizePermission('project_report_view_any');

        $user = Auth::user();
        $workspace = $user->currentWorkspace;

        if (! $workspace) {
            return redirect()->route('dashboard')->with('error', 'No workspace selected.');
        }

        $projects = Project::where('workspace_id', $workspace->id)
            ->with(['milestones' => function ($q) {
                $q->orderBy('order');
            }])
            ->orderBy('title')
            ->get()
            ->map(function ($project) {
                return [
                    'id' => $project->id,
                    'title' => $project->title ?? $project->name,
                    'milestones' => $project->milestones->map(function ($m) {
                        return [
                            'id' => $m->id,
                            'title' => $m->title,
                            'due_date' => $m->due_date,
                            'status' => $m->status,
                            'progress' => $m->progress,
                        ];
                    }),
                ];
            });

        return Inertia::render('project-reports/MilestoneReport', [
            'projects' => $projects,
            'filters' => $request->only(['project_id', 'milestone_id', 'date_from', 'date_to']),
        ]);
    }

    public function milestoneStats(Request $request, ProjectMilestone $milestone)
    {
        $this->authorizePermission('project_report_view_any');
        $data = $this->milestoneReportData($request, $milestone);

        $statusStats = [];
        foreach ($data['stages'] as $stage) {
            if ($stage['count'] > 0) {
                $statusStats[$stage['name']] = $stage['count'];
            }
        }

        return response()->json([
            'total_tasks' => $data['stats']['total'],
            'completed_tasks' => $data['stats']['done'],
            'in_progress_tasks' => $data['stats']['in_progress'],
            'pending_tasks' => $data['stats']['total'] - $data['stats']['done'] - $data['stats']['in_progress'],
            'total_logged_hours' => $data['stats']['hours'],
            'completion_percentage' => $data['stats']['percent'],
            'priority_stats' => $data['tasks']->groupBy(fn ($task) => $task->priority ?: 'medium')->map->count()->toArray(),
            'status_stats' => $statusStats,
            'hours_data' => $data['tasks']->map(fn ($task) => [
                'task_name' => $task->title,
                'logged_hours' => $data['hours'][$task->id] ?? 0,
            ])->values(),
        ]);
    }

    public function exportMilestone(Request $request, ProjectMilestone $milestone)
    {
        $this->authorizePermission('project_report_view_any');

        $workspace = Auth::user()->currentWorkspace;
        $ownerId = $workspace->owner_id ?? Auth::id();
        $data = $this->milestoneReportData($request, $milestone);
        $project = $data['project'];

        $setting = fn (string $key) => Setting::where('user_id', $ownerId)
            ->where('workspace_id', $workspace->id)->where('key', $key)->value('value');

        $themeColorMap = ['blue' => '#3b82f6', 'green' => '#10B77F', 'purple' => '#8b5cf6', 'orange' => '#f97316', 'red' => '#ef4444'];
        $themeColor = $setting('themeColor') ?? 'green';
        $primaryColor = $themeColor === 'custom'
            ? ($setting('customColor') ?? '#10B77F')
            : ($themeColorMap[$themeColor] ?? '#10B77F');

        $companyName = $setting('titleText') ?? $workspace->name;
        $companyLogo = $this->milestoneReportLogo($setting('logoLight'));

        $html = view('pdf.milestone-report', [
            'milestone' => $milestone,
            'project' => $project,
            'tasks' => $data['tasks'],
            'stages' => $data['stages'],
            'stats' => $data['stats'],
            'hours' => $data['hours'],
            'team' => $data['team'],
            'doneStageIds' => $data['doneStageIds'],
            'dateFrom' => $data['dateFrom'],
            'dateTo' => $data['dateTo'],
            'today' => $data['today'],
            'companyName' => $companyName,
            'companyLogo' => $companyLogo,
            'workspaceName' => $workspace->name,
            'primaryColor' => $primaryColor,
        ])->render();

        $pdf = Pdf::loadHTML($html)
            ->setPaper('a4', 'portrait')
            ->setOptions([
                'dpi' => 96,
                'defaultFont' => 'DejaVu Sans',
                'isHtml5ParserEnabled' => true,
                'isRemoteEnabled' => false,
                'isFontSubsettingEnabled' => true,
            ]);

        $filename = 'milestone_report_'.preg_replace('/[^A-Za-z0-9_-]+/', '_', $milestone->title).'_'.date('Y-m-d').'.pdf';

        return $pdf->download($filename);
    }

    /**
     * One reading of a milestone's tasks, shared by the screen and the PDF, so
     * both always agree. A task's state is its board column; "done" is the Done
     * column (or the last column when a workspace has renamed it).
     */
    private function milestoneReportData(Request $request, ProjectMilestone $milestone): array
    {
        $milestone->load(['project', 'creator']);
        $project = $milestone->project;
        $user = Auth::user();

        abort_unless(
            $project && ($user->isSuperAdmin() || (int) $project->workspace_id === (int) $user->current_workspace_id),
            404
        );

        $dateFrom = $request->query('date_from') ?: null;
        $dateTo = $request->query('date_to') ?: null;

        $query = Task::where('milestone_id', $milestone->id)
            ->with(['taskStage', 'members.user', 'assignedUser']);
        if ($dateFrom) {
            $query->where(fn ($q) => $q->whereDate('end_date', '>=', $dateFrom)
                ->orWhere(fn ($q2) => $q2->whereNull('end_date')->whereDate('start_date', '>=', $dateFrom)));
        }
        if ($dateTo) {
            $query->where(fn ($q) => $q->whereDate('start_date', '<=', $dateTo)
                ->orWhere(fn ($q2) => $q2->whereNull('start_date')->whereDate('end_date', '<=', $dateTo)));
        }
        $tasks = $query->get();

        $boardStages = TaskStage::forWorkspace($project->workspace_id)->ordered()->get();
        $doneStage = $boardStages->first(fn ($stage) => strtolower(trim($stage->name)) === 'done') ?? $boardStages->last();
        $firstStage = $boardStages->first();
        $doneStageIds = $doneStage ? [$doneStage->id] : [];

        $hours = TimesheetEntry::whereIn('task_id', $tasks->pluck('id'))
            ->groupBy('task_id')
            ->selectRaw('task_id, SUM(hours) as total')
            ->pluck('total', 'task_id')
            ->map(fn ($h) => round((float) $h, 1))
            ->all();

        $today = now()->startOfDay();
        $dueOf = fn ($task) => $task->end_date ?? $task->due_date;
        $isDone = fn ($task) => in_array($task->task_stage_id, $doneStageIds, true);
        $isOverdue = fn ($task) => ! $isDone($task) && $dueOf($task) && Carbon::parse($dueOf($task))->lt($today);

        // Open work first (earliest due date first, so overdue work leads), finished work last.
        $tasks = $tasks->sortBy([
            fn ($a, $b) => (int) $isDone($a) <=> (int) $isDone($b),
            fn ($a, $b) => ($dueOf($a) ? Carbon::parse($dueOf($a))->timestamp : PHP_INT_MAX)
                <=> ($dueOf($b) ? Carbon::parse($dueOf($b))->timestamp : PHP_INT_MAX),
        ])->values();

        $stages = $boardStages->map(fn ($stage) => [
            'id' => $stage->id,
            'name' => $stage->name,
            'color' => preg_match('/^#[0-9a-fA-F]{6}$/', (string) $stage->color) ? $stage->color : '#64748b',
            'count' => $tasks->where('task_stage_id', $stage->id)->count(),
        ])->values()->all();

        $total = $tasks->count();
        $done = $tasks->filter($isDone)->count();
        $notStarted = $firstStage && ! in_array($firstStage->id, $doneStageIds, true)
            ? $tasks->where('task_stage_id', $firstStage->id)->count() : 0;

        $team = [];
        foreach ($tasks as $task) {
            $people = collect([$task->assignedUser])
                ->merge($task->members?->pluck('user') ?? [])
                ->filter()->unique('id');
            foreach ($people as $person) {
                $team[$person->id] ??= ['name' => $person->name, 'assigned' => 0, 'done' => 0, 'overdue' => 0, 'hours' => 0.0];
                $team[$person->id]['assigned']++;
                $team[$person->id]['done'] += $isDone($task) ? 1 : 0;
                $team[$person->id]['overdue'] += $isOverdue($task) ? 1 : 0;
            }
        }
        $personHours = TimesheetEntry::whereIn('task_id', $tasks->pluck('id'))
            ->groupBy('user_id')
            ->selectRaw('user_id, SUM(hours) as total')
            ->pluck('total', 'user_id');
        foreach ($team as $id => $row) {
            $team[$id]['hours'] = round((float) ($personHours[$id] ?? 0), 1);
        }

        return [
            'project' => $project,
            'tasks' => $tasks,
            'stages' => $stages,
            'hours' => $hours,
            'team' => collect($team)->sortByDesc('assigned')->values()->all(),
            'doneStageIds' => $doneStageIds,
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
            'today' => $today,
            'stats' => [
                'total' => $total,
                'done' => $done,
                'in_progress' => $total - $done - $notStarted,
                'not_started' => $notStarted,
                'overdue' => $tasks->filter($isOverdue)->count(),
                'hours' => round(array_sum($hours), 1),
                'percent' => $total > 0 ? (int) round($done / $total * 100) : 0,
            ],
        ];
    }

    private function milestoneReportLogo(?string $logoPath): ?string
    {
        if (! $logoPath) {
            return null;
        }
        $relative = ltrim(preg_replace('#^/?storage/#', '', $logoPath), '/');
        foreach ([storage_path('app/public/'.$relative), public_path(ltrim($logoPath, '/'))] as $path) {
            $real = realpath($path);
            if ($real && is_file($real) && (str_starts_with($real, realpath(storage_path('app/public')) ?: "\0") || str_starts_with($real, realpath(public_path()) ?: "\0"))) {
                $mime = match (strtolower(pathinfo($real, PATHINFO_EXTENSION))) {
                    'svg' => 'image/svg+xml', 'jpg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp', default => 'image/png',
                };

                return 'data:'.$mime.';base64,'.base64_encode(file_get_contents($real));
            }
        }

        return null;
    }

    private function resolveFont($bold = true)
    {
        $candidates = $bold ? [
            '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
            '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf',
            '/usr/share/fonts/truetype/freefont/FreeSansBold.ttf',
            '/usr/share/fonts/TTF/DejaVuSans-Bold.ttf',
            '/usr/local/share/fonts/DejaVuSans-Bold.ttf',
        ] : [
            '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf',
            '/usr/share/fonts/truetype/liberation/LiberationSans-Regular.ttf',
            '/usr/share/fonts/truetype/freefont/FreeSans.ttf',
            '/usr/share/fonts/TTF/DejaVuSans.ttf',
            '/usr/local/share/fonts/DejaVuSans.ttf',
        ];
        foreach ($candidates as $path) {
            if (file_exists($path)) {
                return $path;
            }
        }

        return null;
    }

    private function gdText($image, $x, $y, $text, $color, $fontSize = 3)
    {
        $font = min(5, max(1, $fontSize));
        imagestring($image, $font, (int) $x, (int) $y - (int) (imagefontheight($font) / 2), $text, $color);
    }

    private function gdTextCentered($image, $centerX, $y, $text, $color, $fontSize = 3)
    {
        $font = min(5, max(1, $fontSize));
        $tw = strlen($text) * imagefontwidth($font);
        imagestring($image, $font, (int) ($centerX - $tw / 2), (int) $y, $text, $color);
    }

    private function calculateUserStats($project)
    {
        $this->authorizePermission('project_report_view_any');

        $userStats = [];

        // Get all users who have tasks assigned in this project using assigned_to field
        $taskUsers = DB::table('tasks')
            ->join('users', 'tasks.assigned_to', '=', 'users.id')
            ->where('tasks.project_id', $project->id)
            ->whereNotNull('tasks.assigned_to')
            ->select('users.id', 'users.name')
            ->distinct()
            ->get();

        // Calculate stats for each user who has tasks assigned
        foreach ($taskUsers as $user) {
            $userId = $user->id;

            // Count assigned tasks
            $assignedTasks = DB::table('tasks')
                ->where('project_id', $project->id)
                ->where('assigned_to', $userId)
                ->count();

            // Count done tasks - check what stage ID is "Done"
            $doneStageId = DB::table('task_stages')
                ->where('workspace_id', $project->workspace_id)
                ->where('name', 'Done')
                ->value('id');

            $doneTasks = DB::table('tasks')
                ->where('project_id', $project->id)
                ->where('assigned_to', $userId)
                ->where('task_stage_id', $doneStageId)
                ->count();

            $userStats[] = [
                'name' => $user->name,
                'role' => 'member',
                'assigned_tasks' => $assignedTasks,
                'done_tasks' => $doneTasks,
            ];
        }

        return $userStats;
    }
}
