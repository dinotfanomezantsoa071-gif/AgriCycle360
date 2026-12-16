<?php

// app/Enums/PlatformRole.php

namespace App\Enums;

enum PlatformRole: string
{
    case PlatformAdmin = 'platform_admin';
    case User = 'user';
}
