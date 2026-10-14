<?php

namespace App\Policies;

use App\Models\ArsipAsli;
use App\Models\User;

class ArsipAsliPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, ArsipAsli $arsipAsli): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, ArsipAsli $arsipAsli): bool
    {
        return (int) $user->getKey() === (int) $arsipAsli->getAttribute('uploader_id');
    }

    public function delete(User $user, ArsipAsli $arsipAsli): bool
    {
        return (int) $user->getKey() === (int) $arsipAsli->getAttribute('uploader_id');
    }
}
