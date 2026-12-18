<?php

namespace App\Services;

use App\Models\{Core, CorePoint, Event, GeneralSetting, User, UserPoint, UserRegEvent};
use Illuminate\Support\Facades\DB;

class AttendancePoints
{
    public function checkIn($registration, array $location, GeneralSetting $settings): ?int
    {
        return DB::transaction(function () use ($registration, $location, $settings) {
            // Both writers lock the member before reading attendance or the ledger.
            $member = User::lockForUpdate()->findOrFail($registration->userid);
            $row = UserRegEvent::lockForUpdate()->findOrFail($registration->id);
            abort_unless($row->userid == $member->id && $row->eventid == $registration->eventid, 409);
            $event = Event::where('status', 1)->sharedLock()->findOrFail($row->eventid);
            $key = "attendance:$member->id:$event->id";
            $pair = ['member_id' => $member->id, 'event_id' => $event->id];
            $baseCredit = fn ($query) => $query->where('award_key', $key)
                ->orWhere('note', 'like', '%points credited for event attended%');
            if ($row->status == 1 || $this->attended($member->id)->where('eventid', $event->id)->exists()
                || UserPoint::where($pair)->where($baseCredit)->exists()
                || CorePoint::where($pair)->where($baseCredit)->exists()) {
                return null;
            }
            abort_unless($row->status == 0 && !$row->is_regret, 409);
            $row->fill($location);
            $row->status = 1;
            $row->entry_timestamp = now();
            $row->saveOrFail();

            $base = (int) $settings->individual_attn_point;
            UserPoint::insert([
                'member_id' => $member->id, 'event_id' => $event->id, 'award_key' => $key,
                'credited_points' => $base, 'note' => "$base points credited for event attended",
            ]);
            $member->increment('points', $base);
            $core = $member->core_id ? Core::lockForUpdate()->find($member->core_id) : null;
            if ($core) {
                $this->creditCore($core, $member, $event, $base, 'event attended', $key);
            }

            foreach ($this->milestones($member->id, (int) $settings->individual_backtoback_attn_count) as $milestone) {
                if ($milestone->id == $event->id) {
                    $this->bonus($member, $event, $settings);
                }
            }
            return (int) ($core?->id ?? 0);
        }, 3);
    }

    private function attended($memberId)
    {
        return UserRegEvent::where('userid', $memberId)->where('status', 1);
    }

    public function milestones($memberId, int $interval): array
    {
        if ($interval < 1) {
            return [];
        }
        $attended = array_flip($this->attended($memberId)->pluck('eventid')->all());
        $events = Event::where('status', 1)->orderBy('event_date')->orderBy('id')->get(['id', 'title']);
        $streak = 0;
        $result = [];
        foreach ($events as $event) {
            $streak = isset($attended[$event->id]) ? $streak + 1 : 0;
            if ($streak && $streak % $interval === 0) {
                $result[] = $event;
            }
        }
        return $result;
    }

    public function backfill($memberId, GeneralSetting $settings): array
    {
        return DB::transaction(function () use ($memberId, $settings) {
            $member = User::lockForUpdate()->find($memberId);
            $results = [];
            if ($member) {
                foreach ($this->milestones($memberId, (int) $settings->individual_backtoback_attn_count) as $event) {
                    $results[] = $this->bonus($member, $event, $settings);
                }
            }
            return $results;
        }, 3);
    }

    private function bonus($member, $event, $settings): array
    {
        $key = "bonus:$member->id:$event->id";
        $points = (int) $settings->individual_backtoback_attn_point;
        $corePoints = (int) $settings->core_backtoback_attn_point;
        $pair = ['member_id' => $member->id, 'event_id' => $event->id];
        // Legacy check-ins included the bonus in the attendance row.
        $memberPaid = UserPoint::where($pair)->where(fn ($query) => $query->where('award_key', $key)
            ->orWhere('note', 'like', '%back to back attendance bonus%'))->exists();
        if ($points > 0 && !$memberPaid) {
            UserPoint::insert($pair + [
                'award_key' => $key, 'credited_points' => $points,
                'note' => "$points points credited for back to back attendance bonus",
            ]);
            $member->increment('points', $points);
        } else {
            $points = 0;
        }

        $history = CorePoint::where($pair)->where('meeting_id', 0)->get();
        $cores = $history->filter(fn ($row) => $row->award_key === "attendance:$member->id:$event->id"
            || str_contains(strtolower($row->note), 'points credited for event attended'))
            ->pluck('core_id')->unique();
        $paid = $history->contains(fn ($row) => $row->award_key === $key
            || str_contains(strtolower($row->note), 'back to back attendance bonus'));
        if (!$paid && $corePoints > 0 && $cores->count() === 1 && ($core = Core::lockForUpdate()->find($cores->first()))) {
            $this->creditCore($core, $member, $event, $corePoints, 'member back to back attendance bonus', $key);
        } else {
            $corePoints = 0;
        }
        return $pair + ['event_title' => $event->title, 'credited_points' => $points, 'core_bonus_points_credited' => $corePoints];
    }

    private function creditCore($core, $member, $event, int $points, string $reason, string $key): void
    {
        CorePoint::insert([
            'core_id' => $core->id, 'member_id' => $member->id, 'event_id' => $event->id,
            'meeting_id' => 0, 'award_key' => $key, 'credited_points' => $points,
            'note' => "$points points credited for $reason of $member->name",
        ]);
        Core::whereKey($core->id)->update(['points' => DB::raw("COALESCE(points, 0) + $points")]);
    }
}
