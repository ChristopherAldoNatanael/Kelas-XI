<?php

namespace App\Policies;

use App\Models\User;
use App\Models\UserRefundAccount;

/**
 * Pengguna hanya boleh melihat/mengubah rekeningnya sendiri. Admin tidak
 * memakai policy ini (panel admin memakai middleware peran + service khusus).
 */
class UserRefundAccountPolicy
{
    public function view(User $user, UserRefundAccount $account): bool
    {
        return $account->isOwnedBy($user);
    }

    public function update(User $user, UserRefundAccount $account): bool
    {
        return $account->isOwnedBy($user);
    }

    public function delete(User $user, UserRefundAccount $account): bool
    {
        return $account->isOwnedBy($user);
    }

    public function setPrimary(User $user, UserRefundAccount $account): bool
    {
        return $account->isOwnedBy($user);
    }
}
