<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Temporary trainer logins used to be "formateur.{id}@onpc.local". They now
 * use the trainer's full name (ahmed.ben.salah@onpc.local) so the credentials
 * shown to the administration are immediately recognisable.
 *
 * Existing accounts are renamed here; a numeric suffix keeps the address
 * unique when two trainers share the same name.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! DB::getSchemaBuilder()->hasTable('training_session_trainers')) {
            return;
        }

        $rows = DB::table('training_session_trainers')
            ->whereNotNull('user_id')
            ->orderBy('id')
            ->get();

        foreach ($rows as $row) {
            $base = Str::slug((string) $row->name, '.');

            if ($base === '') {
                $base = 'formateur.' . $row->id;
            }

            $email  = $base . '@onpc.local';
            $suffix = 2;

            while (DB::table('users')
                ->where('email', $email)
                ->where('id', '!=', $row->user_id)
                ->exists()) {
                $email  = $base . $suffix . '@onpc.local';
                $suffix++;
            }

            DB::table('users')
                ->where('id', $row->user_id)
                ->update(['email' => $email]);
        }
    }

    public function down(): void
    {
        // The previous identifier cannot be reconstructed reliably; keep the
        // readable full-name address.
    }
};
