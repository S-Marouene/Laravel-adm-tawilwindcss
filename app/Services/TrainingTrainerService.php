<?php

namespace App\Services;

use App\Models\TrainingPlannedSession;
use App\Models\TrainingSessionTrainer;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * Keeps the trainers of a planned formation in sync with their temporary
 * "formateur" accounts.
 *
 * A trainer is identified by his phone number (fallback: his name). Saving the
 * same trainer again keeps his account and password; removing him disables the
 * temporary login by deleting the generated account.
 */
class TrainingTrainerService
{
    /** @param  array<int, array{name?: string, phone?: string}>  $trainers */
    public function sync(TrainingPlannedSession $session, array $trainers): array
    {
        $normalized = collect($trainers)
            ->map(fn (array $trainer) => [
                'name'  => trim((string) ($trainer['name'] ?? '')),
                'phone' => trim((string) ($trainer['phone'] ?? '')),
            ])
            ->filter(fn (array $trainer) => $trainer['name'] !== '')
            ->unique(fn (array $trainer) => $trainer['phone'] . '|' . $trainer['name'])
            ->values();

        DB::transaction(function () use ($session, $normalized) {
            $session->loadMissing('trainerAccounts');

            $remaining = $session->trainerAccounts->all();
            $keptIds   = [];

            foreach ($normalized as $trainer) {
                $match = $this->findExisting($remaining, $keptIds, $trainer);

                if ($match) {
                    $match->update([
                        'name'  => $trainer['name'],
                        'phone' => $trainer['phone'],
                    ]);

                    if ($match->user) {
                        $match->user->update([
                            'name'  => $trainer['name'],
                            'email' => $this->emailFor($match, $match->user->id),
                        ]);
                    } else {
                        $this->createAccountFor($match);
                    }

                    $keptIds[] = $match->id;

                    continue;
                }

                $row = $session->trainerAccounts()->create([
                    'name'  => $trainer['name'],
                    'phone' => $trainer['phone'],
                ]);

                $this->createAccountFor($row);
                $keptIds[] = $row->id;
            }

            foreach ($session->trainerAccounts()->get() as $row) {
                if (in_array($row->id, $keptIds, true)) {
                    continue;
                }

                $this->deleteAccountFor($row);
                $row->delete();
            }

            // Backward compatibility: the old JSON column is still read by the
            // session cards and by third-party integrations.
            $session->update(['trainers' => $normalized->all()]);
        });

        return $normalized->all();
    }

    /** Generate a fresh temporary password and return it. */
    public function regeneratePassword(TrainingSessionTrainer $trainer): string
    {
        if (! $trainer->user) {
            $this->createAccountFor($trainer);

            return (string) $trainer->fresh()->temp_password;
        }

        $password = $this->temporaryPassword();

        DB::transaction(function () use ($trainer, $password) {
            $trainer->update(['temp_password' => $password]);
            $trainer->user->update(['password' => $password]);
        });

        return $password;
    }

    private function findExisting(array $rows, array $keptIds, array $trainer): ?TrainingSessionTrainer
    {
        foreach ($rows as $row) {
            if (in_array($row->id, $keptIds, true)) {
                continue;
            }

            if ($trainer['phone'] !== '' && $row->phone === $trainer['phone']) {
                return $row;
            }
        }

        foreach ($rows as $row) {
            if (in_array($row->id, $keptIds, true)) {
                continue;
            }

            if ($row->name === $trainer['name']) {
                return $row;
            }
        }

        return null;
    }

    private function createAccountFor(TrainingSessionTrainer $trainer): void
    {
        $password = $this->temporaryPassword();

        // Already linked: refresh the credentials instead of orphaning the
        // previous temporary user.
        if ($trainer->user) {
            $trainer->user->update([
                'name'     => $trainer->name,
                'email'    => $this->emailFor($trainer, $trainer->user->id),
                'password' => $password,
            ]);
            $trainer->update(['temp_password' => $password]);

            return;
        }

        $user = User::create([
            'name'     => $trainer->name,
            'email'    => $this->emailFor($trainer),
            'password' => $password,
            'locale'   => app()->getLocale(),
        ]);

        $user->forceFill(['email_verified_at' => now()])->save();

        Role::firstOrCreate(['name' => 'formateur', 'guard_name' => 'web']);
        $user->syncRoles(['formateur']);

        $trainer->update([
            'user_id'       => $user->id,
            'temp_password' => $password,
        ]);
    }

    /**
     * Build a unique temporary login from the trainer's full name:
     * "Ahmed Ben Salah" → ahmed.ben.salah@onpc.local (2, 3… if taken).
     */
    private function emailFor(TrainingSessionTrainer $trainer, ?int $ignoreUserId = null): string
    {
        $base = Str::slug($trainer->name, '.');

        if ($base === '') {
            $base = 'formateur.' . $trainer->id;
        }

        $email  = $base . '@onpc.local';
        $suffix = 2;

        while (User::query()
            ->where('email', $email)
            ->when($ignoreUserId, fn ($query) => $query->where('id', '!=', $ignoreUserId))
            ->exists()) {
            $email  = $base . $suffix . '@onpc.local';
            $suffix++;
        }

        return $email;
    }

    private function deleteAccountFor(TrainingSessionTrainer $trainer): void
    {
        $user = $trainer->user;

        if (! $user) {
            return;
        }

        // Only delete accounts generated by this service, never a real user
        // that would have been linked by mistake.
        if ($user->hasRole('formateur') && Str::endsWith($user->email, '@onpc.local')) {
            $user->delete();
        }
    }

    private function temporaryPassword(): string
    {
        return Str::upper(Str::random(3))
            . Str::lower(Str::random(4))
            . random_int(10, 99);
    }
}
