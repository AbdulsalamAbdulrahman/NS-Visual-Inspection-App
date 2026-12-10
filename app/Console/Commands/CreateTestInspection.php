<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\AttachmentType;
use App\Enums\BuildingType;
use App\Enums\CableColour;
use App\Enums\CableInsulation;
use App\Enums\CircuitCondition;
use App\Enums\CircuitDescription;
use App\Enums\ConductorType;
use App\Enums\ConnectionType;
use App\Enums\EarthingSystemType;
use App\Enums\FuseType;
use App\Enums\InspectionStatus;
use App\Enums\PropertyPurpose;
use App\Enums\ProtectionType;
use App\Enums\VoltageLevel;
use App\Enums\WiringMethod;
use App\Models\Inspection;
use App\Models\ServiceArea;
use App\Models\User;
use App\Support\InspectionChecklist;
use App\Support\InspectionFee;
use App\Support\Money;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * For a live payment test: a complete draft report, ready to pay, for an
 * existing inspector. Placeholder photos and signature; the owner is marked
 * as a test. Doesn't need Faker, so it runs on the production server.
 */
class CreateTestInspection extends Command
{
    /**
     * @var string
     */
    protected $signature = 'app:test-inspection {email : The inspector\'s email} {--building=single_room : Building type (single_room is the cheapest)}';

    /**
     * @var string
     */
    protected $description = 'Create a ready-to-pay test report for an inspector (for a live payment test)';

    private const PHOTO = '/9j/4AAQSkZJRgABAQEAYABgAAD//gA7Q1JFQVRPUjogZ2QtanBlZyB2MS4wICh1c2luZyBJSkcgSlBFRyB2NjIpLCBxdWFsaXR5ID0gNjAK/9sAQwANCQoLCggNCwoLDg4NDxMgFRMSEhMnHB4XIC4pMTAuKS0sMzpKPjM2RjcsLUBXQUZMTlJTUjI+WmFaUGBKUVJP/9sAQwEODg4TERMmFRUmTzUtNU9PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09P/8AAEQgACAAIAwEiAAIRAQMRAf/EAB8AAAEFAQEBAQEBAAAAAAAAAAABAgMEBQYHCAkKC//EALUQAAIBAwMCBAMFBQQEAAABfQECAwAEEQUSITFBBhNRYQcicRQygZGhCCNCscEVUtHwJDNicoIJChYXGBkaJSYnKCkqNDU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6g4SFhoeIiYqSk5SVlpeYmZqio6Slpqeoqaqys7S1tre4ubrCw8TFxsfIycrS09TV1tfY2drh4uPk5ebn6Onq8fLz9PX29/j5+v/EAB8BAAMBAQEBAQEBAQEAAAAAAAABAgMEBQYHCAkKC//EALURAAIBAgQEAwQHBQQEAAECdwABAgMRBAUhMQYSQVEHYXETIjKBCBRCkaGxwQkjM1LwFWJy0QoWJDThJfEXGBkaJicoKSo1Njc4OTpDREVGR0hJSlNUVVZXWFlaY2RlZmdoaWpzdHV2d3h5eoKDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uLj5OXm5+jp6vLz9PX29/j5+v/aAAwDAQACEQMRAD8A6yiiigD/2Q==';

    private const SIGNATURE = 'iVBORw0KGgoAAAANSUhEUgAAAAgAAAAICAIAAABLbSncAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAFUlEQVQImWP8//8/AzbAhFV00EoAAFbUAw00q2Z5AAAAAElFTkSuQmCC';

