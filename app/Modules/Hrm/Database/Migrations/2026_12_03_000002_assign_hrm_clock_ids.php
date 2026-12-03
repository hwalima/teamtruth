<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Give every current member of staff without a clock ID the next free number
 * in their company, in staff-number order, so HR does not have to key them in.
 * Numbers already used by anyone (including removed staff) or already seen on
 * a terminal are skipped. Leavers are left alone. New staff get one when they
 * are added (see Employee::nextClockId).
 */
return new class extends Migration
{
    public function up(): void
    {
        $numeric = fn ($ids) => collect($ids)->filter(fn ($id) => is_string($id) && ctype_digit($id) && strlen($id) <= 9)->map(fn ($id) => (int) $id);

        $companies = DB::table('hrm_employees')->whereNull('clock_id')->where('status', '!=', 'terminated')
            ->whereNull('deleted_at')->distinct()->pluck('company_id');

        foreach ($companies as $companyId) {
            $taken = $numeric(DB::table('hrm_employees')->where('company_id', $companyId)->whereNotNull('clock_id')->pluck('clock_id'))
                ->merge($numeric(DB::table('hrm_attendance_punches')->where('company_id', $companyId)->distinct()->pluck('clock_id')))
                ->flip();
            $next = ($numeric(DB::table('hrm_employees')->where('company_id', $companyId)->whereNotNull('clock_id')->pluck('clock_id'))->max() ?? 0) + 1;

            $people = DB::table('hrm_employees')->where('company_id', $companyId)->whereNull('clock_id')
                ->where('status', '!=', 'terminated')->whereNull('deleted_at')
                ->orderBy('employee_number')->orderBy('id')->pluck('id');

            foreach ($people as $id) {
                while ($taken->has($next)) {
                    $next++;
                }
                DB::table('hrm_employees')->where('id', $id)->update(['clock_id' => (string) $next]);
                $taken->put($next, true);
                $next++;
            }
        }
    }

    public function down(): void
    {
        // Clock IDs handed out here may already be enrolled on terminals; keep them.
    }
};
