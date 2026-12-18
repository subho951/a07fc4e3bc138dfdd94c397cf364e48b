<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Carbon\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\File;
use App\Models\GeneralSetting;
use App\Models\User;
use App\Models\Core;
use App\Models\CoreMember;
use App\Services\PointsWorkbook;
use Illuminate\Support\Facades\DB;

use Auth;
use Session;
use Helper;
use Hash;

class LeaderboardController extends Controller
{
    public function __construct()
    {        
        $this->data = array(
            'title'             => 'Leader Board',
            'controller'        => 'LeaderboardController',
            'controller_route'  => 'leader-board',
            'primary_key'       => 'id',
        );
    }
    public function downloadPoints(PointsWorkbook $workbook)
    {
        $now = now();
        [$members, $cores] = DB::transaction(function () {
            $cores = Core::where('status', '!=', 3)->orderByDesc('points')->orderBy('name')
                ->get(['id', 'name', 'status', 'points']);
            $members = User::where('type', 1)->where('status', '!=', 3)->orderByDesc('points')->orderBy('name')
                ->get(['id', 'name', 'core_id', 'status', 'points']);

            return [$members, $cores];
        });

        $names = $cores->pluck('name', 'id');
        $path = $workbook->create($now->format('d M Y, H:i:s T'), [
            'Members' => $members->map(fn ($member) => [
                (int) $member->id, (string) $member->name,
                $member->core_id ? ($names[$member->core_id] ?? 'Unavailable') : 'No core',
                $member->status == 1 ? 'Active' : 'Inactive', (int) $member->points,
            ]),
            'Cores' => $cores->map(fn ($core) => [
                (int) $core->id, (string) $core->name,
                $core->status == 1 ? 'Active' : 'Inactive', (int) $core->points,
            ]),
        ]);

        return response()->download($path, 'points-report-'.$now->format('Y-m-d').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ])->deleteFileAfterSend(true);
    }

    /* core */
        public function core(){
            $data['module']                 = $this->data;
            $title                          = 'Core ' . $this->data['title'].' List';
            $page_name                      = 'leader-board.core';
            $data['core_points']            = Core::select('name', 'points')->where('status', '=', 1)->orderBy('points', 'DESC')->get();
            echo $this->admin_after_login_layout($title,$page_name,$data);
        }
    /* core */
    /* core */
        public function member(){
            $data['module']                 = $this->data;
            $title                          = 'Member ' . $this->data['title'].' List';
            $page_name                      = 'leader-board.member';
            $data['member_points']          = User::select('name', 'points')->where('status', '=', 1)->orderBy('points', 'DESC')->limit(20)->get();
            echo $this->admin_after_login_layout($title,$page_name,$data);
        }
    /* core */
}
