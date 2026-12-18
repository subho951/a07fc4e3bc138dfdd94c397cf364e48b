<?php

namespace Tests\Feature;

use App\Models\{GeneralSetting, UserRegEvent};
use App\Services\AttendancePoints;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AttendancePointsTest extends TestCase
{
    private AttendancePoints $service;
    private GeneralSetting $settings;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('Requires MySQL or MariaDB temporary tables.');
        }
        $prefix = 'test_' . bin2hex(random_bytes(6)) . '_';
        DB::connection()->setTablePrefix($prefix);
        foreach ([
            'users' => 'name varchar(40), core_id int, points int default 0',
            'cores' => 'points int default 0, deleted_at datetime null',
            'events' => 'title varchar(40), event_date date, status int, deleted_at datetime null',
            'user_reg_events' => 'userid int, eventid int, status int default 0, entry_timestamp datetime',
            'user_points' => 'member_id int, event_id int, credited_points int, note text, award_key varchar(80) unique, deleted_at datetime null',
            'core_points' => 'core_id int, meeting_id int default 0, member_id int, event_id int, credited_points int, note text, award_key varchar(80) unique, deleted_at datetime null',
        ] as $table => $columns) {
            DB::statement("CREATE TEMPORARY TABLE $prefix$table (id int auto_increment primary key, updated_at datetime, $columns) ENGINE=InnoDB");
        }
        DB::table('users')->insert(['id' => 1, 'name' => 'Test', 'core_id' => 1]);
        DB::table('cores')->insert([['id' => 1], ['id' => 2]]);
        foreach (range(1, 8) as $id) {
            DB::table('events')->insert(['id' => $id, 'status' => $id == 2 ? 0 : 1, 'event_date' => '2026-01-01']);
            DB::table('user_reg_events')->insert(['userid' => 1, 'eventid' => $id]);
        }
        $this->settings = (new GeneralSetting)->forceFill([
            'individual_attn_point' => 10, 'individual_backtoback_attn_count' => 3,
            'individual_backtoback_attn_point' => 5, 'core_backtoback_attn_point' => 7,
        ]);
        $this->service = new AttendancePoints;
    }

    private function attend(int $id): ?int
    {
        return $this->service->checkIn(UserRegEvent::findOrFail($id), [], $this->settings);
    }

    public function test_repeated_streaks_and_retries(): void
    {
        foreach ([1,3,4,5,6,7] as $id) {
            $this->attend($id);
        }
        $this->assertNull($this->attend(7));
        $this->service->backfill(1, $this->settings);
        $this->assertEquals(70, DB::table('users')->value('points'));
        $this->assertEquals(74, DB::table('cores')->sum('points'));
    }

    public function test_gap_and_historical_core(): void
    {
        $this->settings->core_backtoback_attn_point = 0;
        foreach ([1,3,5,6,7] as $id) {
            $this->attend($id);
        }
        DB::table('users')->update(['core_id' => 2]);
        $this->settings->core_backtoback_attn_point = 7;
        $this->service->backfill(1, $this->settings);
        $this->assertEquals(55, DB::table('users')->value('points'));
        $this->assertEquals(57, DB::table('cores')->where('id', 1)->value('points'));
        $this->assertEquals(0, DB::table('cores')->where('id', 2)->value('points'));
    }

    public function test_legacy_combined_bonus_and_no_historical_core(): void
    {
        DB::table('user_reg_events')->whereIn('eventid', [1,3,4])->update(['status' => 1]);
        DB::table('user_points')->insert(['member_id' => 1, 'event_id' => 4, 'credited_points' => 15,
            'note' => '15 points credited for event attended with back to back attendance bonus']);
        $this->service->backfill(1, $this->settings);
        $this->assertEquals(1, DB::table('user_points')->count());
        $this->assertEquals(0, DB::table('core_points')->count());
    }

    public function test_no_core_and_later_membership(): void
    {
        DB::table('users')->update(['core_id' => 0]);
        foreach ([1,3,4] as $id) {
            $this->assertSame(0, $this->attend($id));
        }
        DB::table('users')->update(['core_id' => 2]);
        $this->service->backfill(1, $this->settings);
        $this->assertEquals(35, DB::table('users')->value('points'));
        $this->assertEquals(0, DB::table('core_points')->count());
    }

    public function test_cron_only_pays_each_milestone_once(): void
    {
        DB::table('user_reg_events')->whereIn('eventid', [1,3,5,6,7])->update(['status' => 1]);
        DB::table('core_points')->insert(['core_id' => 2, 'member_id' => 1, 'event_id' => 7,
            'note' => '10 points credited for event attended of Test']);
        $this->service->backfill(1, $this->settings);
        $this->service->backfill(1, $this->settings);
        $this->assertEquals([7], DB::table('user_points')->pluck('event_id')->all());
        $this->assertEquals(5, DB::table('users')->value('points'));
        $this->assertEquals(7, DB::table('cores')->where('id', 2)->value('points'));
    }

    public function test_duplicate_core_key_rolls_back_checkin(): void
    {
        DB::table('core_points')->insert(['award_key' => 'attendance:1:1']);
        try {
            $this->attend(1);
            $this->fail('Duplicate key accepted');
        } catch (QueryException $e) {
            $this->assertEquals(1062, $e->errorInfo[1]);
        }
        $this->assertEquals(0, DB::table('users')->value('points'));
        $this->assertEquals(0, DB::table('user_points')->count());
        $this->assertEquals(0, UserRegEvent::find(1)->status);
    }
}
