<?php

namespace App\Enums;

enum StatusTransitionSource: string
{
    case Standalone = 'standalone';
    case StaffReply = 'staff_reply';
    case CustomerReply = 'customer_reply';
}
