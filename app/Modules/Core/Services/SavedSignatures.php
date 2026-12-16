<?php

namespace App\Modules\Core\Services;

use App\Models\User;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Models\CompanySignatory;
use Illuminate\Support\Facades\Storage;

/**
 * Signatures people have saved as company signatories, ready to print on a PDF.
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
        $disk = Storage::disk('public');
        if (! $path || ! $disk->exists($path)) {
            return null;
        }
        $mime = $disk->mimeType($path);

        return in_array($mime, ['image/png', 'image/jpeg', 'image/gif'], true) ? 'data:'.$mime.';base64,'.base64_encode($disk->get($path)) : null;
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
        $signed = $owners->map(fn (User $user) => ['user' => $user, 'signature' => $this->dataUri($user, $company)]);
        $pick = $signed->firstWhere('signature', '!=', null) ?? $signed->first();
        if ($pick === null) {
            return null;
        }

        return [
            'name' => $this->signatory($pick['user'], $company)?->name ?: $pick['user']->name,
            'title' => $this->signatory($pick['user'], $company)?->title ?: 'Owner',
            'signature' => $pick['signature'],
        ];
    }
}
