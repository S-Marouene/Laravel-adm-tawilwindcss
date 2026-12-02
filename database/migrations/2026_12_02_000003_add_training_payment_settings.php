<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Bank details shown to applicants on the training payment page, plus the
     * flag that keeps the online payment method disabled until it is ready.
     */
    public function up(): void
    {
        $settings = [
            [
                'key'         => 'training_bank_name',
                'value'       => 'Banque de Tunisie',
                'type'        => 'string',
                'group'       => 'training_payment',
                'label'       => 'Banque (virement)',
                'description' => 'Nom de la banque où les frais de formation sont réglés par virement.',
                'is_public'   => true,
            ],
            [
                'key'         => 'training_bank_account_holder',
                'value'       => 'Office National de la Protection Civile',
                'type'        => 'string',
                'group'       => 'training_payment',
                'label'       => 'Titulaire du compte',
                'description' => 'Nom du titulaire du compte bancaire affiché sur la page de paiement.',
                'is_public'   => true,
            ],
            [
                'key'         => 'training_bank_rib',
                'value'       => '',
                'type'        => 'string',
                'group'       => 'training_payment',
                'label'       => 'RIB / IBAN',
                'description' => 'Numéro RIB ou IBAN à communiquer au demandeur pour le virement.',
                'is_public'   => true,
            ],
            [
                'key'         => 'training_bank_agency',
                'value'       => '',
                'type'        => 'string',
                'group'       => 'training_payment',
                'label'       => 'Agence bancaire',
                'description' => 'Agence bancaire (optionnel).',
                'is_public'   => true,
            ],
            [
                'key'         => 'training_payment_online_enabled',
                'value'       => '0',
                'type'        => 'boolean',
                'group'       => 'training_payment',
                'label'       => 'Activer le paiement en ligne',
                'description' => 'Laisser désactivé tant que le paiement en ligne n\'est pas disponible.',
                'is_public'   => true,
            ],
        ];

        foreach ($settings as $setting) {
            if (DB::table('settings')->where('key', $setting['key'])->exists()) {
                continue;
            }

            DB::table('settings')->insert($setting + [
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('settings')->whereIn('key', [
            'training_bank_name',
            'training_bank_account_holder',
            'training_bank_rib',
            'training_bank_agency',
            'training_payment_online_enabled',
        ])->delete();
    }
};
