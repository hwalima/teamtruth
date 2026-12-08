<?php

namespace App\Modules\Hrm\Http\Controllers;

use App\Modules\Core\Services\DocumentRenderer;
use App\Modules\Hrm\Enums\EmployeeStatus;
use App\Modules\Hrm\Models\Employee;
use App\Modules\Hrm\Models\JobDescription;
use App\Modules\Hrm\Models\JobDescriptionAcknowledgement;
use App\Modules\Hrm\Models\Position;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Job descriptions per position, kept in versions: a draft is written and
 * edited, publishing it makes it the position's current description (the
 * one before is archived), and a change later starts a new draft version.
 */
class JobDescriptionController extends HrmController
{
    public const STATUSES = ['draft' => 'Draft', 'published' => 'Published', 'archived' => 'Archived'];

    public function index(Request $request): Response
    {
        $search = (string) $request->input('search', '');
        $status = (string) $request->input('status', '');

        $descriptions = JobDescription::query()
            ->with(['position:id,code,name,department_id', 'position.department:id,name', 'creator:id,name'])
            ->when($search !== '', fn ($q) => $q->whereHas('position', fn ($p) => $p
                ->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%")))
            ->when(array_key_exists($status, self::STATUSES), fn ($q) => $q->where('status', $status))
            ->orderByRaw("CASE status WHEN 'draft' THEN 0 WHEN 'published' THEN 1 ELSE 2 END")
            ->orderBy('position_id')->orderByDesc('version')
            ->paginate(30)
            ->withQueryString();
        $this->attachAcknowledgements($descriptions->getCollection());

        return Inertia::render('Erp/Hrm/Organization/JobDescriptions/Index', [
            'company' => $this->company(),
            'descriptions' => $descriptions,
            'filters' => ['search' => $search, 'status' => $status],
            'statusOptions' => self::STATUSES,
            'positionOptions' => Position::query()->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name'])
                ->map(fn (Position $p) => ['value' => $p->id, 'label' => $p->code ? "{$p->name} ({$p->code})" : $p->name]),
            'counts' => [
                'positions' => Position::query()->where('is_active', true)->count(),
                'covered' => JobDescription::query()->where('status', 'published')->distinct()->count('position_id'),
                'drafts' => JobDescription::query()->where('status', 'draft')->count(),
            ],
            'canManage' => $this->allowsErpPermission('erp.hrm.position.manage'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, true);
        $this->assertNoOtherDraft((int) $data['position_id']);

        JobDescription::query()->create([
            ...$data,
            'version' => $this->nextVersion((int) $data['position_id']),
            'status' => 'draft',
            'created_by' => $request->user()->id,
            'updated_by' => $request->user()->id,
        ]);

        return back()->with('success', 'Job description saved as a draft.');
    }

    public function update(Request $request, JobDescription $jobDescription): RedirectResponse
    {
        $this->assertDraft($jobDescription, 'Only a draft can be changed. Start a new version to change a published description.');
        $jobDescription->update([...$this->validated($request, false), 'updated_by' => $request->user()->id]);

        return back()->with('success', 'Job description updated.');
    }

    public function destroy(JobDescription $jobDescription): RedirectResponse
    {
        $this->assertDraft($jobDescription, 'Only a draft can be deleted. Published and archived versions are kept as a record.');
        $jobDescription->delete();

        return back()->with('success', 'Draft deleted.');
    }

    public function publish(Request $request, JobDescription $jobDescription): RedirectResponse
    {
        $this->assertDraft($jobDescription, 'Only a draft can be published.');

        DB::transaction(function () use ($request, $jobDescription): void {
            JobDescription::query()->where('position_id', $jobDescription->position_id)->where('status', 'published')
                ->each(fn (JobDescription $old) => $old->update(['status' => 'archived', 'updated_by' => $request->user()->id]));
            $jobDescription->update(['status' => 'published', 'published_at' => now(), 'updated_by' => $request->user()->id]);
        });

        return back()->with('success', "Version {$jobDescription->version} is now the position's job description.");
    }

    public function revise(Request $request, JobDescription $jobDescription): RedirectResponse
    {
        $this->assertNoOtherDraft($jobDescription->position_id);

        JobDescription::query()->create([
            ...$jobDescription->only(['position_id', 'purpose', 'key_duties', 'kpis', 'qualifications', 'experience_required', 'skills_required', 'reporting_line']),
            'version' => $this->nextVersion($jobDescription->position_id),
            'status' => 'draft',
            'created_by' => $request->user()->id,
            'updated_by' => $request->user()->id,
        ]);

        return back()->with('success', 'A new draft version was started from this one.');
    }

    public function archive(Request $request, JobDescription $jobDescription): RedirectResponse
    {
        if ($jobDescription->status !== 'published') {
            throw ValidationException::withMessages(['record' => 'Only the published description can be archived.']);
        }
        $jobDescription->update(['status' => 'archived', 'updated_by' => $request->user()->id]);

        return back()->with('success', 'Job description archived. The position has no current description now.');
    }

    public function pdf(JobDescription $jobDescription, DocumentRenderer $renderer): HttpResponse
    {
        $jobDescription->load(['position.department:id,name', 'position.grade:id,name', 'position.reportsTo:id,name']);
        $pdf = $renderer->render($jobDescription, 'pdf.documents.job-description', [
            'documentTitle' => 'Job description · '.$jobDescription->position->name,
            'jobDescription' => $jobDescription,
            'statusLabel' => self::STATUSES[$jobDescription->status] ?? Str::headline($jobDescription->status),
        ]);
        $filename = Str::slug('job description '.$jobDescription->position->name.' v'.$jobDescription->version).'.pdf';

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
        ]);
    }

    /**
     * For each published version: how many people in the position have confirmed
     * reading it, and who has not yet.
     *
     * @param  Collection<int, JobDescription>  $descriptions
     */
    private function attachAcknowledgements($descriptions): void
    {
        $published = $descriptions->where('status', 'published');
        if ($published->isEmpty()) {
            return;
        }

        $staff = Employee::query()
            ->whereIn('position_id', $published->pluck('position_id')->unique())
            ->whereIn('status', [EmployeeStatus::Active->value, EmployeeStatus::Probation->value, EmployeeStatus::OnLeave->value])
            ->orderBy('first_name')
            ->get(['id', 'position_id', 'first_name', 'middle_name', 'last_name'])
            ->groupBy('position_id');
        $confirmed = JobDescriptionAcknowledgement::query()
            ->whereIn('job_description_id', $published->pluck('id'))
            ->get(['job_description_id', 'employee_id'])
            ->groupBy('job_description_id')
            ->map(fn ($rows) => $rows->pluck('employee_id')->map(fn ($id) => (int) $id)->all());

        $descriptions->each(function (JobDescription $description) use ($staff, $confirmed): void {
            if ($description->status !== 'published') {
                $description->setAttribute('acknowledgement', null);

                return;
            }
            $people = $staff->get($description->position_id, collect());
            $done = $confirmed->get($description->id, []);
            $description->setAttribute('acknowledgement', [
                'staff' => $people->count(),
                'confirmed' => $people->whereIn('id', $done)->count(),
                'waiting' => $people->whereNotIn('id', $done)->map(fn (Employee $e) => $e->full_name)->values()->all(),
            ]);
        });
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $creating): array
    {
        $companyId = $this->company()->id;
        $data = $request->validate([
            'position_id' => [$creating ? 'required' : 'nullable', 'integer', Rule::exists('hrm_positions', 'id')->where('company_id', $companyId)],
            'purpose' => 'required|string|max:5000',
            'key_duties' => 'nullable|string|max:20000',
            'kpis' => 'nullable|string|max:20000',
            'qualifications' => 'nullable|string|max:5000',
            'experience_required' => 'nullable|string|max:5000',
            'skills_required' => 'nullable|string|max:5000',
            'reporting_line' => 'nullable|string|max:2000',
        ]);

        if (! $creating) {
            unset($data['position_id']); // A version stays with its position.
        }

        return [
            ...$data,
            'key_duties' => self::lines($data['key_duties'] ?? null),
            'kpis' => self::lines($data['kpis'] ?? null),
        ];
    }

    /** One item per line, without bullets or blank lines. */
    private static function lines(?string $text): array
    {
        return collect(preg_split('/\R/', (string) $text))
            ->map(fn (string $line) => trim(preg_replace('/^\s*([-*•]|\d+[.)])\s+/u', '', $line) ?? $line))
            ->filter(fn (string $line) => $line !== '')
            ->values()->all();
    }

    private function nextVersion(int $positionId): int
    {
        return (int) JobDescription::query()->where('position_id', $positionId)->max('version') + 1;
    }

    private function assertDraft(JobDescription $description, string $message): void
    {
        if ($description->status !== 'draft') {
            throw ValidationException::withMessages(['record' => $message]);
        }
    }

    private function assertNoOtherDraft(int $positionId): void
    {
        if (JobDescription::query()->where('position_id', $positionId)->where('status', 'draft')->exists()) {
            throw ValidationException::withMessages([
                'record' => 'This position already has a draft job description. Finish or delete that draft first.',
                'position_id' => 'This position already has a draft. Finish or delete it first.',
            ]);
        }
    }
}
