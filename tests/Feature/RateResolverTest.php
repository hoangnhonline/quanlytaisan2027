<?php

namespace Tests\Feature;

use App\Enums\CommissionKind;
use App\Enums\Role;
use App\Exceptions\MissingRateException;
use App\Models\CommissionRule;
use App\Models\Property;
use App\Models\User;
use App\Services\RateResolver;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class RateResolverTest extends TestCase
{
    use RefreshDatabase;

    private Property $property;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->role(Role::GiamDoc)->create());
        $this->property = Property::factory()->create();
    }

    private function rule(string $target, ?float $percent, string $from, CommissionKind $kind = CommissionKind::ChoThue): CommissionRule
    {
        return CommissionRule::create([
            $target.'_id' => $target === 'owner' ? $this->property->owner_id : $this->property->id,
            'kind' => $kind, 'percent' => $percent, 'effective_from' => $from, 'created_by' => auth()->id(),
        ]);
    }

    private function rate(string $date): ?string
    {
        return app(RateResolver::class)->find($this->property->fresh(), CommissionKind::ChoThue, now()->parse($date));
    }

    public function test_property_rate_wins_then_falls_back_to_owner(): void
    {
        $this->rule('owner', 10, '2027-01-01');
        $this->assertSame('10.00', $this->rate('2027-01-01'));

        $this->rule('property', 7.5, '2027-02-01');
        $this->assertSame('10.00', $this->rate('2027-01-31'));
        $this->assertSame('7.50', $this->rate('2027-02-01'));

        $this->rule('property', null, '2027-03-01');
        $this->assertSame('10.00', $this->rate('2027-03-01'));
    }

    public function test_zero_percent_is_a_real_rate(): void
    {
        $this->rule('owner', 10, '2027-01-01');
        $this->rule('property', 0, '2027-01-01');

        $this->assertSame('0.00', $this->rate('2027-01-01'));
    }

    public function test_later_entry_wins_on_the_same_day_and_kinds_are_separate(): void
    {
        $this->rule('owner', 10, '2027-01-01');
        $this->rule('owner', 12, '2027-01-01');
        $this->rule('owner', 5, '2027-01-02', CommissionKind::SuaChua);

        $this->assertSame('12.00', $this->rate('2027-01-05'));
    }

    public function test_missing_rate_stops_instead_of_guessing(): void
    {
        $this->rule('owner', 10, '2027-01-01');
        $this->assertNull($this->rate('2026-12-31'));

        $this->expectException(MissingRateException::class);
        app(RateResolver::class)->get($this->property->fresh(), CommissionKind::Ban, now()->parse('2027-01-01'));
    }

    public function test_history_cannot_be_rewritten(): void
    {
        $rule = $this->rule('owner', 10, '2027-01-01');

        $this->expectException(LogicException::class);
        $rule->update(['percent' => 20]);
    }

    public function test_database_rejects_invalid_rules(): void
    {
        $base = ['kind' => 'cho_thue', 'effective_from' => '2027-01-01', 'created_by' => auth()->id()];
        $invalid = [
            ['owner_id' => $this->property->owner_id, 'property_id' => $this->property->id, 'percent' => 5],
            ['percent' => 5],
            ['owner_id' => $this->property->owner_id, 'percent' => null],
            ['owner_id' => $this->property->owner_id, 'percent' => 100.01],
            ['owner_id' => $this->property->owner_id, 'percent' => -1],
        ];

        foreach ($invalid as $row) {
            try {
                CommissionRule::query()->insert([...$base, ...$row]);
                $this->fail('Đã nhận tỷ lệ sai: '.json_encode($row));
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
