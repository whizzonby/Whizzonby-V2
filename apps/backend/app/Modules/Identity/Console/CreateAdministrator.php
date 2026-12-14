<?php

namespace App\Modules\Identity\Console;

use App\Modules\Audit\AuditLogger;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Role;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\select;
use function Laravel\Prompts\text;

/**
 * The only supported way to create the first administrator. There is no public registration.
 *
 *   php artisan whizzonby:create-admin
 *   php artisan whizzonby:create-admin --name="Jane Doe" --email=jane@example.org --role=super-administrator --generate-password
 *
 * Passwords are never accepted as command options, because those end up in shell history and process lists.
 */
class CreateAdministrator extends Command
{
    protected $signature = 'whizzonby:create-admin
        {--name= : Full name}
        {--email= : Email address used to sign in}
        {--role= : Role slug (defaults to super-administrator)}
        {--generate-password : Generate a strong random password and print it once}';

    protected $description = 'Create an administrator account for the Whizzonby administration panel';

    public function handle(AuditLogger $audit): int
    {
        // Make sure the roles exist (safe to run repeatedly).
        $this->callSilently('db:seed', ['--class' => RolesAndPermissionsSeeder::class, '--force' => true]);

        $name = $this->option('name') ?: text('Full name', required: true);
        $email = Str::lower(trim((string) ($this->option('email') ?: text('Email address', required: true))));
        $role = $this->option('role') ?: ($this->input->isInteractive()
            ? select('Role', array_combine(Role::values(), array_map(fn (Role $r) => $r->label(), Role::cases())), Role::SuperAdministrator->value)
            : Role::SuperAdministrator->value);

        $generated = (bool) $this->option('generate-password');
        $plain = $generated ? $this->strongPassword() : password('Password (min. 12 characters, mixed case, numbers and symbols)', required: true);

        $validator = Validator::make(
            ['name' => $name, 'email' => $email, 'role' => $role, 'password' => $plain],
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email:rfc', 'max:254', 'unique:users,email'],
                'role' => ['required', 'in:'.implode(',', Role::values())],
                'password' => ['required', Password::defaults()],
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        $user = DB::transaction(function () use ($name, $email, $plain, $role) {
            $user = User::create(['name' => $name, 'email' => $email, 'password' => $plain, 'is_active' => true]);
            $user->forceFill(['email_verified_at' => now()])->saveQuietly();
            $user->assignRole($role);

            return $user;
        });

        $audit->record('admin.provisioned_via_cli', $user, "Administrator provisioned from the command line with role {$role}");

        $this->components->info("Administrator {$email} created with role '{$role}'.");
        if ($generated) {
            $this->components->warn('Generated password (shown once, store it in a password manager):');
            $this->line('  '.$plain);
        }
        $this->components->info('Multi-factor authentication must be set up on first sign-in.');

        return self::SUCCESS;
    }

    private function strongPassword(): string
    {
        // Guarantees one of each character class, then pads with random characters.
        do {
            $pw = Str::password(24);
        } while (! preg_match('/[a-z]/', $pw) || ! preg_match('/[A-Z]/', $pw) || ! preg_match('/\d/', $pw) || ! preg_match('/[^A-Za-z0-9]/', $pw));

        return $pw;
    }
}
