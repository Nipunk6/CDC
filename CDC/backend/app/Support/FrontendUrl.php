<?php

namespace App\Support;

/** Upgrade 3.8: links into the Next.js portal (mails, notifications) all start from config('app.frontend_url'). */
final class FrontendUrl
{
    public static function base(): string
    {
        return rtrim((string) config('app.frontend_url'), '/');
    }
}
