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
use App\Models\Event;
use App\Models\EventQuestion;
use App\Models\UserRegEvent;
use App\Models\UserRegEventAnswer;
use App\Services\EventRegisteredUsersExportService;

use Auth;
use Session;
use Helper;
use Hash;

class EventController extends Controller
{
    public function __construct()
    {        
        $this->data = array(
            'title'             => 'Event',
            'controller'        => 'EventController',
            'controller_route'  => 'event',
            'primary_key'       => 'id',
        );
    }
    /* list */
        public function list(){
            $data['module']                 = $this->data;
            $title                          = $this->data['title'].' List';
            $page_name                      = 'event.list';
            $data['rows']                   = Event::where('status', '!=', 3)->orderBy('id', 'DESC')->get();
            echo $this->admin_after_login_layout($title,$page_name,$data);
        }
    /* list */
    /* add */
        public function add(Request $request){
            $generalSetting             = GeneralSetting::find('1');
            $data['module']             = $this->data;
            if($request->isMethod('post')){
                $request->validate([
                    'title'                 => 'required|string|max:255',
                    'description'           => 'required|max:500',
                    'venue'                 => 'required',
                    'venue_google_map_link' => 'required',
                    'dress_code'            => 'required',
                    'dining'                => 'required',
                    'check_in'              => 'required',
                    'event_date'            => 'required|date',
                    'event_time'            => 'required|date_format:H:i',
                    'photo'                 => 'required|image|mimes:jpg,jpeg,png|max:' . $generalSetting->photo_size,
                    'video'                 => 'mimes:mp4,mov,avi,wmv|max:' . $generalSetting->video_size,
                ]);

                /** Photo Upload */
                $photoName = time().'_'.$request->photo->getClientOriginalName();
                $request->photo->move(public_path('uploads/event'), $photoName);

                /** video Upload */
                $videoName = '';
                if ($request->hasFile('video')) {
                    $videoName = time().'_'.$request->video->getClientOriginalName();
                    $request->video->move(public_path('uploads/event'), $videoName);
                }

                Event::create([
                    'title'                     => $request->title,
                    'description'               => $request->description,
                    'venue'                     => $request->venue,
                    'venue_google_map_link'     => $request->venue_google_map_link,
                    'dress_code'                => $request->dress_code,
                    'dining'                    => $request->dining,
                    'check_in'                  => $request->check_in,
                    'event_date'                => $request->event_date,
                    'event_time'                => $request->event_time,
                    'seat_capacity'             => $request->seat_capacity,
                    'photo'                     => $photoName,
                    'video'                     => $videoName,
                ]);

                return redirect('admin/'.$this->data['controller_route'] . "/list")->with('success_message', $this->data['title'].' added successfully !!!');
            }
            $data['module']                 = $this->data;
            $title                          = $this->data['title'].' Add';
            $page_name                      = 'event.add-edit';
            $data['row']                    = [];
            $data['eventQuestions']         = [];
            echo $this->admin_after_login_layout($title,$page_name,$data);
        }
    /* add */
    /* edit */
        public function edit(Request $request, $id){
            $data['module']                 = $this->data;
            $id                             = Helper::decoded($id);
            $title                          = $this->data['title'].' Update';
            $page_name                      = 'event.add-edit';
            $data['row']                    = Event::where($this->data['primary_key'], '=', $id)->first();
            $data['eventQuestions']         = EventQuestion::where('event_id', '=', $id)->get();
            $generalSetting                 = GeneralSetting::find('1');

            if($request->isMethod('post')){
                $member = Event::findOrFail($id);

                $request->validate([
                    'title'                 => 'required|string|max:255',
                    'description'           => 'required|max:500',
                    'venue'                 => 'required',
                    'venue_google_map_link' => 'required',
                    'dress_code'            => 'required',
                    'dining'                => 'required',
                    'check_in'              => 'required',
                    'event_date'            => 'required|date',
                    'event_time'            => 'required|date_format:H:i',
                    'photo'                 => 'nullable|image|mimes:jpg,jpeg,png|max:' . $generalSetting->photo_size,
                    'video'                 => 'mimes:mp4,mov,avi,wmv|max:' . $generalSetting->video_size,
                ]);

                /** Photo Update */
                if ($request->hasFile('photo')) {
                    $oldPath = public_path('uploads/event/'.$member->photo);
                    if (File::exists($oldPath)) {
                        File::delete($oldPath);
                    }

                    $photoName = time().'_'.$request->photo->getClientOriginalName();
                    $request->photo->move(public_path('uploads/event'), $photoName);
                    $member->photo = $photoName;
                }

                /** video Update */
                if ($request->hasFile('video')) {
                    $oldPath2 = public_path('uploads/event/'.$member->video);
                    if (File::exists($oldPath2)) {
                        File::delete($oldPath2);
                    }

                    $videoName = time().'_'.$request->video->getClientOriginalName();
                    $request->video->move(public_path('uploads/event'), $videoName);
                    $member->video = $videoName;
                }

                $member->update([
                    'title'                     => $request->title,
                    'description'               => $request->description,
                    'venue'                     => $request->venue,
                    'venue_google_map_link'     => $request->venue_google_map_link,
                    'dress_code'                => $request->dress_code,
                    'dining'                    => $request->dining,
                    'check_in'                  => $request->check_in,
                    'event_date'                => $request->event_date,
                    'event_time'                => $request->event_time,
                    'seat_capacity'             => $request->seat_capacity,
                ]);

                $event_id               = $id;
                $event_question_id      = $request->event_question_id;
                $event_question         = $request->event_question;
                $event_answer_type      = $request->event_answer_type;
                $event_answer_options   = $request->event_answer_options;

                if(!empty($event_question)){
                    for($q=0;$q<count($event_question);$q++){
                        $fields = [
                            'event_id'              => $event_id,
                            'event_question'        => $event_question[$q],
                            'event_answer_type'     => $event_answer_type[$q],
                            'event_answer_options'  => $event_answer_options[$q],
                        ];

                        if($event_question_id[$q] > 0){
                            // edit
                            EventQuestion::where('id', '=', $event_question_id[$q])->update($fields);
                        } else {
                            // add
                            EventQuestion::insert($fields);
                        }
                    }
                }

                return redirect('admin/'.$this->data['controller_route'] . "/list")->with('success_message', $this->data['title'].' updated successfully !!!');
            }
            echo $this->admin_after_login_layout($title,$page_name,$data);
        }
    /* edit */
    /* delete */
        public function delete(Request $request, $id){
            $id                             = Helper::decoded($id);
            $fields = [
                'status'             => 3
            ];
            Event::where($this->data['primary_key'], '=', $id)->update($fields);
            return redirect('admin/'.$this->data['controller_route'] . "/list")->with('success_message', $this->data['title'].' deleted successfully !!!');
        }
    /* delete */
    /* change status */
        public function change_status(Request $request, $id){
            $id                             = Helper::decoded($id);
            $model                          = Event::find($id);
            if ($model->status == 1)
            {
                $model->status  = 0;
                $msg            = 'deactivated';
            } else {
                $model->status  = 1;
                $msg            = 'activated';
            }            
            $model->save();
            return redirect('admin/'.$this->data['controller_route'] . "/list")->with('success_message', $this->data['title'].' '.$msg.' successfully !!!');
        }
    /* change status */
    public function registered_users(Request $request, $id){
            $data['module']                 = $this->data;
            $id                             = Helper::decoded($id);
            $page_name                      = 'event.registered-users';
            $data['event_id']               = $id;
            $data['event']                  = Event::where($this->data['primary_key'], '=', $id)->first();
            $data['eventQuestions']         = EventQuestion::where('event_id', '=', $id)->get();
            $generalSetting                 = GeneralSetting::find('1');
            $title                          = $this->data['title'].' Registered User : ' . (($data['event'])?$data['event']->title:'');

            $data['eventUsers']             = UserRegEvent::select(
                                                    'user_reg_events.*',
                                                    'users.name as user_name',
                                                    'users.email as user_email',
                                                    'users.phone as user_phone',
                                                    'users.photo as user_photo',
                                                )
                                                ->join('users', 'users.id', '=', 'user_reg_events.userid')
                                                ->where('user_reg_events.status', '!=', 3)
                                                ->where('user_reg_events.eventid', '=', $id)
                                                ->orderBy('user_reg_events.id', 'DESC')
                                                ->get();
            
            echo $this->admin_after_login_layout($title,$page_name,$data);
        }

