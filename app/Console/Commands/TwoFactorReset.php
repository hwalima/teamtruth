<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Auth\TwoFactorAuthenticator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class TwoFactorReset extends Command
{
    protected $signature = 'two-factor:reset {email : The person who lost their phone and recovery codes} {--force : Do not ask to confirm}';

    protected $description = 'Switch off two-factor sign-in for one person, so they can set it up again on a new phone (owners are asked to at their next sign-in)';

    public function handle(TwoFactorAuthenticator $twoFactor): int
    {
        $user = User::query()->where('email', $this->argument('email'))->first();
        if (! $user) {
            $this->error('No user with that email.');

            return self::FAILURE;
        }
        if (! $twoFactor->enabled($user)) {
            $this->info("{$user->name} does not have two-factor sign-in on.");

            return self::SUCCESS;
        }
        if (! $this->option('force') && ! $this->confirm("Switch off two-factor sign-in for {$user->name}? Only do this once you are sure it is really them.")) {
            return self::FAILURE;
        }

        $twoFactor->disable($user);
        Log::warning('Two-factor: reset from the server', ['user_id' => $user->id]);
        $this->info("Two-factor sign-in is off for {$user->name}.".($twoFactor->requires($user) ? ' They will be asked to set it up again when they next sign in.' : ''));

        return self::SUCCESS;
    }
}
