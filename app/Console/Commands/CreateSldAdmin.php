<?php

namespace App\Console\Commands;

use App\Models\Activity;
use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class CreateSldAdmin extends Command
{
    protected $signature = 'sld:admin {email} {--name=SLD Administrator}';

    protected $description = 'Create or promote a super admin using a securely prompted password';

    public function handle(): int
    {
        if (! $this->input->isInteractive()) {
            $this->error('Run this command interactively to enter a password securely.');

            return self::FAILURE;
        }
        $password = $this->secret('Enter a password (at least 12 characters)');
        $data = ['email' => $this->argument('email'), 'name' => $this->option('name'), 'password' => $password];
        $validator = Validator::make($data, ['email' => ['required', 'email'], 'name' => ['required', 'string', 'max:100'], 'password' => ['required', 'string', Password::min(12)]]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }
        DB::transaction(function () use ($data): void {
            $user = User::query()->firstOrNew(['email' => $data['email']]);
            $before = $user->exists ? $user->toArray() : null;
            $user->forceFill($data + ['role_id' => Role::query()->where('system_key', 'super-admin')->sole()->id, 'email_verified_at' => now()])->save();
            Activity::record($user, 'Provisioned super admin', $user, $before, $user->toArray());
        });
        $this->info('Super admin is ready. Sign in using this email and password.');

        return self::SUCCESS;
    }
}
