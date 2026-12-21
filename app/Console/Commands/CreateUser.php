<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

#[Signature('user:create {email} {password} {--name= : Display name (defaults to the email prefix)}')]
#[Description('Create an admin user, or reset the password if the email already exists')]
class CreateUser extends Command
{
    public function handle(): int
    {
        $email = $this->argument('email');
        $password = $this->argument('password');

        $validator = Validator::make(
            ['email' => $email, 'password' => $password],
            ['email' => ['required', 'email', 'max:255'], 'password' => ['required', 'string', 'min:8']]
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = User::firstOrNew(['email' => $email]);
        $existed = $user->exists;

        $user->name = $this->option('name') ?: ($user->name ?: Str::before($email, '@'));
        $user->password = $password;
        $user->email_verified_at ??= now();
        $user->save();

        $this->info($existed ? "Password updated for {$email}." : "User {$email} created.");

        return self::SUCCESS;
    }
}
