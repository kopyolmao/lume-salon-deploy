<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Secret invite link used by staff to reach the self-registration form.
 * Set staff.inviteToken in .env; an empty or short token disables the route.
 */
class StaffInvite extends BaseConfig
{
    public string $token = '';

    public function __construct()
    {
        parent::__construct();
        $this->token = trim((string) env('staff.inviteToken', ''));
    }
}
