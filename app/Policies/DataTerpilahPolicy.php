<?php

namespace App\Policies;

use App\Models\DataTerpilah;
use App\Models\User;

class DataTerpilahPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, DataTerpilah $dataTerpilah): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, DataTerpilah $dataTerpilah): bool
    {
        return (int) $user->getKey() === (int) $dataTerpilah->getAttribute('uploader_id');
    }

    public function delete(User $user, DataTerpilah $dataTerpilah): bool
    {
        return (int) $user->getKey() === (int) $dataTerpilah->getAttribute('uploader_id');
    }
}
