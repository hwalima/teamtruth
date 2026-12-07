<?php

namespace App\Modules\Hrm\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Hrm\Models\AttendanceDevice;
use App\Modules\Hrm\Services\AttendanceService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

/**
 * The address biometric terminals (ZKTeco "ADMS" / push protocol, e.g. the
 * SpeedFace M4) talk to. A terminal is set up with this server's address
 * under Comm > Cloud Server Setting and then calls, in plain text:
 *
 *   GET  /iclock/cdata?SN=...&options=all     to fetch its settings
 *   POST /iclock/cdata?SN=...&table=ATTLOG    with clock punches, one per line
 *   GET  /iclock/getrequest?SN=...            to ask for commands (staff names and clock IDs to add)
 *   POST /iclock/devicecmd?SN=...             to report on those commands
 *
 * Only terminals registered under Clock setup (by serial number) are heard;
 * others are noted so HR can see them knocking and register them.
 */
class IclockController extends Controller
{
    public const UNKNOWN_CACHE_KEY = 'hrm.attendance.unknown_devices';

    public function __invoke(Request $request, AttendanceService $attendance, CompanyContext $context, string $path = ''): Response
    {
        $serial = trim((string) $request->query('SN', ''));
        if ($serial === '' || strlen($serial) > 64) {
            return $this->text('OK');
        }

        $device = AttendanceDevice::withoutGlobalScopes()->where('serial_number', $serial)->first();
        if (! $device || ! $device->is_active) {
            $this->noteUnknown($serial, (string) $request->ip(), (bool) $device);

            return $this->text('OK');
        }

        $device->forceFill(['last_seen_at' => now(), 'last_ip' => $request->ip()])->saveQuietly();
        $endpoint = strtolower(preg_replace('/\.aspx$/i', '', basename($path)) ?? '');

        if ($endpoint === 'cdata' && $request->isMethod('GET')) {
            return $this->text($this->options($serial));
        }

        if ($endpoint === 'cdata' && $request->isMethod('POST')) {
            if (strtoupper((string) $request->query('table')) !== 'ATTLOG') {
                return $this->text('OK');
            }
            $company = Company::query()->find($device->company_id);
            if (! $company) {
                return $this->text('OK');
            }
            $previous = $context->activeCompany();
            $context->setActiveCompany($company);
            try {
                $read = $attendance->ingest($device, $request->getContent());
            } finally {
                $context->setActiveCompany($previous);
            }

            return $this->text('OK: '.$read);
        }

        if ($endpoint === 'getrequest') {
            return $this->text($attendance->nextCommands($device));
        }

        if ($endpoint === 'devicecmd' && $request->isMethod('POST')) {
            $attendance->commandResults($device, $request->getContent());
        }

        return $this->text('OK');
    }

    private function options(string $serial): string
    {
        return implode("\n", [
            'GET OPTION FROM: '.$serial,
            'ATTLOGStamp=None',
            'OPERLOGStamp=9999',
            'ATTPHOTOStamp=None',
            'ErrorDelay=30',
            'Delay=10',
            'TransTimes=00:00;14:05',
            'TransInterval=1',
            'TransFlag=TransData AttLog',
            'TimeZone=2',
            'Realtime=1',
            'Encrypt=None',
        ]);
    }

    private function noteUnknown(string $serial, string $ip, bool $inactive): void
    {
        $seen = Cache::get(self::UNKNOWN_CACHE_KEY, []);
        $seen[$serial] = ['serial_number' => $serial, 'ip' => $ip, 'inactive' => $inactive, 'seen_at' => now()->toIso8601String()];
        uasort($seen, fn ($a, $b) => strcmp($b['seen_at'], $a['seen_at']));
        Cache::put(self::UNKNOWN_CACHE_KEY, array_slice($seen, 0, 10, true), now()->addDays(7));
    }

    private function text(string $body): Response
    {
        return response($body, 200, ['Content-Type' => 'text/plain']);
    }
}
