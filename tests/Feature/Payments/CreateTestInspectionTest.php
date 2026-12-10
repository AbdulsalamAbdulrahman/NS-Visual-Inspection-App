<?php

declare(strict_types=1);

use App\Enums\InspectionStatus;
use App\Models\Inspection;
use App\Models\ServiceArea;
use App\Models\User;
use App\Support\InspectionChecklist;
use Illuminate\Support\Facades\Storage;

test('a ready-to-pay test report is created for an inspector', function () {
    Storage::fake('local');
    ServiceArea::factory()->create();
    $inspector = User::factory()->contractor()->create();

    $this->artisan('app:test-inspection', ['email' => $inspector->email])->assertSuccessful();

    $inspection = Inspection::query()->sole();
    expect($inspection->contractor_id)->toBe($inspector->id)
        ->and($inspection->status)->toBe(InspectionStatus::Draft)
        ->and(InspectionChecklist::missing($inspection))->toBe([]);
    Storage::disk('local')->assertExists($inspection->signature_path);
});

test('it refuses an email that is not an inspector', function () {
    $this->artisan('app:test-inspection', ['email' => User::factory()->admin()->create()->email])->assertFailed();

    expect(Inspection::query()->count())->toBe(0);
});
