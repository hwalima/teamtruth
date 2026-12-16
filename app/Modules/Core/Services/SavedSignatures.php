<?php

namespace App\Modules\Core\Services;

use App\Http\Controllers\Settings\SignatureController;
use App\Models\User;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Models\CompanyErpRole;
use App\Modules\Core\Models\CompanySignatory;
use App\Modules\Hrm\Models\Employee;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Who signs a printed document, with their job title and saved signature, ready for a PDF.
 *
 * A signature set up for the company (Company signatories) wins; otherwise the one the
 * person saved on their own profile. A title comes from the company signatory record,
 * then the person's job on their employee record, then their role in the company.
 */
class SavedSignatures
{
    /** The person's active signatory record, preferring this company's. */
    public function signatory(User $user, ?Company $prefer = null): ?CompanySignatory
    {
        return CompanySignatory::query()
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->orderByRaw('company_id = ? desc', [$prefer?->id ?? 0])
            ->orderBy('sort_order')
            ->get()
            ->sortByDesc(fn (CompanySignatory $s) => $s->signature_image_path && Storage::disk('public')->exists($s->signature_image_path))
            ->first();
    }

    /** The saved signature as a data URI for the PDF, or null when there is none. */
    public function dataUri(User $user, ?Company $prefer = null): ?string
    {
        $path = $this->signatory($user, $prefer)?->signature_image_path;
        if ($path && Storage::disk('public')->exists($path)) {
            return $this->encode('public', $path);
        }
        if ($user->signature_path && Storage::disk(SignatureController::DISK)->exists($user->signature_path)) {
            return $this->encode(SignatureController::DISK, $user->signature_path);
        }

        return null;
    }

    /** The person's job title: as a signatory, else on their employee record, else their company role. */
    public function title(User $user, Company $company, ?string $fallback = null): ?string
    {
        $title = $this->signatory($user, $company)?->title;
        if (filled($title)) {
            return $title;
        }

        $position = Employee::withoutGlobalScopes()->with('position:id,name')
            ->where('user_id', $user->id)->whereNotNull('position_id')
            ->orderByRaw('company_id = ? desc', [$company->id])
            ->get()
            ->map(fn (Employee $employee) => $employee->position?->name)
            ->first(fn (?string $name) => filled($name));
        if (filled($position)) {
            return $position;
        }

        $roleId = $company->users()->whereKey($user->id)->first()?->pivot?->erp_role_id;
        $role = $roleId ? CompanyErpRole::query()->where('company_id', $company->id)->whereKey($roleId)->first() : null;
        if ($role && ! in_array($role->slug, ['owner', 'hr-manager'], true) && filled($role->name)) {
            return $role->name;
        }

        return $fallback;
    }

    /**
     * A signing block for one person.
     *
     * @return array{name: string, title: ?string, signature: ?string}
     */
    public function block(User $user, Company $company, ?string $fallbackTitle = null): array
    {
        return [
            'name' => $this->signatory($user, $company)?->name ?: $user->name,
            'title' => $this->title($user, $company, $fallbackTitle),
            'signature' => $this->dataUri($user, $company),
        ];
    }

    /**
     * Who signs on behalf of the company as its owner: an active owner, preferring one
     * with a saved signature.
     *
     * @return array{name: string, title: ?string, signature: ?string}|null
     */
    public function owner(Company $company): ?array
    {
        $owners = $company->users()->wherePivot('role', 'owner')->wherePivot('is_active', true)->orderBy('users.id')->get();

        return $this->first($owners, $company, 'Owner');
    }

    /**
     * The company's HR manager: an active member holding the HR Manager role, preferring
     * one with a saved signature.
     *
     * @return array{name: string, title: ?string, signature: ?string}|null
     */
    public function hrManager(Company $company): ?array
    {
        $roleIds = CompanyErpRole::query()->where('company_id', $company->id)->where('slug', 'hr-manager')->pluck('id');
        $managers = $company->users()->wherePivot('is_active', true)
            ->where(fn ($q) => $q->where('company_user.role', 'hr-manager')->orWhereIn('company_user.erp_role_id', $roleIds))
            ->orderBy('users.id')->get();

        return $this->first($managers, $company, 'Human Resources Manager');
    }

    /** @param  Collection<int, User>  $people */
    private function first(Collection $people, Company $company, string $fallbackTitle): ?array
    {
        $blocks = $people->map(fn (User $user) => $this->block($user, $company, $fallbackTitle));

        return $blocks->firstWhere('signature', '!=', null) ?? $blocks->first();
    }

    private function encode(string $disk, string $path): ?string
    {
        $mime = Storage::disk($disk)->mimeType($path);

        return in_array($mime, ['image/png', 'image/jpeg', 'image/gif'], true)
            ? 'data:'.$mime.';base64,'.base64_encode(Storage::disk($disk)->get($path))
            : null;
    }
}
