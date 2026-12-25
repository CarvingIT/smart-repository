<?php

namespace Tests\Unit;

use App\Approval;
use App\User;
use PHPUnit\Framework\TestCase;

class ApprovalAssignmentTest extends TestCase
{
    public function testEmptyAssignedUsersAllowsAnyUserInRole(): void
    {
        $approval = new Approval(['approved_by_role' => 5]);
        $user = new User();
        $user->id = 42;

        $this->assertTrue($approval->isUserAssigned($user));
    }

    public function testSpecificAssignedUsersRestrictsToSelectedUsers(): void
    {
        $approval = new Approval([
            'approved_by_role' => 5,
            'assigned_user_ids' => [10, 20],
        ]);

        $assignedUser = new User();
        $assignedUser->id = 20;

        $unassignedUser = new User();
        $unassignedUser->id = 30;

        $this->assertTrue($approval->isUserAssigned($assignedUser));
        $this->assertFalse($approval->isUserAssigned($unassignedUser));
        $this->assertFalse($approval->isUserAssigned(null));
    }
}
