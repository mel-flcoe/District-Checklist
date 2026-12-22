<?php

namespace App\Support;

use App\Models\User;

/**
 * Plain-language description of the signed-in district user's access.
 */
class DistrictAccessSummary
{
    public function for(User $user): string
    {
        $parts = [];

        if ($user->is_district_view) {
            $parts[] = 'You have District View. You can open the admin screens and review every school. You cannot change data, create a school task, or import files.';
        }

        if ($user->is_district_manager) {
            $parts[] = 'You have District Manager. You can update schools, users, roles, assignments, tasks, articles, and settings, and you can import and export files.';
        }

        if ($user->is_district_admin) {
            $parts[] = 'You have District Admin. You can assign the District Admin flag, open the email log and article reads, and send a person\'s daily notification.';
        }

        if ($user->is_district_admin && ! $user->is_district_manager) {
            $parts[] = 'Day-to-day changes and file import need District Manager.';
        }

        if ($user->is_district_manager && ! $user->is_district_admin) {
            $parts[] = 'Assigning District Admin, the email log, article reads, and sending a person\'s daily notification need District Admin.';
        }

        if ($parts === []) {
            return 'You do not have district access.';
        }

        return implode(' ', $parts);
    }
}
