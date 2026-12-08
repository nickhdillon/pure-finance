<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Models\PlannedExpense;

class PlannedExpensePolicy
{
    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, PlannedExpense $expense): bool
    {
        return $user->id === $expense->category->user_id;
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, PlannedExpense $expense): bool
    {
        return $user->id === $expense->category->user_id;
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, PlannedExpense $expense): bool
    {
        return $user->id === $expense->category->user_id;
    }
}
