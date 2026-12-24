<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use App\Events\ApprovalSaved;

class Approval extends Model
{
	protected $fillable = ['approved_by_role', 'approved_by', 'approval_status', 'comments', 'checklist_values', 'assigned_user_ids'];

	protected $casts = [
		'checklist_values' => 'array',
		'assigned_user_ids' => 'array',
	];

	public function isUserAssigned(?User $user): bool
	{
		$assignedIds = array_values(array_unique(array_filter(array_map('intval', (array) ($this->assigned_user_ids ?? [])))));
		if (empty($assignedIds)) {
			return true;
		}

		if (!$user) {
			return false;
		}

		return in_array((int) $user->id, $assignedIds, true);
	}

    protected $dispatchesEvents = [
        'saved' => ApprovalSaved::class,
    ];

	public function approvable(){
		return $this->morphTo();
	}

	public function approver(){
		return $this->belongsTo('App\User', 'approved_by', 'id');
	}

	public function approver_role(){
		return $this->belongsTo('App\Role', 'approved_by_role', 'id');
	}
}
