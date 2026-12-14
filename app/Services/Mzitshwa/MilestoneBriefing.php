<?php

namespace App\Services\Mzitshwa;

use App\Models\ProjectMilestone;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Writes the "looking back / next two weeks" part of a milestone report.
 * The AI only sees the milestone's own tasks, their board column, dates,
 * checklists and recent comments; it is asked for JSON, which is checked and
 * trimmed before it reaches the screen or the PDF. A result is kept until the
 * tasks change, so the screen and the PDF show the same text.
 */
class MilestoneBriefing
{
    private const MAX_TASKS = 40;

    private const CACHE_DAYS = 7;

    public function __construct(private AiClient $ai) {}

    public function isConfigured(): bool
    {
        return $this->ai->isConfigured();
    }

    /** The saved briefing for these facts, if one has been written. */
    public function cached(ProjectMilestone $milestone, array $data): ?array
    {
        return Cache::get($this->cacheKey($milestone, $this->facts($milestone, $data)));
    }

    /**
     * The insights for the downloaded PDF: the one written for these exact
     * tasks, else a fresh one, else the last one written for this milestone
     * (if the AI is down), else none. A download never fails because of the AI.
     */
    public function forPdf(ProjectMilestone $milestone, array $data): ?array
    {
        if ($saved = $this->cached($milestone, $data)) {
            return $saved;
        }

        if ($this->isConfigured()) {
            try {
                return $this->generate($milestone, $data);
            } catch (AiException) {
                // Fall through to the last one written.
            }
        }

        return Cache::get($this->latestKey($milestone, $data));
    }

    /**
     * @throws AiException
     */
    public function generate(ProjectMilestone $milestone, array $data, bool $refresh = false): array
    {
        $facts = $this->facts($milestone, $data);
        $key = $this->cacheKey($milestone, $facts);

        if (! $refresh && ($saved = Cache::get($key))) {
            return $saved;
        }

        $timeout = (int) config('mzitshwa.briefing.timeout', 150);
        if (function_exists('set_time_limit')) {
            @set_time_limit($timeout + 30);
        }

        $reply = $this->ai->chat([
            ['role' => 'system', 'content' => $this->instructions()],
            ['role' => 'user', 'content' => json_encode($facts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)],
        ], [], 0.2, [
            'timeout' => $timeout,
            'model' => config('mzitshwa.briefing.model'),
            'max_tokens' => (int) config('mzitshwa.briefing.max_tokens', 3000),
            // A summary of given facts needs no long reasoning, and reasoning is what made it time out.
            'thinking' => false,
        ]);

        $briefing = $this->parse((string) ($reply['content'] ?? ''), $facts);
        Cache::put($key, $briefing, now()->addDays(self::CACHE_DAYS));
        Cache::put($this->latestKey($milestone, $data), $briefing, now()->addDays(self::CACHE_DAYS));

        return $briefing;
    }

    private function instructions(): string
    {
        return <<<'TXT'
You write the review and planning section of a milestone report for a project team.
You get the milestone and its tasks as JSON. "today" is the report date. A task's "stage" is its column on the task board; "done": true means it is finished. "days_late" is how far past its due date an unfinished task is. "last_activity" is when the task was last touched. Comments are the team's own notes, newest first.

Reply with ONLY a JSON object, no markdown, in this shape:
{
  "headline": "one plain sentence on where the milestone stands",
  "looking_back": ["3 to 6 short points on what actually happened: what got finished, what moved, what the comments say"],
  "concerns": ["0 to 4 short points on risks: late or stuck work, people with too much, gaps before the due date"],
  "next_two_weeks": [
    {"focus": "a concrete thing to get done", "owner": "a person's name from the data, or empty", "by": "YYYY-MM-DD or empty", "why": "one short reason"}
  ]
}

Rules:
- Use only the facts given. Never invent tasks, people, numbers or dates.
- Give 3 to 6 items in next_two_weeks, most important first. Late work and work that unblocks others come first. Dates in "by" fall within 14 days of today, and no later than the milestone due date if that is sooner.
- Plain business English, short sentences, no jargon, no emojis. Refer to tasks by their title.
- Write as the project team reporting on its own work. Never mention AI, a model, or that the text was generated.
- If there are no tasks, say so in the headline and suggest planning the work in next_two_weeks.
TXT;
    }

