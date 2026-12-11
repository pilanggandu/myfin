<?php

namespace App\Policies;

use App\Models\Reminder;
use App\Models\User;

class ReminderPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Reminder $reminder): bool
    {
        return $this->ownsInActiveSpace($user, $reminder);
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return true;
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Reminder $reminder): bool
    {
        return $this->ownsInActiveSpace($user, $reminder);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Reminder $reminder): bool
    {
        return $this->ownsInActiveSpace($user, $reminder);
    }

    protected function ownsInActiveSpace(User $user, Reminder $reminder): bool
    {
        $activeSpace = app()->bound('currentSpace') ? app('currentSpace') : null;
        if ($activeSpace && (int) $reminder->space_id !== (int) $activeSpace->id) {
            return false;
        }

        return (int) $reminder->user_id === (int) $user->id
            && $reminder->space->hasActiveMember($user);
    }
}
