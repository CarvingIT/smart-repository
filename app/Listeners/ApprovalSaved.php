<?php

namespace App\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use App\Notifications\ApprovalSaved as ApprovalSavedNotification;
use App\Document;
use App\Services\UserAlertService;
use App\User;

class ApprovalSaved
{
    /**
     * Create the event listener.
     *
     * @return void
     */
    public function __construct()
    {
        //
    }

    /**
     * Handle the event.
     *
     * @param  object  $event
     * @return void
     */
    public function handle($event)
    {
        // for now, send only if approvable is App\Document
        $approvable = $event->approval->approvable;
        if($approvable instanceof Document){
            $assignedIds = array_values(array_unique(array_filter(array_map('intval', (array) ($event->approval->assigned_user_ids ?? [])))));

            if (!empty($assignedIds)) {
                $notifiable = User::whereIn('id', $assignedIds)->whereNull('deleted_at')->get();
            } else {
                $notifiable = $event->approval->approver_role;
            }

		    try{
		    	Notification::send($notifiable, new ApprovalSavedNotification($event->approval));
		    }
		    catch(\Exception $e){
		    	Log::error($e->getMessage());
		    }

            if (is_null($event->approval->approval_status) && !empty($event->approval->approved_by_role)) {
                try {
                    $alertService = new UserAlertService();
                    $alertTitle = 'Approval required';
                    $alertMessage = 'Document "'.$approvable->title.'" is awaiting your approval.';
                    $alertUrl = '/document/'.$approvable->id.'/approval';
                    $alertContext = [
                        'type' => 'approval',
                        'approvable_type' => 'document',
                        'approvable_id' => $approvable->id,
                    ];

                    if (!empty($assignedIds)) {
                        $alertService->createForUsers($assignedIds, $alertTitle, $alertMessage, $alertUrl, $alertContext);
                    } else {
                        $alertService->createForRole(
                            (int) $event->approval->approved_by_role,
                            $alertTitle,
                            $alertMessage,
                            $alertUrl,
                            $alertContext
                        );
                    }
                }
                catch(\Exception $e){
                    Log::warning('Unable to create approval alert: '.$e->getMessage());
                }
            }
        }
        else{
		   	Log::debug(get_class($approvable));
        }
    }
}
