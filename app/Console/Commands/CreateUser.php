<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class CreateUser extends Command
{
    protected $signature = 'argus:user:create {email} {--name=}';

    protected $description = 'Create a user with access to argus';

    public function handle(): int
    {
        $name = $this->option('name') ?? $this->ask('Name');
        $password = $this->secret('Password (at least 12 characters)');
        $confirmation = $this->secret('Confirm password');

        $validator = Validator::make([
            'name' => is_string($name) ? trim($name) : $name,
            'email' => Str::lower(trim($this->argument('email'))),
            'password' => $password,
            'password_confirmation' => $confirmation,
        ], [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:12', 'confirmed', 'regex:/\A[^\x00]{1,72}\z/'],
        ], [
            'password.regex' => 'The password must be 72 bytes or fewer and cannot contain a null byte.',
        ]);

        if ($validator->fails()) {
            $this->error(implode(PHP_EOL, $validator->errors()->all()));

            return self::FAILURE;
        }

        try {
            User::create($validator->validated());
        } catch (UniqueConstraintViolationException) {
            $this->error('A user with this email already exists.');

            return self::FAILURE;
        }

        $this->info('User created.');

        return self::SUCCESS;
    }
}
