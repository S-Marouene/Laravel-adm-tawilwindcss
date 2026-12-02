<?php

use App\Models\Delegation;
use App\Models\Governorate;
use App\Models\Service;
use App\Models\TrainingDocument;
use App\Models\TrainingRequest;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

/**
 * Training payment step: the applicant uploads a bank transfer proof, or the
 * administration records an office payment (fee + receipt number).
 */
beforeEach(function () {
    $this->app->setLocale('fr');

    foreach (['super-admin', 'admin', 'centrale', 'manager', 'user'] as $name) {
        Role::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
    }

    $governorate = Governorate::create([
        'id'      => 4,
        'name_ar' => 'بن عروس',
        'name_fr' => 'Ben Arous',
        'name_en' => 'Ben Arous',
    ]);
    $delegation = Delegation::create([
        'governorate_id' => $governorate->id,
        'name_ar'        => 'بن عروس',
        'name_fr'        => 'Ben Arous',
        'name_en'        => 'Ben Arous',
    ]);

    $this->service = Service::create([
        'key'       => Service::SERVICE_TRAINING,
        'name_ar'   => 'خدمات التكوين',
        'name_fr'   => 'Formations',
        'name_en'   => 'Training',
        'is_active' => true,
    ]);

    $this->citizen = User::factory()->create();
    $this->citizen->assignRole('user');

    $this->trainingRequest = TrainingRequest::create([
        'user_id'        => $this->citizen->id,
        'status'         => TrainingRequest::STATUS_PAYMENT_PENDING,
        'reference'      => 'TRN26-000001',
        'governorate_id' => $governorate->id,
        'delegation_id'  => $delegation->id,
        'training_type'  => 'first_aid',
        'training_kind'  => TrainingRequest::KIND_NEW,
        'nom_prenom'     => 'Test Citizen',
        'cin'            => '12345678',
        'phone'          => '20000000',
    ]);
});

test('the admin can record an office payment with the fee and receipt number', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $admin->services()->attach($this->service);

    $this->actingAs($admin)
        ->post(route('admin.training.payment', $this->trainingRequest), [
            'fee_amount'     => 240,
            'receipt_number' => 'REC-001',
        ])
        ->assertRedirect(route('admin.training.show', $this->trainingRequest));

    $fresh = $this->trainingRequest->fresh();

    expect($fresh->status)->toBe(TrainingRequest::STATUS_PAYMENT_CONFIRMED)
        ->and($fresh->payment_method)->toBe(TrainingRequest::PAYMENT_METHOD_OFFICE)
        ->and($fresh->fee_amount)->toBe('240.000')
        ->and($fresh->receipt_number)->toBe('REC-001')
        ->and($fresh->isPaid())->toBeTrue();
});

test('the applicant can upload a bank transfer proof and the admin confirms it', function () {
    Storage::fake('local');

    $this->actingAs($this->citizen)
        ->post(route('training.payment.proof', $this->trainingRequest), [
            'payment_proof'     => UploadedFile::fake()->create('recu.pdf', 120, 'application/pdf'),
            'payment_reference' => 'VIR-2026-0001',
        ])
        ->assertRedirect(route('training.show', $this->trainingRequest));

    $fresh = $this->trainingRequest->fresh();

    expect($fresh->payment_method)->toBe(TrainingRequest::PAYMENT_METHOD_BANK_TRANSFER)
        ->and($fresh->payment_proof_uploaded_at)->not->toBeNull()
        ->and($fresh->payment_reference)->toBe('VIR-2026-0001')
        ->and($fresh->hasPaymentProof())->toBeTrue();

    $proof = TrainingDocument::where('training_request_id', $fresh->id)
        ->where('document_key', TrainingRequest::DOC_PAYMENT_PROOF)
        ->firstOrFail();

    Storage::disk('local')->assertExists($proof->file_path);

    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $admin->services()->attach($this->service);

    $this->actingAs($admin)
        ->post(route('admin.training.payment', $fresh))
        ->assertRedirect(route('admin.training.show', $fresh));

    $confirmed = $fresh->fresh();

    expect($confirmed->status)->toBe(TrainingRequest::STATUS_PAYMENT_CONFIRMED)
        ->and($confirmed->isPaid())->toBeTrue()
        ->and($confirmed->payment_method)->toBe(TrainingRequest::PAYMENT_METHOD_BANK_TRANSFER)
        ->and($confirmed->receipt_number)->toBe('VIR-2026-0001')
        ->and((float) $confirmed->fee_amount)->toBe($fresh->computedFee())
        ->and($confirmed->payment_proof_verified_at)->not->toBeNull()
        ->and($confirmed->payment_proof_verified_by)->toBe($admin->id);
});

test('the admin can pass a completed request straight to payment', function () {
    $this->trainingRequest->update(['status' => TrainingRequest::STATUS_COMPLETED]);

    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $admin->services()->attach($this->service);

    $this->actingAs($admin)
        ->post(route('admin.training.approve', $this->trainingRequest))
        ->assertRedirect(route('admin.training.show', $this->trainingRequest));

    $fresh = $this->trainingRequest->fresh();

    expect($fresh->status)->toBe(TrainingRequest::STATUS_PAYMENT_PENDING)
        ->and($fresh->events()->where('type', 'approved')->exists())->toBeTrue();
});

test('the admin can reject a bank transfer proof with a bilingual note', function () {
    Storage::fake('local');

    $this->actingAs($this->citizen)
        ->post(route('training.payment.proof', $this->trainingRequest), [
            'payment_proof'     => UploadedFile::fake()->create('recu.pdf', 120, 'application/pdf'),
            'payment_reference' => 'VIR-2026-0002',
        ])->assertRedirect(route('training.show', $this->trainingRequest));

    $fresh = $this->trainingRequest->fresh();

    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $admin->services()->attach($this->service);

    $this->actingAs($admin)
        ->get(route('admin.training.show', $fresh))
        ->assertOk();

    $this->actingAs($admin)
        ->post(route('admin.training.payment.reject', $fresh), [
            'review_note' => [
                'fr' => 'Le montant ne correspond pas.',
                'ar' => 'المبلغ غير مطابق.',
            ],
        ])->assertRedirect(route('admin.training.show', $fresh));

    $rejected = $fresh->fresh();
    $event    = $rejected->events()->where('type', 'payment_proof_rejected')->firstOrFail();

    expect($rejected->status)->toBe(TrainingRequest::STATUS_PAYMENT_PENDING)
        ->and($rejected->hasPaymentProof())->toBeFalse()
        ->and($rejected->payment_proof_uploaded_at)->toBeNull()
        ->and($event->note)->toBe('Le montant ne correspond pas.')
        ->and($rejected->documents()->where('document_key', TrainingRequest::DOC_PAYMENT_PROOF)->where('status', 'archived')->exists())->toBeTrue();

    $this->actingAs($admin)->get(route('admin.training.show', $rejected))->assertOk();
    $this->actingAs($this->citizen)->get(route('training.show', $rejected))->assertOk();
});
