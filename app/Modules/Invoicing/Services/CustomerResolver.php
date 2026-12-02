<?php

namespace App\Modules\Invoicing\Services;

use App\Modules\Core\Models\Company;
use App\Modules\Invoicing\Models\Customer;
use Illuminate\Validation\ValidationException;

/**
 * Invoices and quotations can be raised for a customer picked from the list or
 * for one typed in by name. A typed name that matches an existing customer
 * (ignoring case and spacing) reuses it; otherwise the customer is saved, so
 * next time they are found in the list.
 */
class CustomerResolver
{
    /** @param  array{customer_id?: mixed, customer_name?: ?string, customer_email?: ?string, customer_phone?: ?string, currency_code?: ?string}  $data */
    public function resolve(Company $company, array $data): Customer
    {
        if (! empty($data['customer_id'])) {
            return Customer::query()->where('company_id', $company->id)->findOrFail($data['customer_id']);
        }

        $name = preg_replace('/\s+/', ' ', trim((string) ($data['customer_name'] ?? '')));
        if ($name === '') {
            throw ValidationException::withMessages(['customer_name' => 'Choose a customer or type their name.']);
        }

        $existing = Customer::query()->where('company_id', $company->id)
            ->whereRaw('lower(name) = ?', [mb_strtolower($name)])
            ->first();
        if ($existing) {
            return $existing;
        }

        return Customer::query()->create([
            'company_id' => $company->id,
            'code' => $this->nextCode($company),
            'name' => $name,
            'email' => $data['customer_email'] ?? null,
            'phone' => $data['customer_phone'] ?? null,
            'currency_code' => $data['currency_code'] ?? $company->default_currency,
            'is_active' => true,
        ]);
    }

    /** CUS-0001, CUS-0002, … skipping any code already taken in this company. */
    private function nextCode(Company $company): string
    {
        $number = Customer::query()->withoutGlobalScopes()->where('company_id', $company->id)->count() + 1;
        do {
            $code = 'CUS-'.str_pad((string) $number++, 4, '0', STR_PAD_LEFT);
        } while (Customer::query()->withoutGlobalScopes()->where('company_id', $company->id)->where('code', $code)->exists());

        return $code;
    }

    /** Validation rules shared by the invoice and quotation forms. */
    public static function rules(): array
    {
        return [
            'customer_id' => ['nullable', 'required_without:customer_name', 'exists:inv_customers,id'],
            'customer_name' => ['nullable', 'required_without:customer_id', 'string', 'max:255'],
            'customer_email' => ['nullable', 'email', 'max:255'],
            'customer_phone' => ['nullable', 'string', 'max:50'],
        ];
    }
}
