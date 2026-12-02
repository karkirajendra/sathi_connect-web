<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Enums\Activity\ActivityStatus;
use App\Enums\Activity\ExperienceLevel;
use App\Enums\Activity\JoinRequestStatus;
use App\Enums\Activity\MemberRole;
use App\Enums\Activity\MemberStatus;
use App\Enums\Catalog\CategoryKind;
use App\Enums\Chat\ConversationKind;
use App\Enums\Expense\ExpenseStatus;
use App\Enums\Expense\SettlementStatus;
use App\Enums\Matching\MatchingMode;
use App\Enums\Ride\ReservationStatus;
use App\Enums\Ride\VehicleType;
use App\Enums\Safety\ModerationActionType;
use App\Enums\Safety\ReportReason;
use App\Enums\Safety\ReportStatus;
use App\Enums\Safety\ReviewStatus;
use App\Enums\Social\ConnectionStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Migrations hold literal value lists (frozen history); PHP enums drive the
 * application. This test fails if the two ever drift apart.
 */
final class EnumSchemaParityTest extends TestCase
{
    use RefreshDatabase;

    /** @return iterable<string, array{0: string, 1: class-string<\BackedEnum>}> */
    public static function constraints(): iterable
    {
        yield 'category kind' => ['activity_categories_kind_chk', CategoryKind::class];
        yield 'profile experience' => ['profiles_experience_chk', ExperienceLevel::class];
        yield 'activity experience' => ['activities_experience_chk', ExperienceLevel::class];
        yield 'matching mode' => ['matching_settings_mode_chk', MatchingMode::class];
        yield 'activity status' => ['activities_status_chk', ActivityStatus::class];
        yield 'join request status' => ['join_requests_status_chk', JoinRequestStatus::class];
        yield 'member role' => ['activity_members_role_chk', MemberRole::class];
        yield 'member status' => ['activity_members_status_chk', MemberStatus::class];
        yield 'vehicle type' => ['rides_vehicle_type_chk', VehicleType::class];
        yield 'reservation status' => ['ride_reservations_status_chk', ReservationStatus::class];
        yield 'connection status' => ['connections_status_chk', ConnectionStatus::class];
        yield 'conversation kind' => ['conversations_kind_chk', ConversationKind::class];
        yield 'report status' => ['reports_status_chk', ReportStatus::class];
        yield 'report reason' => ['reports_reason_chk', ReportReason::class];
        yield 'review status' => ['reviews_status_chk', ReviewStatus::class];
        yield 'moderation action' => ['moderation_actions_action_chk', ModerationActionType::class];
        yield 'expense status' => ['expenses_status_chk', ExpenseStatus::class];
        yield 'settlement status' => ['settlements_status_chk', SettlementStatus::class];
    }

    /** @param  class-string<\BackedEnum>  $enum */
    #[DataProvider('constraints')]
    public function test_check_constraint_matches_enum(string $constraint, string $enum): void
    {
        $clause = DB::table('information_schema.CHECK_CONSTRAINTS')
            ->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())
            ->where('CONSTRAINT_NAME', $constraint)
            ->value('CHECK_CLAUSE');

        $this->assertNotNull($clause, "Missing CHECK constraint {$constraint}");

        // MySQL renders literals as _utf8mb4\\'value\\' — unescape before parsing.
        preg_match_all("/'([^']*)'/", str_replace("\\'", "'", (string) $clause), $matches);
        $dbValues = $matches[1];
        sort($dbValues);

        $enumValues = array_map(static fn (\BackedEnum $c): string => (string) $c->value, $enum::cases());
        sort($enumValues);

        $this->assertSame($enumValues, $dbValues);
    }
}