    /** The facts the AI may use; also the cache fingerprint. */
    private function facts(ProjectMilestone $milestone, array $data): array
    {
        /** @var Carbon $today */
        $today = $data['today'];
        $doneIds = $data['doneStageIds'];
        $stageNames = collect($data['stages'])->pluck('name', 'id');

        /** @var Collection $tasks */
        $tasks = $data['tasks']->take(self::MAX_TASKS);
        $tasks->loadMissing([
            'checklists',
            'comments' => fn ($q) => $q->where('created_at', '>=', $today->copy()->subDays(21))->with('user:id,name'),
        ]);

        return [
            'today' => $today->toDateString(),
            'milestone' => [
                'title' => $milestone->title,
                'description' => $this->clip(strip_tags((string) $milestone->description), 400),
                'due' => $milestone->due_date ? Carbon::parse($milestone->due_date)->toDateString() : null,
                'project' => $data['project']->title ?? $data['project']->name ?? null,
            ],
            'period' => ($data['dateFrom'] || $data['dateTo']) ? ['from' => $data['dateFrom'], 'to' => $data['dateTo']] : null,
            'totals' => $data['stats'],
            'people' => array_map(fn ($p) => ['name' => $p['name'], 'tasks' => $p['assigned'], 'done' => $p['done'], 'overdue' => $p['overdue']], $data['team']),
            'tasks' => $tasks->map(function ($task) use ($today, $doneIds, $stageNames) {
                $done = in_array($task->task_stage_id, $doneIds, true);
                $due = $task->end_date ?? $task->due_date;
                $dueDate = $due ? Carbon::parse($due) : null;
                $people = collect([$task->assignedUser])->merge($task->members?->pluck('user') ?? [])->filter()->unique('id')->pluck('name')->values()->all();

                return array_filter([
                    'title' => $this->clip((string) $task->title, 140),
                    'stage' => $stageNames[$task->task_stage_id] ?? null,
                    'done' => $done,
                    'priority' => $task->priority,
                    'people' => $people,
                    'start' => $task->start_date ? Carbon::parse($task->start_date)->toDateString() : null,
                    'due' => $dueDate?->toDateString(),
                    'days_late' => (! $done && $dueDate && $dueDate->lt($today)) ? (int) $dueDate->diffInDays($today) : null,
                    'last_activity' => $task->updated_at?->toDateString(),
                    'description' => $done ? null : $this->clip(strip_tags((string) $task->description), 120),
                    'checklist' => $task->checklists->isNotEmpty()
                        ? $task->checklists->where('is_completed', true)->count().' of '.$task->checklists->count().' ticked'
                        : null,
                    'comments' => $task->comments->take(2)->map(fn ($c) => trim(($c->user->name ?? 'Someone').' ('.$c->created_at->toDateString().'): '.$this->clip(strip_tags((string) $c->comment), 160)))->values()->all(),
                ], fn ($v) => $v !== null && $v !== '' && $v !== []);
            })->values()->all(),
        ];
    }

    /** Checks the AI's reply and keeps only what fits the expected shape. */
    private function parse(string $content, array $facts): array
    {
        $json = trim((string) preg_replace('/^```(?:json)?\s*|\s*```$/i', '', trim($content)));
        if (! str_starts_with($json, '{') && preg_match('/\{.*\}/s', $json, $m)) {
            $json = $m[0];
        }
        $raw = json_decode($json, true);

        if (! is_array($raw)) {
            throw new AiException(__('The AI reply could not be read. Please try again.'));
        }

        $names = collect($facts['people'])->pluck('name')->map(fn ($n) => mb_strtolower($n));
        $list = fn ($items, int $max) => collect(is_array($items) ? $items : [])
            ->filter(fn ($v) => is_string($v) && trim($v) !== '')
            ->map(fn ($v) => $this->clip(trim($v), 300))
            ->take($max)->values()->all();

        $plan = collect(is_array($raw['next_two_weeks'] ?? null) ? $raw['next_two_weeks'] : [])
            ->filter(fn ($item) => is_array($item) && is_string($item['focus'] ?? null) && trim($item['focus']) !== '')
            ->map(function ($item) use ($names) {
                $owner = is_string($item['owner'] ?? null) ? trim($item['owner']) : '';
                $by = is_string($item['by'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $item['by']) ? $item['by'] : null;

                return [
                    'focus' => $this->clip(trim($item['focus']), 200),
                    'owner' => $owner !== '' && $names->contains(mb_strtolower($owner)) ? $owner : null,
                    'by' => $by,
                    'why' => is_string($item['why'] ?? null) ? $this->clip(trim($item['why']), 200) : null,
                ];
            })
            ->take(6)->values()->all();

        $headline = is_string($raw['headline'] ?? null) ? $this->clip(trim($raw['headline']), 300) : '';

        if ($headline === '' && $plan === []) {
            throw new AiException(__('The AI reply could not be read. Please try again.'));
        }

        return [
            'headline' => $headline,
            'looking_back' => $list($raw['looking_back'] ?? [], 6),
            'concerns' => $list($raw['concerns'] ?? [], 4),
            'next_two_weeks' => $plan,
            'generated_at' => now()->toIso8601String(),
        ];
    }

    private function cacheKey(ProjectMilestone $milestone, array $facts): string
    {
        return 'milestone-briefing:'.$milestone->id.':'.md5(json_encode($facts));
    }

    private function latestKey(ProjectMilestone $milestone, array $data): string
    {
        return 'milestone-briefing-latest:'.$milestone->id.':'.md5(($data['dateFrom'] ?? '').'|'.($data['dateTo'] ?? ''));
    }

    private function clip(string $text, int $max): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        return mb_strlen($text) > $max ? rtrim(mb_substr($text, 0, $max - 1)).'…' : $text;
    }
}
