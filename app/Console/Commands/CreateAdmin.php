<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreateAdmin extends Command
{
    protected $signature = 'ads:admin {email} {--reset : Replace an existing administrator password} {--generate : Print a generated temporary password to a private destination}';

    protected $description = 'Create an administrator; requires a password change on first login';

    public function handle(): int
    {
        $email = strtolower($this->argument('email'));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Invalid email.');

            return 1;
        }
        $user = User::where('email', $email)->first();
        if ($user && ! $this->option('reset')) {
            $this->error('Account exists. Use --reset intentionally.');

            return 1;
        }
        $password = $this->option('generate') ? Str::password(28) : $this->secret('Temporary password (at least 14 characters including letters and numbers)');
        if (! is_string($password) || strlen($password) < 14 || ! preg_match('/[a-zA-Z]/', $password) || ! preg_match('/[0-9]/', $password)) {
            $this->error('Use at least 14 characters including letters and numbers.');

            return 1;
        }
        $user ??= new User;
        $user->forceFill(['name' => 'Victor Galindo', 'email' => $email, 'password' => $password, 'is_admin' => true, 'must_change_password' => true, 'remember_token' => Str::random(60)])->save();
        DB::table('sessions')->where('user_id', $user->id)->delete();
        if ($this->option('generate')) {
            $this->line($password);
        } else {
            $this->info('Administrator ready. Password change required at sign-in.');
        }

        return 0;
    }
}