    public function handle(): int
    {
        $inspector = User::query()->where('email', Str::lower((string) $this->argument('email')))->first();

        if ($inspector === null || ! $inspector->isContractor()) {
            $this->error('No inspector with that email.');

            return self::FAILURE;
        }

        $building = BuildingType::tryFrom((string) $this->option('building'));

        if ($building === null) {
            $this->error('Unknown building type. Use one of: '.collect(BuildingType::cases())->pluck('value')->join(', '));

            return self::FAILURE;
        }

        $area = ServiceArea::query()->orderBy('id')->first();

        if ($area === null) {
            $this->error('No service areas yet.');

            return self::FAILURE;
        }

        $inspection = Inspection::query()->create([
            'contractor_id' => $inspector->id,
            'service_area_id' => $area->id,
            'status' => InspectionStatus::Draft,
            'inspection_date' => today(),
            'current_step' => 9,
            'form74_no' => 'TEST/'.now()->format('YmdHis'),
            'owner_name' => 'TEST: live payment check',
            'property_address' => 'Test address, Kaduna',
            'purpose' => PropertyPurpose::Residential,
            'building_type' => $building,
            'connection_type' => ConnectionType::SinglePhase,
            'voltage_level' => VoltageLevel::V240,
            'gps_lat' => 10.5221700,
            'gps_lng' => 7.4383100,
            'gps_accuracy_m' => 6,
            'gps_captured_at' => now(),
            'earth_electrode_ft' => 8,
            'earth_conductor_mm2' => 16,
            'earth_resistance_ohm' => 1.8,
            'earth_pit' => true,
            'cb_available' => true,
            'cb_make' => 'Schneider',
            'cb_rated_a' => 63,
            'cb_standard' => true,
            'poles' => 2,
            'fuse_available' => true,
            'fuse_rated_a' => 100,
            'fuse_type' => FuseType::Porcelain,
            'fuse_standard' => true,
            'fuse_poles' => 2,
            'db_seen' => true,
            'db_standard' => true,
            'db_mccb_count' => 4,
            'db_make' => 'Hager',
            'changeover_seen' => false,
            'main_switch_standard' => true,
            'main_switch_rated_a' => 63,
            'main_switch_poles' => 2,
            'main_switch_phase' => ConnectionType::SinglePhase,
            'db_main_breaker_seen' => true,
            'db_main_breaker_rated_a' => 63,
            'db_main_breaker_poles' => 2,
            'db_main_breaker_standard' => true,
            'cb_type_standard' => true,
            'secondary_rated_a' => 40,
            'secondary_type' => ProtectionType::Rcd,
            'secondary_standard' => true,
            'socket_outlets_standard' => true,
            'earthing_system_type' => EarthingSystemType::Tt,
            'db_count' => 1,
            'sub_circuit_count' => 4,
            'main_cable_mm2' => 16,
            'conductor_type' => ConductorType::Copper,
            'wiring_method' => WiringMethod::Conduit,
            'cable_insulation' => CableInsulation::Pvc->value,
            'declaration_accepted_at' => now(),
        ]);

        $disk = Storage::disk('local');
        $signature = $inspection->storageDirectory().'/signature-test.png';
        $disk->put($signature, (string) base64_decode(self::SIGNATURE));
        $inspection->update(['signature_path' => $signature]);

        $inspection->circuits()->create([
            'uuid' => (string) Str::uuid(),
            'position' => 1,
            'description' => CircuitDescription::Lighting,
            'rating_a' => 10,
            'conductor_mm2' => 1.5,
            'earth_conductor_mm2' => 1.5,
            'live_colour' => CableColour::Red,
            'neutral_colour' => CableColour::Black,
            'earth_colour' => CableColour::GreenYellow,
            'condition' => CircuitCondition::Satisfactory,
        ]);

        $photo = (string) base64_decode(self::PHOTO);

        foreach ([AttachmentType::Layout, AttachmentType::FrontView, AttachmentType::Photo] as $type) {
            $path = "{$inspection->storageDirectory()}/{$type->value}-test.jpg";
            $disk->put($path, $photo);
            $inspection->attachments()->create([
                'type' => $type,
                'path' => $path,
                'original_name' => "{$type->value}.jpg",
                'mime' => 'image/jpeg',
                'size_bytes' => strlen($photo),
            ]);
        }

        $inspection = $inspection->fresh() ?? $inspection;
        $missing = InspectionChecklist::missing($inspection);

        if ($missing !== []) {
            $this->warn('Created, but not ready to pay: '.collect($missing)->pluck('label')->join(', '));

            return self::FAILURE;
        }

        $fee = InspectionFee::quote($inspection);
        $this->info("Test report created for {$inspector->name}: {$building->label()}, {$area->name}.");
        $this->line('Pay: '.route('inspections.pay', $inspection));

        if ($fee !== null) {
            $this->line('Amount: '.Money::format($fee['payableKobo']).' (fee '.Money::format($fee['totalKobo']).' + charge '.Money::format($fee['chargeKobo']).')');
        }

        return self::SUCCESS;
    }
}