    public function download_registered_data($id)
    {
            $eventId = Helper::decoded($id);
            $event = Event::where($this->data['primary_key'], '=', $eventId)->first();

            if (!$event) {
                return redirect('admin/' . $this->data['controller_route'] . '/list')
                    ->with('error_message', 'Event not found.');
            }

            $eventQuestions = EventQuestion::where('event_id', '=', $eventId)
                                ->orderBy('id', 'ASC')
                                ->get(['id', 'event_question']);
            $attendanceQuestion = $this->findAttendanceQuestion($eventQuestions);

            if (!$attendanceQuestion) {
                return redirect('admin/' . $this->data['controller_route'] . '/registered-users/' . Helper::encoded($eventId))
                    ->with('error_message', 'No supported attendance question was found for this event.');
            }

            $questionIds = $eventQuestions->pluck('id')
                                ->map(function ($questionId) {
                                    return (int) $questionId;
                                })
                                ->filter()
                                ->values()
                                ->all();
            $exportHeaders = array_merge(
                ['Name', 'Email', 'Phone', 'Event Registered On'],
                $eventQuestions->pluck('event_question')->map(function ($question) {
                    return (string) $question;
                })->values()->all()
            );

            $eventRegistrations = UserRegEvent::select(
                                    'userid',
                                    'date',
                                    'time',
                                )
                                ->where('status', '!=', 3)
                                ->where('eventid', '=', $eventId)
                                ->orderBy('id', 'DESC')
                                ->get();

            $userIds = $eventRegistrations->pluck('userid')
                                ->map(function ($userId) {
                                    return (int) $userId;
                                })
                                ->filter()
                                ->unique()
                                ->values()
                                ->all();

            $usersById = collect();
            if (!empty($userIds)) {
                $usersById = User::whereIn('id', $userIds)
                                ->get(['id', 'name', 'email', 'phone'])
                                ->keyBy(function ($user) {
                                    return (string) ((int) $user->id);
                                });
            }

            $answersByUserAndQuestion = collect();
            if (!empty($userIds) && !empty($questionIds)) {
                $answersByUserAndQuestion = UserRegEventAnswer::select('userid', 'event_question_id', 'event_answer')
                                    ->where('eventid', '=', $eventId)
                                    ->whereIn('userid', $userIds)
                                    ->whereIn('event_question_id', $questionIds)
                                    ->get()
                                    ->keyBy(function ($answer) {
                                        return ((int) $answer->userid) . '_' . ((int) $answer->event_question_id);
                                    });
            }

            $exportRows = [];
            foreach ($eventRegistrations as $row) {
                $userId = (string) ((int) $row->userid);
                $attendanceAnswerKey = $userId . '_' . ((int) $attendanceQuestion->id);
                $attendanceAnswer = (string) (($answersByUserAndQuestion[$attendanceAnswerKey]->event_answer ?? ''));

                if (strcasecmp(trim($attendanceAnswer), 'YES') !== 0) {
                    continue;
                }

                $user = $usersById[$userId] ?? null;
                if (!$user) {
                    continue;
                }

                $registeredOn = '';
                if (!empty($row->date)) {
                    $registeredOn = date('d-m-Y', strtotime($row->date));
                }
                if (!empty($row->time)) {
                    $registeredOn .= (($registeredOn != '') ? ' ' : '') . date('h:i a', strtotime($row->time));
                }

                $exportRow = [
                    (string) ($user->name ?? ''),
                    (string) ($user->email ?? ''),
                    (string) ($user->phone ?? ''),
                    $registeredOn,
                ];

                foreach ($eventQuestions as $eventQuestion) {
                    $answerKey = $userId . '_' . ((int) $eventQuestion->id);
                    $exportRow[] = (string) (($answersByUserAndQuestion[$answerKey]->event_answer ?? ''));
                }

                $exportRows[] = $exportRow;
            }

            return app(EventRegisteredUsersExportService::class)->download($event->title ?? 'event', $exportRows, $exportHeaders);
    }

    private function findAttendanceQuestion($eventQuestions)
    {
            $retreatQuestion = null;
            foreach ($eventQuestions as $question) {
                $normalizedQuestion = $this->normalizeText($question->event_question);
                if ($normalizedQuestion === 'will you be attending the event') {
                    return $question;
                }
                if ($normalizedQuestion === 'will you be attending the retreat') {
                    $retreatQuestion ??= $question;
                }
            }

            return $retreatQuestion;
    }

    private function normalizeText($value)
    {
            $value = strtolower(trim((string) $value));
            $value = preg_replace('/[^\pL\pN]+/u', ' ', $value) ?? '';
            $value = preg_replace('/\s+/u', ' ', $value) ?? '';

            return trim($value);
    }
}
